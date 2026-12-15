<?php

namespace App\Libraries;

use App\Libraries\OwnerBilling as B;
use RuntimeException;

/**
 * Owner panel invoices: an accepted quotation (or a renewal / setup fee for a company) becomes an
 * invoice SI/…; payments are recorded against it as receipts RC/… (part payments allowed). When an
 * invoice is fully paid, its subscription period moves the company's paid-until date.
 * Owner tables only: saas_invoices, receipts in saas_payments (invoice_id set).
 */
class OwnerInvoices
{
    public const T = 'saas_invoices';

    public const STATUS = ['unpaid' => ['Unpaid', 'warning'], 'partial' => ['Part paid', 'info'], 'paid' => ['Paid', 'success'], 'cancelled' => ['Cancelled', 'secondary']];

    public static function install($db, $forge): void
    {
        if (! $db->tableExists(self::T, false)) {
            $forge->addField([
                'id'              => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
                'invoice_no'      => ['type' => 'VARCHAR', 'constraint' => 30],
                'token'           => ['type' => 'VARCHAR', 'constraint' => 40],
                'company_id'      => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'quote_id'        => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'lead_id'         => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'kind'            => ['type' => 'VARCHAR', 'constraint' => 12, 'default' => 'quote'], // quote | renewal | setup | other
                'to_name'         => ['type' => 'VARCHAR', 'constraint' => 150],
                'to_contact'      => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true], // the person, when billed to a business
                'to_phone'        => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
                'to_email'        => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
                'to_address'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'to_gstin'        => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
                'to_state'        => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
                'items'           => ['type' => 'TEXT', 'null' => true],
                'subtotal'        => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
                'gst_rate'        => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 0],
                'gst'             => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
                'total'           => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
                'paid'            => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
                'invoice_date'    => ['type' => 'DATE'],
                'due_date'        => ['type' => 'DATE', 'null' => true],
                'period_from'     => ['type' => 'DATE', 'null' => true],
                'period_to'       => ['type' => 'DATE', 'null' => true],
                'prev_expires_on' => ['type' => 'DATE', 'null' => true],
                'period_applied'  => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
                'status'          => ['type' => 'VARCHAR', 'constraint' => 10, 'default' => 'unpaid'],
                'note'            => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'owner_id'        => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'created_at'      => ['type' => 'DATETIME', 'null' => true],
                'updated_at'      => ['type' => 'DATETIME', 'null' => true],
            ]);
            $forge->addPrimaryKey('id');
            $forge->addUniqueKey('invoice_no');
            $forge->addUniqueKey('token');
            $forge->addKey('company_id');
            $forge->addKey('quote_id');
            $forge->createTable(self::T, true);
        }
        if ($db->tableExists(B::T_PAYMENTS, false) && ! $db->fieldExists('invoice_id', B::T_PAYMENTS)) {
            $forge->addColumn(B::T_PAYMENTS, ['invoice_id' => ['type' => 'INT', 'unsigned' => true, 'null' => true]]);
        }
    }

    /** Next SI/… number: one series for invoices and the older pay-and-invoice payments. */
    public static function nextNo(): string
    {
        $base = 'SI/' . B::fy() . '/';
        $max  = 0;
        foreach ([self::T, B::T_PAYMENTS] as $t) {
            foreach (Saas::db()->table($t)->select('invoice_no')->like('invoice_no', $base, 'after')->get()->getResultArray() as $r) {
                $max = max($max, (int) substr($r['invoice_no'], strlen($base)));
            }
        }

        return $base . str_pad((string) ($max + 1), 4, '0', STR_PAD_LEFT);
    }

    public static function find(int $id): ?array
    {
        return Saas::db()->table(self::T)->where('id', $id)->get()->getRowArray() ?: null;
    }

    public static function byToken(string $t): ?array
    {
        return preg_match('/^[a-f0-9]{40}$/', $t) ? (Saas::db()->table(self::T)->where('token', $t)->get()->getRowArray() ?: null) : null;
    }

    public static function forQuote(int $quoteId): ?array
    {
        return Saas::db()->table(self::T)->where('quote_id', $quoteId)->where('status !=', 'cancelled')->orderBy('id', 'DESC')->get()->getRowArray() ?: null;
    }

    /** @return list<array{d:string,qty:float,rate:float,amt:float}> */
    public static function lines(array $inv): array
    {
        return array_values(array_filter((array) json_decode((string) $inv['items'], true), 'is_array'));
    }

    public static function balance(array $inv): float
    {
        return $inv['status'] === 'cancelled' ? 0.0 : round((float) $inv['total'] - (float) $inv['paid'], 2);
    }

    public static function link(array $inv): string
    {
        return site_url('owner/inv/' . $inv['token']);
    }

    /** The subscription period an invoice pays for: from the invoice date for a company's first paid period, else after paid-until. */
    private static function period(?array $c, string $date, int $months): array
    {
        $paidBefore = $c && (Saas::db()->table(B::T_PAYMENTS)->where('company_id', $c['id'])->where('period_to IS NOT NULL')->countAllResults() > 0
            || Saas::db()->table(self::T)->where('company_id', $c['id'])->where('period_applied', 1)->countAllResults() > 0);
        $start = $paidBefore && $c['expires_on'] && $c['expires_on'] >= date('Y-m-d', strtotime($date . ' -30 days')) ? date('Y-m-d', strtotime($c['expires_on'] . ' +1 day')) : $date;

        return [$start, date('Y-m-d', strtotime($start . " +{$months} months -1 day"))];
    }

    /** Accepted quotation → invoice (same lines and GST). One open invoice per quotation. */
    public static function fromQuote(array $q, ?int $ownerId): array
    {
        if ($inv = self::forQuote((int) $q['id'])) {
            return $inv;
        }
        $lead = $q['lead_id'] ? Saas::db()->table(OwnerLeads::T_LEADS)->where('id', $q['lead_id'])->get()->getRowArray() : null;
        $c    = $lead && $lead['company_id'] ? Saas::find((int) $lead['company_id']) : null;
        $date = date('Y-m-d');
        [$from, $to] = (float) $q['yearly_fee'] > 0 ? self::period($c, $date, (int) ($c['billing_months'] ?? 12) ?: 12) : [null, null];

        return self::insert([
            'company_id' => $c['id'] ?? null, 'quote_id' => $q['id'], 'lead_id' => $q['lead_id'], 'kind' => 'quote',
            'to_name' => $q['to_company'] ?: $q['to_name'], 'to_contact' => $q['to_company'] ? $q['to_name'] : null, 'to_phone' => $q['to_phone'], 'to_email' => $q['to_email'],
            'to_address' => $q['to_address'], 'to_gstin' => $q['to_gstin'], 'to_state' => $q['to_state'],
            'items' => json_encode(B::quoteLines($q)),
            'subtotal' => $q['subtotal'], 'gst_rate' => $q['gst_rate'], 'gst' => $q['gst'], 'total' => $q['total'],
            'invoice_date' => $date, 'due_date' => $date, 'period_from' => $from, 'period_to' => $to,
        ], $ownerId, 'Invoice for quotation ' . $q['quote_no']);
    }

    /**
     * New invoice for a company (renewal / setup fee / other) from the company page.
     * With paid_now the payment is recorded at once (receipt).
     */
    public static function forCompany(array $c, array $p, ?int $ownerId): array
    {
        $amount = round((float) ($p['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new RuntimeException('Enter the amount (before GST).');
        }
        $kind = in_array($p['kind'] ?? '', ['setup', 'renewal', 'other'], true) ? $p['kind'] : 'renewal';
        $rate = max(0, min(28, (float) (is_numeric($p['gst_rate'] ?? null) ? $p['gst_rate'] : B::biz()['gstRate'])));
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($p['invoice_date'] ?? $p['paid_on'] ?? '')) ? ($p['invoice_date'] ?? $p['paid_on']) : date('Y-m-d');
        $due  = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($p['due_date'] ?? '')) ? $p['due_date'] : $date;
        $from = $to = null;
        if ($kind === 'renewal' && ! empty($p['extend'])) {
            [$from, $to] = self::period($c, $date, max(1, (int) ($c['billing_months'] ?? 12)));
        }
        $desc = trim((string) ($p['description'] ?? '')) ?: match ($kind) {
            'setup'   => 'One-time setup, data import and training',
            'renewal' => 'Sygma Solar Suite subscription' . ($c['plan'] ? ' – ' . $c['plan'] : '') . ($from ? ' (' . date('d M Y', strtotime($from)) . ' to ' . date('d M Y', strtotime($to)) . ')' : ''),
            default   => 'Services',
        };
        $gst = round($amount * $rate / 100, 2);
        $inv = self::insert([
            'company_id' => $c['id'], 'kind' => $kind, 'to_name' => $c['name'], 'to_contact' => $c['contact_name'] ?: null, 'to_phone' => $c['phone'], 'to_email' => $c['email'],
            'to_gstin' => $c['gstin'] ?? null, 'to_state' => $c['state'] ?? null,
            'items' => json_encode([['d' => mb_substr($desc, 0, 255), 'qty' => 1, 'rate' => $amount, 'amt' => $amount]]),
            'subtotal' => $amount, 'gst_rate' => $rate, 'gst' => $gst, 'total' => round($amount + $gst, 2),
            'invoice_date' => $date, 'due_date' => $due, 'period_from' => $from, 'period_to' => $to, 'note' => B::sOut($p['note'] ?? null, 255),
        ], $ownerId, 'Invoice for ' . $c['name']);
        if (! empty($p['paid_now'])) {
            self::receive($inv, ['amount' => $inv['total'], 'paid_on' => $p['paid_on'] ?? $date, 'mode' => $p['mode'] ?? null, 'reference' => $p['reference'] ?? null], $ownerId);
            $inv = self::find((int) $inv['id']);
        }

        return $inv;
    }

    private static function insert(array $row, ?int $ownerId, string $log): array
    {
        $now = date('Y-m-d H:i:s');
        $db  = Saas::db();
        $db->table(self::T)->insert($row + ['invoice_no' => self::nextNo(), 'token' => bin2hex(random_bytes(20)), 'paid' => 0, 'status' => 'unpaid',
            'owner_id' => $ownerId, 'created_at' => $now, 'updated_at' => $now]);
        $inv = self::find((int) $db->insertID());
        Saas::log('invoice', $inv['company_id'] ? (int) $inv['company_id'] : null, $inv['invoice_no'] . ' ₹' . number_format((float) $inv['total'], 2) . ' – ' . $log, $ownerId);

        return $inv;
    }

    /** Record a payment against an invoice → receipt RC/…; part payments allowed up to the balance. */
    public static function receive(array $inv, array $p, ?int $ownerId): array
    {
        if ($inv['status'] === 'cancelled') {
            throw new RuntimeException('This invoice is cancelled.');
        }
        $bal    = self::balance($inv);
        $amount = round((float) ($p['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new RuntimeException('Enter the amount received.');
        }
        if ($amount > $bal + 0.001) {
            throw new RuntimeException('The amount is more than the balance (' . B::inr($bal) . ').');
        }
        $db = Saas::db();
        $db->table(B::T_PAYMENTS)->insert([
            'invoice_no' => B::nextNo(B::T_PAYMENTS, 'invoice_no', 'RC'), 'company_id' => (int) ($inv['company_id'] ?? 0), 'invoice_id' => $inv['id'], 'kind' => 'receipt',
            'description' => 'Payment for invoice ' . $inv['invoice_no'], 'amount' => $amount, 'gst_rate' => 0, 'gst' => 0, 'total' => $amount,
            'paid_on' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($p['paid_on'] ?? '')) ? $p['paid_on'] : date('Y-m-d'),
            'mode' => isset(B::MODES[$p['mode'] ?? '']) ? $p['mode'] : null, 'reference' => B::sOut($p['reference'] ?? null, 100), 'note' => B::sOut($p['note'] ?? null, 255),
            'owner_id' => $ownerId, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        $rc = $db->table(B::T_PAYMENTS)->where('id', $db->insertID())->get()->getRowArray();
        self::refresh((int) $inv['id']);
        Saas::log('payment', $inv['company_id'] ? (int) $inv['company_id'] : null, $rc['invoice_no'] . ' ₹' . number_format($amount, 2) . ' for ' . $inv['invoice_no'], $ownerId);

        return $rc;
    }

    /** Paid amount and status from the receipts; a fully paid invoice moves the company's paid-until date (and back when no longer paid). */
    public static function refresh(int $id): array
    {
        $db   = Saas::db();
        $inv  = self::find($id);
        $paid = round((float) ($db->table(B::T_PAYMENTS)->selectSum('total', 's')->where('invoice_id', $id)->get()->getRow()->s ?? 0), 2);
        $status = $inv['status'] === 'cancelled' ? 'cancelled' : ($paid >= (float) $inv['total'] - 0.001 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'));
        $up = ['paid' => $paid, 'status' => $status, 'updated_at' => date('Y-m-d H:i:s')];
        $c  = $inv['company_id'] ? Saas::find((int) $inv['company_id']) : null;
        if ($c && $inv['period_to']) {
            if ($status === 'paid' && ! $inv['period_applied']) {
                $cu = ['updated_at' => date('Y-m-d H:i:s')];
                if (! $c['expires_on'] || $c['expires_on'] < $inv['period_to']) {
                    $cu += ['expires_on' => $inv['period_to'], 'reminded_on' => null, 'reminded_days' => null];
                }
                if ($c['status'] === 'trial') {
                    $cu['status'] = 'active';
                }
                $db->table(Saas::T_COMPANIES)->where('id', $c['id'])->update($cu);
                $up += ['period_applied' => 1, 'prev_expires_on' => $c['expires_on']];
            } elseif ($status !== 'paid' && $inv['period_applied']) {
                if ($c['expires_on'] === $inv['period_to'] && $inv['prev_expires_on'] !== $inv['period_to']) {
                    $db->table(Saas::T_COMPANIES)->where('id', $c['id'])->update(['expires_on' => $inv['prev_expires_on'], 'updated_at' => date('Y-m-d H:i:s')]);
                }
                $up['period_applied'] = 0;
            }
        }
        $db->table(self::T)->where('id', $id)->update($up);

        return self::find($id);
    }

    /** A company was created from a lead: its invoices (from the quotation) now belong to it. */
    public static function linkCompany(int $leadId, int $companyId): void
    {
        $db = Saas::db();
        foreach ($db->table(self::T)->where('lead_id', $leadId)->where('company_id', null)->get()->getResultArray() as $inv) {
            $db->table(self::T)->where('id', $inv['id'])->update(['company_id' => $companyId]);
            $db->table(B::T_PAYMENTS)->where('invoice_id', $inv['id'])->update(['company_id' => $companyId]);
            self::refresh((int) $inv['id']);
        }
    }

    /** Invoices with a balance, oldest due first. */
    public static function due(): array
    {
        return Saas::db()->table(self::T)->whereIn('status', ['unpaid', 'partial'])->orderBy('due_date')->orderBy('id')->get()->getResultArray();
    }

    public static function sendText(array $inv): string
    {
        $b   = B::biz();
        $bal = self::balance($inv);

        return 'Dear ' . $inv['to_name'] . ",\n\nPlease find invoice " . $inv['invoice_no'] . ' for ' . B::inr((float) $inv['total']) . '.'
            . ($bal > 0 ? ' Amount due: ' . B::inr($bal) . ($inv['due_date'] ? ' by ' . date('d M Y', strtotime($inv['due_date'])) : '') . '.' : ' Fully paid – thank you.')
            . "\n\nView / download (PDF): " . self::link($inv) . ($bal > 0 && $b['bizBank'] ? "\n\nPayment details:\n" . $b['bizBank'] : '') . "\n\nRegards,\n{$b['bizName']}" . ($b['bizPhone'] ? "\n" . $b['bizPhone'] : '');
    }

    public static function receiptText(array $rc, array $inv): string
    {
        $b   = B::biz();
        $bal = self::balance($inv);
        $c   = $inv['company_id'] ? Saas::find((int) $inv['company_id']) : null;

        return 'Dear ' . $inv['to_name'] . ",\n\nThank you for your payment of " . B::inr((float) $rc['total']) . ' towards invoice ' . $inv['invoice_no'] . '. Receipt: ' . $rc['invoice_no'] . '.'
            . ($bal > 0 ? "\nBalance due: " . B::inr($bal) . '.' : '')
            . ($bal <= 0 && $inv['period_to'] && $c ? "\nYour Sygma Solar Suite subscription is paid until " . date('d M Y', strtotime(max((string) $c['expires_on'], $inv['period_to']))) . '.' : '')
            . "\n\nDownload the receipt (PDF): " . B::invoiceLink($rc) . "\n\nRegards,\n{$b['bizName']}";
    }

    public static function waUrl(?string $phone, string $text): string
    {
        $d = preg_replace('/\D/', '', (string) $phone);

        return 'https://wa.me/' . (strlen($d) === 10 ? '91' . $d : $d) . '?text=' . rawurlencode($text);
    }
}
