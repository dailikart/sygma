<?php

namespace App\Libraries;

/**
 * Work completion certificate of a project, mainly for customers with a bank loan (the bank
 * releases the loan against it): customer, capacity, EB number, solar module and PCU (inverter)
 * details with serial numbers. Filled from the project; the user can correct any field before
 * printing and the last printed version is kept on the project.
 */
class CompletionCert
{
    public const FIELDS = ['date', 'title', 'customer_name', 'address', 'district', 'state', 'pincode', 'phone', 'capacity', 'eb_no',
        'module_serials', 'module_make', 'module_type', 'module_watt', 'module_count', 'pcu_make', 'pcu_capacity', 'pcu_serial', 'ac_phase', 'orientation'];

    /** The details to show: saved values over the ones worked out from the project. */
    public static function data(array $project): array
    {
        $saved = json_decode((string) ($project['completion_cert'] ?? ''), true) ?: [];

        return array_merge(self::defaults($project), array_intersect_key($saved, array_flip(self::FIELDS)));
    }

    public static function defaults(array $project): array
    {
        $db  = db_connect();
        $c   = $db->table('customers')->where('id', $project['customer_id'])->get()->getRowArray() ?? [];
        $inv = $project['invoice_id'] ? ($db->table('invoices')->where('id', $project['invoice_id'])->get()->getRowArray() ?? []) : [];
        $lines = $inv ? $db->table('invoice_items')->where('invoice_id', $inv['id'])->get()->getResultArray() : [];
        $equip = InvoiceFormat::equipment($inv + ['project_id' => $project['id']], $lines);
        $inst  = Workflow::stage((int) $project['id'], 'installation')['data'] ?? [];
        $eb    = Workflow::stage((int) $project['id'], 'eb_process')['data'] ?? [];

        $panel = $inverter = null;
        foreach ($equip as $e) {
            if ($e['kind'] === 'Solar PV Panels') {
                $panel ??= $e;
            } elseif (str_contains($e['kind'], 'Inverter')) {
                $inverter ??= $e;
            }
        }
        $serials = $panel['serials'] ?? InvoiceFormat::serialList((string) ($inst['panel_serials'] ?? ''));
        $count   = $serials ? count($serials) : (int) (($inst['panel_count'] ?? 0) ?: ($panel['qty'] ?? 0));
        $kw      = (float) $project['capacity_kw'];
        $pcuKw   = $inverter && preg_match('/(\d+(?:\.\d+)?)\s*k\s*w/i', $inverter['name'] . ' ' . $inverter['model'], $m) ? (float) $m[1] : $kw;
        $phase   = $inverter && preg_match('/\b(3|three)[\s-]*(ph|phase)/i', $inverter['name'] . ' ' . $inverter['model']) ? '3 Phase'
            : ($inverter && preg_match('/\b(1|single)[\s-]*(ph|phase)/i', $inverter['name'] . ' ' . $inverter['model']) ? '1 Phase' : ($kw > 5 ? '3 Phase' : '1 Phase'));
        $scheme  = ($project['subsidy_type'] ?? '') === 'subsidy' ? 'PM Surya Ghar Scheme ' : '';
        $date    = ($eb['steps']['meter_installed'] ?? '') ?: (($inst['installation_date'] ?? '') ?: date('Y-m-d'));

        return [
            'date'           => $date,
            'title'          => 'Supply, Erection, Testing and Commissioning ' . $scheme . 'Solar Roof Top Power Plant.',
            'customer_name'  => (string) ($c['name'] ?? ''),
            'address'        => trim((string) ($c['address'] ?? '')) ?: (string) $project['site_address'],
            'district'       => (string) ($c['city'] ?? ''),
            'state'          => (string) ($c['state'] ?? ''),
            'pincode'        => (string) ($c['pincode'] ?? ''),
            'phone'          => (string) ($c['phone'] ?? ''),
            'capacity'       => qty($kw),
            'eb_no'          => (string) ($c['eb_service_no'] ?? ''),
            'module_serials' => implode("\n", $serials),
            'module_make'    => ($panel['brand'] ?? '') ?: (string) ($inst['panel_make'] ?? ''),
            'module_type'    => $panel ? (($panel['model'] !== '' && $panel['model'] !== $panel['brand']) ? $panel['model'] : $panel['name']) : '',
            'module_watt'    => $panel && $panel['watt'] ? (string) $panel['watt'] : ($count ? (string) round($kw * 1000 / $count) : ''),
            'module_count'   => $count ? (string) $count : '',
            'pcu_make'       => trim(($inverter['brand'] ?? '') ?: (string) ($inst['inverter_make'] ?? '')) . (($inverter['model'] ?? '') !== '' && ($inverter['model'] ?? '') !== ($inverter['brand'] ?? '') ? ' / ' . $inverter['model'] : ''),
            'pcu_capacity'   => qty($pcuKw) . 'KW',
            'pcu_serial'     => implode(', ', $inverter['serials'] ?? InvoiceFormat::serialList((string) ($inst['inverter_serial'] ?? ''))),
            'ac_phase'       => $phase,
            'orientation'    => 'portrait',
        ];
    }

    /** Posted form → clean values (only known fields). */
    public static function fromPost(array $post): array
    {
        $out = [];
        foreach (self::FIELDS as $f) {
            $v = trim(str_replace("\r\n", "\n", (string) ($post[$f] ?? '')));
            $out[$f] = $f === 'module_serials' ? implode("\n", InvoiceFormat::serialList($v)) : mb_substr($v, 0, $f === 'address' ? 500 : 3000);
        }
        $out['orientation'] = $out['orientation'] === 'landscape' ? 'landscape' : 'portrait';
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $out['date'])) {
            $out['date'] = date('Y-m-d');
        }

        return $out;
    }

    /** Total module capacity in Wp (count × Wp per module), '' when unknown. */
    public static function totalWp(array $d): string
    {
        $n = (int) $d['module_count'] ?: count(InvoiceFormat::serialList($d['module_serials']));
        $w = (float) preg_replace('/[^\d.]/', '', $d['module_watt']);

        return $n && $w ? qty($n * $w) . 'Wp' : '';
    }
}
