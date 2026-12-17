<?php

namespace App\Libraries;

/**
 * E-way bill for moving the goods of an invoice (panels, inverter, structure, cables).
 *
 * Three ways, none needs a paid service:
 *  - B2B with e-invoice: the transport details go into the e-invoice JSON (EwbDtls), so the
 *    e-invoice portal gives the IRN and the e-way bill together;
 *  - any invoice (also buyers without GSTIN): a bulk-upload JSON for ewaybillgst.gov.in;
 *  - or the Part A / Part B details listed on the invoice page, to type in on the portal.
 *
 * Only goods count: service lines (SAC 99…) such as installation are left out.
 */
class EWayBill
{
    /** Goods value (with tax) above which an e-way bill is needed for most movements. Some states allow more within the state. */
    public const LIMIT = 50000;

    public const MODES = ['1' => 'Road', '2' => 'Rail', '3' => 'Air', '4' => 'Ship'];

    /** Version written into the bulk-upload file. */
    public const VERSION = '1.0.0621';

    /** True when the invoice table has the e-way bill columns (after the database update). */
    public static function ready(array $inv): bool
    {
        return array_key_exists('ewb_mode', $inv);
    }

    /** Invoice lines with the item's unit and HSN. */
    public static function lines(int $invoiceId): array
    {
        return db_connect()->table('invoice_items l')->select('l.*, i.unit, i.hsn AS item_hsn')->join('items i', 'i.id = l.item_id', 'left')
            ->where('l.invoice_id', $invoiceId)->orderBy('l.id')->get()->getResultArray();
    }

    public static function hsn(array $line): string
    {
        return preg_replace('/\D/', '', (string) ($line['hsn'] ?: ($line['item_hsn'] ?? '')));
    }

    public static function isService(array $line): bool
    {
        return str_starts_with(self::hsn($line), '99');
    }

    /** Goods on the invoice: value with tax, and whether an e-way bill is needed. */
    public static function needed(array $inv): array
    {
        $value = 0.0;
        $goods = 0;
        $lines = self::lines((int) $inv['id']);
        foreach ($lines as $l) {
            if (! self::isService($l)) {
                $goods++;
                $value += (float) $l['amount'] + (float) $l['tax_amount'];
            }
        }

        return ['goods' => round($value, 2), 'lines' => $goods, 'servicesOnly' => $lines && ! $goods, 'need' => $goods && $value > self::LIMIT && $inv['status'] !== 'cancelled'];
    }

    /** Vehicle no. in the portal's form: capitals and digits only (TN 45 AB 1234 → TN45AB1234). */
    public static function vehicle(?string $v): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $v));
    }

    /** Vehicle no. from the project's latest dispatch, to fill in. */
    public static function suggestVehicle(array $inv): string
    {
        if (empty($inv['project_id'])) {
            return '';
        }
        $r = db_connect()->table('dispatches')->select('vehicle_no')->where('project_id', $inv['project_id'])->where("TRIM(IFNULL(vehicle_no, '')) <>", '')
            ->orderBy('id', 'DESC')->get(1)->getRowArray();

        return $r ? self::vehicle($r['vehicle_no']) : '';
    }

    /** Transport details entered (mode or transporter): Part B, or Part A with the transporter. */
    public static function hasTransport(array $inv): bool
    {
        return ! empty($inv['ewb_mode']) || trim((string) ($inv['ewb_transporter_id'] ?? '')) !== '';
    }

    /** Problems with the transport details. Nothing entered is fine (Part A only; Part B can be added on the portal later). */
    public static function transportErrors(array $inv): array
    {
        $e    = [];
        $mode = (string) ($inv['ewb_mode'] ?? '');
        $tid  = strtoupper(trim((string) ($inv['ewb_transporter_id'] ?? '')));
        if ($tid !== '' && ! EInvoice::validGstin($tid)) {
            $e[] = "Transporter ID {$tid} should be the transporter's 15-character GSTIN or TRANSIN.";
        }
        if ($mode === '') {
            return $e;
        }
        if (! isset(self::MODES[$mode])) {
            $e[] = 'Choose the mode of transport.';
        }
        $km = $inv['ewb_distance'];
        if ($km !== null && $km !== '' && ((int) $km < 0 || (int) $km > 4000)) {
            $e[] = 'Distance must be 0 to 4000 km (0 = the portal works it out from the PIN codes).';
        }
        if ($mode === '1') {
            $v = self::vehicle($inv['ewb_vehicle_no'] ?? '');
            if ($v === '' && $tid === '') {
                $e[] = 'Enter the vehicle no. (or only the transporter ID, and the transporter adds the vehicle).';
            } elseif ($v !== '' && ! preg_match('/^([A-Z]{2}[0-9]{1,2}[A-Z]{0,3}[0-9]{4}|TM[A-Z0-9]{6,13}|BP[A-Z0-9]{6,13}|[0-9]{2}BH[0-9]{4}[A-Z]{1,2})$/', $v)) {
                $e[] = "Vehicle no. {$v} does not look like a vehicle number (e.g. TN45AB1234).";
            }
        } elseif (isset(self::MODES[$mode])) {
            if (trim((string) ($inv['ewb_doc_no'] ?? '')) === '' || empty($inv['ewb_doc_date'])) {
                $e[] = 'For ' . self::MODES[$mode] . ' enter the transport document no. and date (RR / airway bill / bill of lading).';
            }
        }

        return $e;
    }

    /** Delivery to the project site when it is not the billing address: [Addr1, Addr2, Loc, Pin, Stcd], or null. */
    public static function shipTo(array $inv, array $c): ?array
    {
        if (empty($inv['ewb_ship_site']) || empty($inv['project_id'])) {
            return null;
        }
        $site = trim((string) (db_connect()->table('projects')->select('site_address')->where('id', $inv['project_id'])->get()->getRow()->site_address ?? ''));
        $norm = static fn ($s) => strtolower(preg_replace('/[^a-z0-9]/i', '', (string) $s));
        $bill    = $norm($c['address']);
        $sitePin = EInvoice::pinFrom($site);
        $samePin = $sitePin === '' || $sitePin === preg_replace('/\D/', '', (string) $c['pincode']);
        // same place: the site is the billing address (perhaps with the city / PIN added)
        if ($site === '' || $norm($site) === $bill || str_contains($bill, $norm($site)) || ($bill !== '' && str_contains($norm($site), $bill) && $samePin)) {
            return null;
        }
        $a   = EInvoice::address($site);
        $pin = EInvoice::pinFrom($site) ?: preg_replace('/\D/', '', (string) $c['pincode']);

        return ['Addr1' => $a[0], 'Addr2' => $a[1], 'Loc' => EInvoice::cut(trim((string) $c['city']) ?: trim((string) $c['state']), 50),
            'Pin' => (int) $pin, 'Stcd' => (string) EInvoice::stateCode((string) $c['state'])];
    }

    /** EwbDtls block for the e-invoice JSON, or null when no transport details were entered. */
    public static function ewbDtls(array $inv): ?array
    {
        if (! self::ready($inv) || ! self::hasTransport($inv)) {
            return null;
        }
        $d    = [];
        $tid  = strtoupper(trim((string) $inv['ewb_transporter_id']));
        $mode = (string) $inv['ewb_mode'];
        if ($tid !== '') {
            $d['TransId'] = $tid;
            if (trim((string) $inv['ewb_transporter_name']) !== '') {
                $d['TransName'] = EInvoice::cut((string) $inv['ewb_transporter_name'], 100);
            }
        }
        $d['Distance'] = (int) $inv['ewb_distance'];
        if ($mode !== '') {
            if (trim((string) $inv['ewb_doc_no']) !== '' && ! empty($inv['ewb_doc_date'])) {
                $d['TransDocNo'] = EInvoice::cut((string) $inv['ewb_doc_no'], 15);
                $d['TransDocDt'] = date('d/m/Y', strtotime($inv['ewb_doc_date']));
            }
            if ($mode === '1' && self::vehicle($inv['ewb_vehicle_no']) !== '') {
                $d['VehNo']   = self::vehicle($inv['ewb_vehicle_no']);
                $d['VehType'] = $inv['ewb_vehicle_type'] === 'O' ? 'O' : 'R';
            }
            $d['TransMode'] = $mode;
        }

        return $d;
    }

    /**
     * One e-way bill for the bulk-upload file of ewaybillgst.gov.in, or the reasons it cannot be made yet.
     *
     * @return array{0: array|null, 1: list<string>}
     */
    public static function build(int $invoiceId): array
    {
        $db  = db_connect();
        $inv = $db->table('invoices')->where('id', $invoiceId)->get()->getRowArray();
        if (! $inv) {
            return [null, ['Invoice not found.']];
        }
        if (! self::ready($inv)) {
            return [null, ['E-way bill needs a database update: click Run database updates.']];
        }
        $c = $db->table('customers')->where('id', $inv['customer_id'])->get()->getRowArray();
        [$seller, $errors] = EInvoice::seller();
        if ($inv['status'] === 'cancelled') {
            $errors[] = 'The invoice is cancelled.';
        }
        $no = strtoupper(trim((string) $inv['invoice_no']));
        if (! preg_match('#^[A-Z0-9][A-Z0-9/-]{0,15}$#', $no)) {
            $errors[] = "Invoice no. {$no} is not allowed: max 16 characters, only letters, digits, / and -.";
        }
        // buyer (bill to)
        $gstin = strtoupper(trim((string) $c['gstin']));
        if ($gstin !== '' && ! EInvoice::validGstin($gstin)) {
            $errors[] = "Customer GSTIN {$gstin} is not a valid 15-character GSTIN.";
        }
        $pos = EInvoice::stateCode((string) $c['state']) ?? (EInvoice::validGstin($gstin) ? substr($gstin, 0, 2) : null);
        if (! $pos) {
            $errors[] = 'Customer state "' . $c['state'] . '" is not a valid Indian state.';
        }
        $legal = EInvoice::cut((string) ($c['company'] ?: $c['name']), 100);
        // deliver to: project site or the billing address
        $ship = self::shipTo($inv, $c);
        if ($ship) {
            $to = $ship;
        } else {
            $a  = EInvoice::address((string) $c['address']);
            $to = ['Addr1' => $a[0], 'Addr2' => $a[1], 'Loc' => EInvoice::cut(trim((string) $c['city']) ?: trim((string) $c['state']), 50),
                'Pin' => (int) (preg_replace('/\D/', '', (string) $c['pincode']) ?: EInvoice::pinFrom((string) $c['address'])), 'Stcd' => (string) $pos];
        }
        if ($to['Addr1'] === '') {
            $errors[] = 'Delivery address is missing (customer address or project site).';
        }
        if (strlen((string) $to['Pin']) !== 6) {
            $errors[] = 'Delivery PIN code is missing or not 6 digits (customer PIN code, or a PIN code in the project site address).';
        }
        if (mb_strlen($to['Loc']) < 3) {
            $errors[] = 'Customer city is missing.';
        }
        $errors = array_merge($errors, self::transportErrors($inv));

        // goods lines only
        $inter = $inv['gst_type'] === 'inter';
        $items = [];
        $tot   = ['totalValue' => 0.0, 'cgstValue' => 0.0, 'sgstValue' => 0.0, 'igstValue' => 0.0];
        $main  = ['hsn' => '', 'v' => -1];
        foreach (self::lines($invoiceId) as $l) {
            if (self::isService($l)) {
                continue;
            }
            $hsn = self::hsn($l);
            $sl  = count($items) + 1;
            if (! in_array(strlen($hsn), [4, 6, 8], true)) {
                $errors[] = 'Line "' . EInvoice::cut((string) $l['description'], 40) . '": HSN code missing or not 4, 6 or 8 digits.';
            }
            $ass  = round((float) $l['amount'], 2);
            $tax  = round((float) $l['tax_amount'], 2);
            $rate = (float) $l['tax_percent'];
            $cgst = $inter ? 0.0 : round($tax / 2, 2);
            $items[] = [
                'itemNo' => $sl, 'productName' => EInvoice::cut((string) $l['description'], 100) ?: 'Item ' . $sl, 'productDesc' => EInvoice::cut((string) $l['description'], 100) ?: 'Item ' . $sl,
                'hsnCode' => (int) $hsn, 'quantity' => round((float) $l['qty'], 3), 'qtyUnit' => EInvoice::unit($l['unit'] ?? null), 'taxableAmount' => $ass,
                'sgstRate' => $inter ? 0 : $rate / 2, 'cgstRate' => $inter ? 0 : $rate / 2, 'igstRate' => $inter ? $rate : 0, 'cessRate' => 0, 'cessNonAdvol' => 0,
            ];
            $tot['totalValue'] += $ass;
            $tot['cgstValue'] += $cgst;
            $tot['sgstValue'] += $inter ? 0.0 : round($tax - $cgst, 2);
            $tot['igstValue'] += $inter ? $tax : 0.0;
            if ($ass > $main['v']) {
                $main = ['hsn' => $hsn, 'v' => $ass];
            }
        }
        if (! $items) {
            $errors[] = 'The invoice has no goods (only services such as installation): no e-way bill is needed.';
        }
        $tot = array_map(static fn ($v) => round($v, 2), $tot);

        $mode = (string) $inv['ewb_mode'];
        $bill = [
            'userGstin' => $seller['Gstin'] ?? '', 'supplyType' => 'O', 'subSupplyType' => 1, 'subSupplyDesc' => '',
            'docType' => 'INV', 'docNo' => $no, 'docDate' => date('d/m/Y', strtotime($inv['invoice_date'])),
            'transactionType' => $ship ? 2 : 1,
            'fromGstin' => $seller['Gstin'] ?? '', 'fromTrdName' => $seller['LglNm'] ?? '', 'fromAddr1' => $seller['Addr1'] ?? '', 'fromAddr2' => $seller['Addr2'] ?? '',
            'fromPlace' => $seller['Loc'] ?? '', 'fromPincode' => (int) ($seller['Pin'] ?? 0), 'fromStateCode' => (int) ($seller['Stcd'] ?? 0), 'actualFromStateCode' => (int) ($seller['Stcd'] ?? 0),
            'toGstin' => $gstin !== '' ? $gstin : 'URP', 'toTrdName' => $legal, 'toAddr1' => $to['Addr1'], 'toAddr2' => $to['Addr2'],
            'toPlace' => $to['Loc'], 'toPincode' => (int) $to['Pin'], 'toStateCode' => (int) $pos, 'actualToStateCode' => (int) ($to['Stcd'] ?: $pos),
        ] + $tot + [
            'cessValue' => 0, 'TotNonAdvolVal' => 0, 'OthValue' => 0,
            'totInvValue' => round($tot['totalValue'] + $tot['cgstValue'] + $tot['sgstValue'] + $tot['igstValue'], 2),
            'transMode' => $mode, 'transDistance' => (string) (int) $inv['ewb_distance'],
            'transporterName' => EInvoice::cut((string) $inv['ewb_transporter_name'], 100), 'transporterId' => strtoupper(trim((string) $inv['ewb_transporter_id'])),
            'transDocNo' => $mode !== '' && $mode !== '1' ? EInvoice::cut((string) $inv['ewb_doc_no'], 15) : '',
            'transDocDate' => $mode !== '' && $mode !== '1' && $inv['ewb_doc_date'] ? date('d/m/Y', strtotime($inv['ewb_doc_date'])) : '',
            'vehicleNo' => $mode === '1' ? self::vehicle($inv['ewb_vehicle_no']) : '', 'vehicleType' => $mode === '1' && self::vehicle($inv['ewb_vehicle_no']) !== '' ? ($inv['ewb_vehicle_type'] === 'O' ? 'O' : 'R') : '',
            'mainHsnCode' => (int) $main['hsn'],
            'itemList' => $items,
        ];

        return [$errors ? null : $bill, array_values(array_unique($errors))];
    }

    /** The bulk-upload file text. */
    public static function encode(array $bills): string
    {
        return json_encode(['version' => self::VERSION, 'billLists' => array_values($bills)], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** Part A and Part B as label → value, for typing in on the portal. Uses whatever is there, even with problems. */
    public static function sheet(int $invoiceId): array
    {
        $inv = db_connect()->table('invoices')->where('id', $invoiceId)->get()->getRowArray();
        $c   = db_connect()->table('customers')->where('id', $inv['customer_id'])->get()->getRowArray();
        [$s] = EInvoice::seller();
        $ship = self::shipTo($inv, $c);
        $need = self::needed($inv);
        $hsn  = [];
        foreach (self::lines($invoiceId) as $l) {
            if (! self::isService($l)) {
                $hsn[] = self::hsn($l) . ' – ' . EInvoice::cut((string) $l['description'], 40) . ' (' . (float) $l['qty'] . ' ' . ($l['unit'] ?: 'nos') . ', ' . (float) $l['tax_percent'] . '%)';
            }
        }
        $a = EInvoice::address((string) $c['address']);
        $mode = (string) $inv['ewb_mode'];

        return [
            'Part A' => [
                'Transaction type' => 'Outward · Supply',
                'Document' => 'Tax Invoice ' . $inv['invoice_no'] . ' dated ' . date('d/m/Y', strtotime($inv['invoice_date'])),
                'Transaction' => $ship ? 'Bill To – Ship To' : 'Regular',
                'From' => trim(($s['LglNm'] ?? '') . ', GSTIN ' . ($s['Gstin'] ?? '') . ', ' . ($s['Addr1'] ?? '') . ', ' . ($s['Loc'] ?? '') . ' ' . ($s['Pin'] ?? ''), ' ,'),
                'Bill to' => ($c['company'] ?: $c['name']) . ', GSTIN ' . (trim((string) $c['gstin']) ?: 'URP (unregistered)') . ', ' . implode(', ', array_filter([$a[0], $c['city'], trim($c['state'] . ' ' . $c['pincode'])])),
                'Ship to' => $ship ? $ship['Addr1'] . ($ship['Addr2'] ? ', ' . $ship['Addr2'] : '') . ', ' . $ship['Loc'] . ' ' . $ship['Pin'] : 'Same as bill to',
                'Goods (HSN)' => implode("\n", $hsn) ?: '—',
                'Value of goods' => '₹ ' . number_format($need['goods'], 2) . ' (with tax)',
                'Transporter ID' => trim((string) $inv['ewb_transporter_id']) ?: '—',
                'Approx. distance' => (int) $inv['ewb_distance'] > 0 ? (int) $inv['ewb_distance'] . ' km' : '0 (the portal fills it from the PIN codes)',
            ],
            'Part B' => [
                'Mode' => self::MODES[$mode] ?? '—',
                'Vehicle no.' => $mode === '1' ? (self::vehicle($inv['ewb_vehicle_no']) ?: '—') : '—',
                'Transport doc no. / date' => trim((string) $inv['ewb_doc_no']) !== '' ? $inv['ewb_doc_no'] . ($inv['ewb_doc_date'] ? ' / ' . date('d/m/Y', strtotime($inv['ewb_doc_date'])) : '') : '—',
            ],
        ];
    }
}
