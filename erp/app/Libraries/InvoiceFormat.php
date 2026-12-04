<?php

namespace App\Libraries;

/**
 * Invoice print layouts.
 *   itemwise   – every item with qty, rate, GST (usually B2B)
 *   cumulative – one line for the whole solar system + GST summary (usually B2C)
 */
class InvoiceFormat
{
    public const FORMATS = ['cumulative' => 'Cumulative (one line for the system) – B2C', 'itemwise' => 'Item-wise (every item) – B2B',
        'epc' => 'EPC composite supply (SAC line, advances deducted, equipment details)'];

    /** Lines to show for the chosen format. */
    public static function lines(array $inv, array $lines, string $type = ''): array
    {
        $plain = static fn ($l) => $l + ['tax_label' => 'GST ' . qty($l['tax_percent']) . '%'];
        if (($inv['print_format'] ?? 'itemwise') !== 'cumulative') {
            return array_map($plain, $lines);
        }
        // Lines typed by hand (no stock item) stay as they are, e.g. "Installation service".
        // Stock-item lines are merged into one system line.
        $stock  = array_values(array_filter($lines, static fn ($l) => ! empty($l['item_id'])));
        $manual = array_values(array_filter($lines, static fn ($l) => empty($l['item_id'])));
        if (count($stock) <= 1) {
            return array_map($plain, $lines);
        }
        $hsn = array_count_values(array_filter(array_column($stock, 'hsn')));
        arsort($hsn);
        $taxes = array_unique(array_map(static fn ($l) => qty($l['tax_percent']), $stock));
        $amt   = round(array_sum(array_column($stock, 'amount')), 2);

        return array_merge([[
            'description' => trim(qty($inv['capacity_kw']) . ' kW ' . $type) . ' Solar Power System – supply',
            'hsn'         => (string) (array_key_first($hsn) ?? ''),
            'qty'         => 1,
            'rate'        => $amt,
            'tax_label'   => count($taxes) === 1 ? 'GST ' . reset($taxes) . '%' : 'As per GST summary',
            'amount'      => $amt,
        ]], array_map($plain, $manual));
    }

    /** GST summary by rate: [rate => [taxable, cgst, sgst, igst]]. */
    public static function gstSummary(array $lines, string $gstType): array
    {
        $out = [];
        foreach ($lines as $l) {
            $r = qty($l['tax_percent']);
            $out[$r] ??= ['taxable' => 0, 'cgst' => 0, 'sgst' => 0, 'igst' => 0];
            $out[$r]['taxable'] += (float) $l['amount'];
            if ($gstType === 'inter') {
                $out[$r]['igst'] += (float) $l['tax_amount'];
            } else {
                $half = round((float) $l['tax_amount'] / 2, 2);
                $out[$r]['cgst'] += $half;
                $out[$r]['sgst'] += round((float) $l['tax_amount'] - $half, 2);
            }
        }
        ksort($out, SORT_NUMERIC);

        return $out;
    }

    /** PDF view for the invoice's print format. */
    public static function view(array $inv): string
    {
        return ($inv['print_format'] ?? '') === 'epc' ? 'pdf/invoice_epc' : 'pdf/invoice';
    }

    /**
     * Data of the EPC composite-supply layout:
     * - advances: receipts dated on or before the invoice date, each split into taxable value and GST
     *   at the invoice's rate (amount ÷ (1 + rate)), deducted from the gross total;
     * - equipment: panels / inverters / batteries actually dispatched to the project (brand, model,
     *   HSN, quantity, serial numbers), else the stock items on the invoice.
     */
    public static function epc(array $d): array
    {
        $inv  = $d['inv'];
        $db   = db_connect();
        $sub  = (float) $inv['subtotal'];
        $rate = $sub > 0 ? (float) $inv['tax_total'] / $sub : 0.0;
        $rates = array_values(array_unique(array_map(static fn ($l) => (float) $l['tax_percent'], $d['lines'])));

        $advances = [];
        foreach ($d['payments'] as $p) {
            if ($p['payment_date'] > $inv['invoice_date']) {
                continue;
            }
            $amt  = (float) $p['amount'];
            $taxable = round($amt / (1 + $rate), 2);
            $advances[] = ['no' => $p['receipt_no'], 'date' => $p['payment_date'], 'amount' => $amt, 'taxable' => $taxable, 'gst' => round($amt - $taxable, 2)];
        }
        $adv = ['amount' => 0.0, 'taxable' => 0.0, 'gst' => 0.0];
        foreach ($advances as $a) {
            $adv['amount'] += $a['amount'];
            $adv['taxable'] += $a['taxable'];
            $adv['gst'] += $a['gst'];
        }

        $stateCode = static fn (?string $s) => EInvoice::stateCode($s) ?? '';

        return [
            'rate'      => count($rates) === 1 ? $rates[0] : round($rate * 100, 2),
            'mixed'     => count($rates) > 1,
            'advances'  => $advances,
            'adv'       => $adv,
            'net'       => ['taxable' => round($sub - $adv['taxable'], 2), 'gst' => round((float) $inv['tax_total'] - $adv['gst'], 2), 'total' => round((float) $inv['total'] - $adv['amount'], 2)],
            'equipment' => self::equipment($inv, $d['lines']),
            'sac'       => (string) (setting('Solar.epcSac') ?: '995461'),
            'nature'    => (string) (setting('Solar.epcNature') ?: 'Composite Supply — EPC Works Contract'),
            'legal'     => (string) setting('Solar.epcLegalNote'),
            'bank'      => self::bankText(),
            'pos'       => trim(($d['customer']['state'] ?? '') . ($stateCode($d['customer']['state'] ?? '') ? ' (' . $stateCode($d['customer']['state'] ?? '') . ')' : '')),
            'ourState'  => trim((string) setting('Solar.companyState') . ($stateCode(setting('Solar.companyState')) ? ' (' . $stateCode(setting('Solar.companyState')) . ')' : '')),
        ];
    }

    /**
     * Panels / inverters / batteries of an invoice (brand, model, HSN, quantity, serial numbers):
     * the items dispatched to its project, else the stock items on the invoice. Serial numbers come
     * from the dispatch (they can be added after dispatch); when none were entered there, the ones
     * typed in the project's installation stage are used.
     */
    public static function equipment(array $inv, array $lines): array
    {
        $db    = db_connect();
        $equip = [];
        $rows  = [];
        if (! empty($inv['project_id'])) {
            $rows = $db->table('dispatch_items di')->select('di.item_id, di.qty, di.serial_nos')
                ->join('dispatches d', 'd.id = di.dispatch_id')->where('d.project_id', $inv['project_id'])->whereIn('d.status', ['dispatched', 'delivered'])
                ->get()->getResultArray();
        }
        if (! $rows) {
            $rows = array_map(static fn ($l) => ['item_id' => $l['item_id'], 'qty' => $l['qty'], 'serial_nos' => ''], array_filter($lines, static fn ($l) => ! empty($l['item_id'])));
        }
        $items = [];
        if ($rows) {
            foreach ($db->table('items i')->select('i.*, c.name AS category')->join('item_categories c', 'c.id = i.category_id', 'left')
                ->whereIn('i.id', array_unique(array_column($rows, 'item_id')))->get()->getResultArray() as $it) {
                $items[(int) $it['id']] = $it;
            }
        }
        foreach ($rows as $r) {
            $it = $items[(int) $r['item_id']] ?? null;
            if (! $it) {
                continue;
            }
            $kind    = self::equipmentKind((string) $it['category'] . ' ' . $it['name']);
            $serials = self::serialList((string) $r['serial_nos']);
            if (! $kind && ! $serials) {
                continue; // cables, structure… are not listed
            }
            $k = (int) $r['item_id'];
            $equip[$k] ??= ['title' => $kind ?: ($it['category'] ?: 'Equipment'), 'kind' => $kind, 'name' => (string) $it['name'], 'brand' => $it['brand'] ?? '', 'model' => ($it['model'] ?? '') ?: $it['name'],
                'hsn' => (string) $it['hsn'], 'unit' => (string) $it['unit'], 'qty' => 0.0, 'watt' => self::watt((string) (($it['model'] ?? '') . ' ' . $it['name'])), 'serials' => [], 'order' => $kind === 'Solar PV Panels' ? 0 : 1];
            $equip[$k]['qty'] += (float) $r['qty'];
            array_push($equip[$k]['serials'], ...$serials);
        }

        // Serial numbers typed by the staff at the DCR / installation submission are the final ones
        // (they replace the dispatch's); those typed at installation fill in when the dispatch has none.
        if (! empty($inv['project_id'])) {
            $data = static function (string $stage) use ($db, $inv): array {
                $row = $db->table('project_stages')->select('data')->where(['project_id' => $inv['project_id'], 'stage' => $stage])->get()->getRowArray();

                return json_decode((string) ($row['data'] ?? ''), true) ?: [];
            };
            $dcr  = $data('dcr');
            $inst = $data('installation');
            $final = ['Solar PV Panels' => self::serialList((string) ($dcr['panel_serials'] ?? '')), 'inverter' => self::serialList((string) ($dcr['inverter_serial'] ?? ''))];
            foreach (['Solar PV Panels' => self::serialList((string) ($inst['panel_serials'] ?? '')), 'inverter' => self::serialList((string) ($inst['inverter_serial'] ?? ''))] as $kind => $list) {
                $override = $final[$kind] !== [];
                $list     = $override ? $final[$kind] : $list;
                if (! $list) {
                    continue;
                }
                $match = array_filter(array_keys($equip), static fn ($k) => $kind === 'inverter' ? str_contains($equip[$k]['kind'], 'Inverter') : $equip[$k]['kind'] === $kind);
                if ($match && $override) {
                    foreach ($match as $k) {
                        $equip[$k]['serials'] = [];
                    }
                    $equip[reset($match)]['serials'] = $list;
                } elseif ($match && ! array_filter($match, static fn ($k) => $equip[$k]['serials'])) {
                    $equip[reset($match)]['serials'] = $list;
                } elseif (! $match) {
                    $panel   = $kind === 'Solar PV Panels';
                    $equip['inst-' . $kind] = ['title' => $panel ? 'Solar PV Panels' : 'Solar Inverter', 'kind' => $panel ? 'Solar PV Panels' : 'On-Grid Solar Inverter', 'name' => '',
                        'brand' => (string) ($inst[$panel ? 'panel_make' : 'inverter_make'] ?? ''), 'model' => '', 'hsn' => '', 'unit' => 'Nos',
                        'qty' => $panel ? (float) (($inst['panel_count'] ?? 0) ?: count($list)) : 1.0, 'watt' => 0, 'serials' => $list, 'order' => $panel ? 0 : 1];
                }
            }
        }
        uasort($equip, static fn ($a, $b) => $a['order'] <=> $b['order']);

        return array_values($equip);
    }

    /** "A1, A2\nA3" → ['A1', 'A2', 'A3'] */
    public static function serialList(string $text): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[\r\n,;]+/', $text))));
    }

    /** Bank details for invoices (Settings → Invoice, else Quick Quote's), '' when only empty labels. */
    private static function bankText(): string
    {
        $t = trim(str_replace("\r\n", "\n", (string) (setting('Solar.invoiceBank') ?: (QuickQuote::config()['bank'] ?? ''))));
        $filled = array_filter(explode("\n", $t), static fn ($l) => trim(preg_replace('/^[^:]*:/', '', $l)) !== '');

        return $filled ? $t : '';
    }

    /** "Solar PV Panels" / "On-Grid Solar Inverter" / "Battery" from a category or item name, else ''. */
    private static function equipmentKind(string $text): string
    {
        $t = strtolower($text);

        return match (true) {
            str_contains($t, 'panel') || str_contains($t, 'module') => 'Solar PV Panels',
            str_contains($t, 'hybrid') && str_contains($t, 'inverter') => 'Hybrid Solar Inverter',
            str_contains($t, 'off-grid') && str_contains($t, 'inverter') => 'Off-Grid Solar Inverter',
            str_contains($t, 'inverter') => 'On-Grid Solar Inverter',
            str_contains($t, 'battery') => 'Battery',
            default => '',
        };
    }

    /** Panel wattage from "… 600W …" / "545 Wp", else 0. */
    public static function watt(string $text): int
    {
        return preg_match('/(\d{3,4})\s*W(p)?\b/i', $text, $m) ? (int) $m[1] : 0;
    }
}
