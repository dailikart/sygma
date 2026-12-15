<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * The software owner's own billing (owner panel): our business details, quotations to leads,
 * subscription payments / invoices of client companies and renewal reminders.
 * Owner tables only (saas_quotes, saas_payments, saas_settings); never inside a client company.
 */
class OwnerBilling
{
    public const T_QUOTES   = 'saas_quotes';
    public const T_PAYMENTS = 'saas_payments';

    /** Days before (and after) the paid-until date when the client is reminded. */
    public const REMIND_DAYS = [30, 15, 7, 3, 1, 0, -3, -7];

    public const MODES = ['bank' => 'Bank transfer / NEFT', 'upi' => 'UPI', 'cheque' => 'Cheque', 'cash' => 'Cash', 'card' => 'Card / online'];

    public static function install(BaseConnection $db, $forge): void
    {
        if (! $db->tableExists(self::T_QUOTES, false)) {
            $forge->addField([
                'id'          => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
                'quote_no'    => ['type' => 'VARCHAR', 'constraint' => 30],
                'token'       => ['type' => 'VARCHAR', 'constraint' => 48],
                'lead_id'     => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'to_name'     => ['type' => 'VARCHAR', 'constraint' => 150],
                'to_company'  => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
                'to_phone'    => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
                'to_email'    => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
                'to_address'  => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'to_gstin'    => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
                'to_state'    => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
                'plan'        => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'users'       => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'setup_fee'   => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
                'yearly_fee'  => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
                'items'       => ['type' => 'TEXT', 'null' => true],
                'gst_rate'    => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 18],
                'subtotal'    => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
                'gst'         => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
                'total'       => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
                'valid_until' => ['type' => 'DATE', 'null' => true],
                'modules'     => ['type' => 'TEXT', 'null' => true],
                'terms'       => ['type' => 'TEXT', 'null' => true],
                'status'      => ['type' => 'VARCHAR', 'constraint' => 12, 'default' => 'draft'], // draft | sent | accepted | declined
                'sent_at'     => ['type' => 'DATETIME', 'null' => true],
                'viewed_at'   => ['type' => 'DATETIME', 'null' => true],
                'accepted_at' => ['type' => 'DATETIME', 'null' => true],
                'accepted_by' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
                'owner_id'    => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'created_at'  => ['type' => 'DATETIME', 'null' => true],
                'updated_at'  => ['type' => 'DATETIME', 'null' => true],
            ]);
            $forge->addPrimaryKey('id');
            $forge->addUniqueKey('quote_no');
            $forge->addUniqueKey('token');
            $forge->addKey('lead_id');
            $forge->createTable(self::T_QUOTES, true);
        }
        if (! $db->tableExists(self::T_PAYMENTS, false)) {
            $forge->addField([
                'id'          => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
                'invoice_no'  => ['type' => 'VARCHAR', 'constraint' => 30],
                'company_id'  => ['type' => 'INT', 'unsigned' => true],
                'kind'        => ['type' => 'VARCHAR', 'constraint' => 12, 'default' => 'renewal'], // setup | renewal | other
                'description' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'period_from' => ['type' => 'DATE', 'null' => true],
                'period_to'   => ['type' => 'DATE', 'null' => true],
                'amount'      => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
                'gst_rate'    => ['type' => 'DECIMAL', 'constraint' => '5,2', 'default' => 18],
                'gst'         => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
                'total'       => ['type' => 'DECIMAL', 'constraint' => '12,2', 'default' => 0],
                'paid_on'     => ['type' => 'DATE', 'null' => true],
                'mode'        => ['type' => 'VARCHAR', 'constraint' => 12, 'null' => true],
                'reference'   => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'note'        => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'owner_id'    => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'created_at'  => ['type' => 'DATETIME', 'null' => true],
            ]);
            $forge->addPrimaryKey('id');
            $forge->addUniqueKey('invoice_no');
            $forge->addKey('company_id');
            $forge->createTable(self::T_PAYMENTS, true);
        }
        if ($db->tableExists(self::T_PAYMENTS, false) && ! $db->fieldExists('prev_expires_on', self::T_PAYMENTS)) {
            // paid-until before this payment, so deleting the payment puts it back exactly
            $forge->addColumn(self::T_PAYMENTS, ['prev_expires_on' => ['type' => 'DATE', 'null' => true]]);
        }
        OwnerInvoices::install($db, $forge);
        $t = Saas::T_COMPANIES;
        if ($db->tableExists($t, false) && ! $db->fieldExists('yearly_fee', $t)) {
            $forge->addColumn($t, [
                'yearly_fee'     => ['type' => 'DECIMAL', 'constraint' => '12,2', 'null' => true],
                'billing_months' => ['type' => 'INT', 'unsigned' => true, 'default' => 12],
                'reminded_on'    => ['type' => 'DATE', 'null' => true],
                'reminded_days'  => ['type' => 'INT', 'null' => true],
            ]);
        }
    }

    // ---- our business details --------------------------------------------------

    public const BUSINESS = [
        'bizName' => 'Business name', 'bizAddress' => 'Address', 'bizState' => 'State', 'bizGstin' => 'GSTIN', 'bizPhone' => 'Phone / WhatsApp',
        'bizEmail' => 'Email', 'bizBank' => 'Bank details / UPI', 'gstRate' => 'GST %', 'quoteTerms' => 'Quotation terms', 'quoteValidDays' => 'Quotation valid for (days)',
    ];

    public static function biz(): array
    {
        $out = [];
        foreach (array_keys(self::BUSINESS) as $k) {
            $out[$k] = OwnerLeads::get($k);
        }
        $out['bizName']        = $out['bizName'] ?: 'Sygma Solar Suite';
        $out['gstRate']        = $out['gstRate'] !== '' ? $out['gstRate'] : '18';
        $out['quoteValidDays'] = $out['quoteValidDays'] !== '' ? $out['quoteValidDays'] : '15';
        $out['quoteTerms']     = $out['quoteTerms'] ?: "1. Setup fee is payable with the order; it covers installation, data setup and training.\n2. The yearly subscription is payable in advance and includes updates, cloud hosting, backups and support.\n3. GST extra as shown.\n4. Your data stays yours; it can be exported at any time.";

        return $out;
    }

    // ---- numbers and tax ---------------------------------------------------------

    public static function fy(?string $date = null): string
    {
        $t = strtotime($date ?: date('Y-m-d'));
        $y = (int) date('Y', $t);
        $s = (int) date('n', $t) >= 4 ? $y : $y - 1;

        return $s . '-' . substr((string) ($s + 1), 2);
    }

    public static function nextNo(string $table, string $col, string $prefix): string
    {
        $base = $prefix . '/' . self::fy() . '/';
        $last = Saas::db()->table($table)->select($col)->like($col, $base, 'after')->orderBy('id', 'DESC')->get()->getRow()->{$col} ?? null;
        $n    = $last ? (int) substr($last, strlen($base)) + 1 : 1;

        return $base . str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }

    /** CGST + SGST when the client is in our state (or unknown), else IGST. */
    public static function taxSplit(float $gst, ?string $clientState): array
    {
        $ours = strtolower(trim(self::biz()['bizState']));
        $them = strtolower(trim((string) $clientState));
        if ($ours === '' || $them === '' || $ours === $them) {
            $half = round($gst / 2, 2);

            return ['CGST' => $half, 'SGST' => round($gst - $half, 2)];
        }

        return ['IGST' => round($gst, 2)];
    }

    // ---- quotations ------------------------------------------------------------

    /** "25 users", "Unlimited users" (plan without a limit, e.g. Pro) or "" (custom, not given). */
    public static function usersText(array $q): string
    {
        if ((int) ($q['users'] ?? 0) > 0) {
            return (int) $q['users'] . ' users';
        }
        $k = Features::planKey((string) ($q['plan'] ?? ''));

        return $k !== null && empty(Features::plans()[$k]['users']) ? 'Unlimited users' : '';
    }

    /** @return list<array{d:string,qty:float,rate:float,amt:float}> */
    public static function quoteLines(array $q): array
    {
        $lines = [];
        if ((float) $q['setup_fee'] > 0) {
            $lines[] = ['d' => 'One-time setup, data import and training', 'qty' => 1, 'rate' => (float) $q['setup_fee']];
        }
        if ((float) $q['yearly_fee'] > 0) {
            $lines[] = ['d' => 'Yearly subscription' . ($q['plan'] ? ' – ' . $q['plan'] : '') . (($u = self::usersText($q)) !== '' ? ' (' . $u . ')' : '')
                . ': cloud hosting, updates, backups and support', 'qty' => 1, 'rate' => (float) $q['yearly_fee']];
        }
        foreach ((array) json_decode((string) ($q['items'] ?? ''), true) as $it) {
            if (! empty($it['d']) && (float) ($it['rate'] ?? 0) != 0) {
                $lines[] = ['d' => (string) $it['d'], 'qty' => max(0.01, (float) ($it['qty'] ?? 1)), 'rate' => (float) $it['rate']];
            }
        }
        foreach ($lines as &$l) {
            $l['amt'] = round($l['qty'] * $l['rate'], 2);
        }

        return $lines;
    }

    /** Saves a quotation (new or changed) from form input; returns its row. */
    public static function saveQuote(array $p, ?array $old, ?int $ownerId): array
    {
        $db    = Saas::db();
        $items = [];
        foreach ((array) ($p['item_d'] ?? []) as $i => $d) {
            if (trim((string) $d) !== '' && is_numeric($p['item_rate'][$i] ?? null)) {
                $items[] = ['d' => mb_substr(trim((string) $d), 0, 200), 'qty' => is_numeric($p['item_qty'][$i] ?? null) ? (float) $p['item_qty'][$i] : 1, 'rate' => (float) $p['item_rate'][$i]];
            }
        }
        $row = [
            'to_name' => mb_substr(trim((string) ($p['to_name'] ?? '')), 0, 150), 'to_company' => self::s($p['to_company'] ?? null, 150),
            'to_phone' => LeadInbox::phone((string) ($p['to_phone'] ?? '')) ?: null, 'to_email' => self::s($p['to_email'] ?? null, 150),
            'to_address' => self::s($p['to_address'] ?? null, 255), 'to_gstin' => strtoupper((string) self::s($p['to_gstin'] ?? null, 20)) ?: null,
            'to_state' => self::s($p['to_state'] ?? null, 60), 'plan' => self::s($p['plan'] ?? null, 100),
            'users' => (int) ($p['users'] ?? 0) > 0 ? (int) $p['users'] : null,
            'setup_fee' => max(0, round((float) ($p['setup_fee'] ?? 0), 2)), 'yearly_fee' => max(0, round((float) ($p['yearly_fee'] ?? 0), 2)),
            'items' => $items ? json_encode($items) : null, 'gst_rate' => max(0, min(28, (float) (is_numeric($p['gst_rate'] ?? null) ? $p['gst_rate'] : self::biz()['gstRate']))),
            'valid_until' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($p['valid_until'] ?? '')) ? $p['valid_until'] : null,
            'modules' => self::s($p['modules'] ?? null, 2000), 'terms' => self::s($p['terms'] ?? null, 4000), 'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($row['to_name'] === '') {
            throw new RuntimeException('Enter the name the quotation is addressed to.');
        }
        $sub = array_sum(array_column(self::quoteLines($row), 'amt'));
        if ($sub <= 0) {
            throw new RuntimeException('Enter the setup fee, the yearly subscription or at least one line with an amount.');
        }
        $row['subtotal'] = round($sub, 2);
        $row['gst']      = round($sub * $row['gst_rate'] / 100, 2);
        $row['total']    = round($row['subtotal'] + $row['gst'], 2);
        if ($old) {
            $db->table(self::T_QUOTES)->where('id', $old['id'])->update($row);
            $id = (int) $old['id'];
        } else {
            $row += ['quote_no' => self::nextNo(self::T_QUOTES, 'quote_no', 'SQ'), 'token' => bin2hex(random_bytes(20)),
                'lead_id' => (int) ($p['lead_id'] ?? 0) ?: null, 'status' => 'draft', 'owner_id' => $ownerId, 'created_at' => date('Y-m-d H:i:s')];
            $db->table(self::T_QUOTES)->insert($row);
            $id = (int) $db->insertID();
        }
        $q = self::quote($id);
        if ($q['lead_id']) {
            $db->table(OwnerLeads::T_LEADS)->where('id', $q['lead_id'])->update(['quote_plan' => $q['plan'], 'quote_users' => $q['users'],
                'quote_amount' => $q['total'], 'quote_valid_until' => $q['valid_until'], 'updated_at' => date('Y-m-d H:i:s')]);
        }

        return $q;
    }

    public static function quote(int $id): ?array
    {
        return Saas::db()->table(self::T_QUOTES)->where('id', $id)->get()->getRowArray() ?: null;
    }

    public static function quoteByToken(string $token): ?array
    {
        return preg_match('/^[a-f0-9]{40}$/', $token) ? (Saas::db()->table(self::T_QUOTES)->where('token', $token)->get()->getRowArray() ?: null) : null;
    }

    /** The quotation was sent: status, lead stage "Quotation sent" and a note. */
    public static function markSent(array $q, string $how, ?int $ownerId): void
    {
        $now = date('Y-m-d H:i:s');
        Saas::db()->table(self::T_QUOTES)->where('id', $q['id'])->update(['status' => $q['status'] === 'accepted' ? 'accepted' : 'sent', 'sent_at' => $q['sent_at'] ?: $now]);
        if ($q['lead_id'] && ($l = Saas::db()->table(OwnerLeads::T_LEADS)->where('id', $q['lead_id'])->get()->getRowArray())) {
            $up = ['updated_at' => $now, 'quote_sent_at' => $l['quote_sent_at'] ?: $now, 'next_followup' => date('Y-m-d', strtotime('+2 days'))];
            if (in_array($l['stage'], ['new', 'contacted', 'demo_scheduled', 'demo_given'], true)) {
                $up['stage'] = 'quotation_sent';
                OwnerLeads::note((int) $l['id'], 'stage', OwnerLeads::STAGES[$l['stage']][0] . ' → Quotation sent', $ownerId);
            }
            Saas::db()->table(OwnerLeads::T_LEADS)->where('id', $l['id'])->update($up);
            OwnerLeads::note((int) $l['id'], 'quote', 'Quotation ' . $q['quote_no'] . ' (₹' . number_format((float) $q['total'], 2) . ') sent by ' . $how, $ownerId);
        }
    }

    public static function waText(array $q, string $link): string
    {
        $b = self::biz();

        return "Dear {$q['to_name']},\n\nThank you for your interest in Sygma Solar Suite. Please find our quotation {$q['quote_no']}"
            . ' for ₹' . number_format((float) $q['total'], 2) . " (incl. GST):\n{$link}\n\nYou can view, download and accept it at this link."
            . ($q['valid_until'] ? ' Valid until ' . date('d M Y', strtotime($q['valid_until'])) . '.' : '') . "\n\nRegards,\n{$b['bizName']}" . ($b['bizPhone'] ? "\n" . $b['bizPhone'] : '');
    }

    // ---- subscriptions -----------------------------------------------------------

    /** Records a payment; for a renewal the paid-until date moves forward by the billing period. */
    public static function recordPayment(array $c, array $p, ?int $ownerId): array
    {
        $amount = round((float) ($p['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new RuntimeException('Enter the amount (before GST).');
        }
        $kind   = in_array($p['kind'] ?? '', ['setup', 'renewal', 'other'], true) ? $p['kind'] : 'renewal';
        $rate   = max(0, min(28, (float) ($p['gst_rate'] ?? self::biz()['gstRate'])));
        $gst    = round($amount * $rate / 100, 2);
        $paidOn = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($p['paid_on'] ?? '')) ? $p['paid_on'] : date('Y-m-d');
        $from = $to = null;
        $months = max(1, (int) ($p['months'] ?? $c['billing_months'] ?? 12));
        if ($kind === 'renewal' && ! empty($p['extend'])) {
            // The first paid period starts on the payment date (a new company already has a year's paid-until
            // date from its creation; extending from there would count the first year twice). Later renewals
            // continue from the current paid-until date.
            $paidBefore = Saas::db()->table(self::T_PAYMENTS)->where('company_id', $c['id'])->where('period_to IS NOT NULL')->countAllResults() > 0;
            $start = $paidBefore && $c['expires_on'] && $c['expires_on'] >= date('Y-m-d', strtotime('-30 days')) ? date('Y-m-d', strtotime($c['expires_on'] . ' +1 day')) : $paidOn;
            $from  = $start;
            $to    = date('Y-m-d', strtotime($start . " +{$months} months -1 day"));
        }
        $desc = trim((string) ($p['description'] ?? '')) ?: match ($kind) {
            'setup'   => 'One-time setup, data import and training',
            'renewal' => 'Sygma Solar Suite subscription' . ($c['plan'] ? ' – ' . $c['plan'] : '') . ($from ? ' (' . date('d M Y', strtotime($from)) . ' to ' . date('d M Y', strtotime($to)) . ')' : ''),
            default   => 'Services',
        };
        $db = Saas::db();
        $db->table(self::T_PAYMENTS)->insert([
            'invoice_no' => self::nextNo(self::T_PAYMENTS, 'invoice_no', 'SI'), 'company_id' => $c['id'], 'kind' => $kind, 'description' => mb_substr($desc, 0, 255),
            'period_from' => $from, 'period_to' => $to, 'amount' => $amount, 'gst_rate' => $rate, 'gst' => $gst, 'total' => round($amount + $gst, 2),
            'paid_on' => $paidOn, 'mode' => isset(self::MODES[$p['mode'] ?? '']) ? $p['mode'] : null, 'reference' => self::s($p['reference'] ?? null, 100),
            'note' => self::s($p['note'] ?? null, 255), 'prev_expires_on' => $to ? $c['expires_on'] : null, 'owner_id' => $ownerId, 'created_at' => date('Y-m-d H:i:s'),
        ]);
        $pay = $db->table(self::T_PAYMENTS)->where('id', $db->insertID())->get()->getRowArray();
        $up  = ['updated_at' => date('Y-m-d H:i:s')];
        if ($to) {
            $up += ['expires_on' => $to, 'reminded_on' => null, 'reminded_days' => null];
            if ($c['status'] === 'trial') {
                $up['status'] = 'active';
            }
        }
        $db->table(Saas::T_COMPANIES)->where('id', $c['id'])->update($up);
        Saas::log('payment', (int) $c['id'], $pay['invoice_no'] . ' ₹' . number_format((float) $pay['total'], 2) . ($to ? ' – paid until ' . date('d-m-Y', strtotime($to)) : ''), $ownerId);

        return $pay;
    }

    /** Companies that are due: paid-until within $days (or already over). Demo companies are left out. */
    public static function due(int $days = 30): array
    {
        $limit = date('Y-m-d', strtotime("+{$days} days"));

        return array_values(array_filter(Saas::companies(), static fn ($c) => empty($c['is_demo']) && $c['status'] !== 'setup' && $c['expires_on'] && $c['expires_on'] <= $limit));
    }

    public static function daysLeft(array $c): ?int
    {
        return $c['expires_on'] ? (int) floor((strtotime($c['expires_on']) - strtotime(date('Y-m-d'))) / 86400) : null;
    }

    public static function reminderText(array $c): array
    {
        $b    = self::biz();
        $dl   = self::daysLeft($c);
        $when = $dl > 0 ? 'ends on ' . date('d M Y', strtotime($c['expires_on'])) . " (in {$dl} day" . ($dl === 1 ? '' : 's') . ')' : ($dl === 0 ? 'ends today' : 'ended on ' . date('d M Y', strtotime($c['expires_on'])));
        $fee  = (float) ($c['yearly_fee'] ?? 0);
        $amt  = $fee > 0 ? 'Renewal amount: ₹' . number_format($fee, 2) . ' + GST ' . rtrim(rtrim($b['gstRate'], '0'), '.') . '% = ₹' . number_format($fee * (1 + (float) $b['gstRate'] / 100), 2) . ".\n" : '';
        $subj = "Sygma Solar Suite subscription {$when} – {$c['name']}";
        $body = 'Dear ' . ($c['contact_name'] ?: $c['name']) . ",\n\nYour Sygma Solar Suite subscription for {$c['name']} (https://{$c['domain']}/) {$when}.\n"
            . $amt . ($b['bizBank'] ? "\nPayment details:\n{$b['bizBank']}\n" : '')
            . "\nPlease renew to keep using the software without a break. Your data is safe" . ($dl < 0 ? '; access returns as soon as the payment is received' : '') . ".\n\nRegards,\n{$b['bizName']}" . ($b['bizPhone'] ? "\n" . $b['bizPhone'] : '');

        return [$subj, $body];
    }

    /**
     * Daily reminders: emails each company on the reminder days and sends the owner one summary.
     *
     * @return list<string> lines for the log / command output
     */
    public static function runReminders(bool $force = false): array
    {
        $today = date('Y-m-d');
        if (! $force && OwnerLeads::get('remindersRunOn') === $today) {
            return [];
        }
        OwnerLeads::set('remindersRunOn', $today);
        $out = [];
        $due = [];
        foreach (self::due(30) as $c) {
            $dl = self::daysLeft($c);
            $due[] = $c;
            if (! in_array($dl, self::REMIND_DAYS, true) || ($c['reminded_on'] ?? null) === $today || ! filter_var($c['email'], FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            [$subj, $body] = self::reminderText($c);
            $r = self::mail((string) $c['email'], $subj, $body);
            Saas::db()->table(Saas::T_COMPANIES)->where('id', $c['id'])->update(['reminded_on' => $today, 'reminded_days' => $dl]);
            Saas::log('renewal_reminder', (int) $c['id'], ($r['ok'] ? 'emailed ' : 'email failed ') . $c['email'] . " ({$dl} days)" . ($r['ok'] ? '' : ': ' . ($r['error'] ?? '')), 0);
            $out[] = "{$c['code']}: " . ($r['ok'] ? 'reminder emailed' : 'email failed') . " ({$dl} days)";
        }
        $to = self::biz()['bizEmail'] ?: (string) env('saas.ownerEmail', '');
        if ($due && filter_var($to, FILTER_VALIDATE_EMAIL)) {
            $lines = array_map(static fn ($c) => '- ' . $c['name'] . ': ' . date('d M Y', strtotime($c['expires_on'])) . ' (' . self::daysLeft($c) . ' days)'
                . ($c['yearly_fee'] ? ', ₹' . number_format((float) $c['yearly_fee']) : '') . ($c['phone'] ? ', ' . $c['phone'] : ''), $due);
            self::mail($to, 'Renewals due: ' . count($due) . ' compan' . (count($due) === 1 ? 'y' : 'ies'), "Subscriptions ending in the next 30 days or already ended:\n\n" . implode("\n", $lines) . "\n\nOwner panel → Renewals");
            $out[] = 'summary sent to owner';
        }

        return $out;
    }

    /** Email from the owner panel, with the mailbox from .env (email.*). */
    public static function mail(string $to, string $subject, string $body, array $attachments = []): array
    {
        if (! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'No valid email address.'];
        }
        try {
            $email = service('email', null, false);
            $smtp  = self::smtp();
            $email->initialize(($smtp ? ['protocol' => 'smtp', 'SMTPHost' => $smtp['host'], 'SMTPUser' => $smtp['user'], 'SMTPPass' => $smtp['pass'],
                'SMTPPort' => $smtp['port'], 'SMTPCrypto' => $smtp['port'] === 587 ? 'tls' : 'ssl', 'SMTPTimeout' => 20] : [])
                + ['mailType' => 'html', 'charset' => 'UTF-8', 'newline' => "\r\n", 'CRLF' => "\r\n"]);
            $cfg  = config('Email');
            $from = $smtp ? $smtp['user'] : ($cfg->fromEmail ?: ('noreply@' . (env('saas.baseDomain') ?: 'localhost')));
            $email->setFrom($from, ($smtp['name'] ?? '') ?: ($cfg->fromName ?: self::biz()['bizName']));
            if (($reply = self::biz()['bizEmail']) && filter_var($reply, FILTER_VALIDATE_EMAIL)) {
                $email->setReplyTo($reply);
            }
            $email->setTo($to);
            $email->setSubject($subject);
            $email->setMessage(preg_replace('~(https?://[^\s<]+)~', '<a href="$1">$1</a>', nl2br(esc($body))));
            foreach ($attachments as $a) {
                if (is_file($a['path'])) {
                    $email->attach($a['path'], 'attachment', $a['name']);
                }
            }

            return $email->send(false) ? ['ok' => true] : ['ok' => false, 'error' => trim(strip_tags($email->printDebugger(['headers']))) ?: 'The mail server refused the message.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    /** SMTP mailbox saved in the owner panel (Business details → Email), or null to use .env. */
    public static function smtp(): ?array
    {
        $host = OwnerLeads::get('smtpHost');
        $user = OwnerLeads::get('smtpUser');
        if ($host === '' || $user === '') {
            return null;
        }
        $pass = OwnerLeads::get('smtpPass');
        if (str_starts_with($pass, 'enc:')) {
            try {
                $pass = service('encrypter')->decrypt(base64_decode(substr($pass, 4)));
            } catch (\Throwable) {
                $pass = '';
            }
        }
        if (str_contains(strtolower($host), 'gmail') || str_contains(strtolower($host), 'google')) {
            $pass = str_replace(' ', '', $pass);
        }

        return ['host' => preg_replace('#^(ssl|tls)://#i', '', $host), 'port' => (int) (OwnerLeads::get('smtpPort') ?: 465), 'user' => $user, 'pass' => $pass, 'name' => OwnerLeads::get('smtpName')];
    }

    public static function saveSmtp(array $p): void
    {
        foreach (['smtpHost', 'smtpPort', 'smtpUser', 'smtpName'] as $k) {
            OwnerLeads::set($k, trim((string) ($p[$k] ?? '')));
        }
        $pass = (string) ($p['smtpPass'] ?? '');
        if ($pass !== '') {
            try {
                $pass = 'enc:' . base64_encode(service('encrypter')->encrypt($pass));
            } catch (\Throwable) {
                // no encryption key in .env: keep as typed (the database is private to you)
            }
            OwnerLeads::set('smtpPass', $pass);
        }
    }

    /** Welcome email to a new client: address, company code, Super Admin login. */
    public static function welcomeText(array $c, string $email, ?string $password): array
    {
        $b    = self::biz();
        $base = (string) env('saas.baseDomain', '');
        $body = 'Dear ' . ($c['contact_name'] ?: $c['name']) . ",\n\nWelcome to Sygma Solar Suite! Your company's account is ready.\n\n"
            . "Open: https://{$c['domain']}/\n"
            . ($base !== '' ? "(or go to https://{$base}/login.html and enter the company code: {$c['code']})\n" : '')
            . "\nSuper Admin login\nEmail: {$email}\n" . ($password !== null ? "Password: {$password}\n" : '')
            . "\nPlease change the password after the first login (top right → My profile), then add your team in Administration → Users."
            . "\n\nNeed help? " . ($b['bizPhone'] ? "Call / WhatsApp {$b['bizPhone']}" : 'Reply to this email') . ".\n\nRegards,\n{$b['bizName']}";

        return ['Your Sygma Solar Suite login – ' . $c['name'], $body];
    }

    /** Public link to a paid invoice (customer opens / downloads it without a login). */
    public static function invoiceLink(array $p): string
    {
        return site_url('owner/i/' . (int) $p['id'] . '/' . Saas::sign('invoice|' . $p['id'] . '|' . $p['invoice_no']));
    }

    /** WhatsApp text for a payment: thanks, amount, invoice no, paid-until and the PDF link. */
    public static function paymentWaText(array $p, array $c): string
    {
        return 'Dear ' . ($c['contact_name'] ?: $c['name']) . ",\n\nThank you for your payment of " . self::inr((float) $p['total']) . '. We have received it.'
            . "\nInvoice: " . $p['invoice_no'] . ($p['period_to'] ? "\nYour Sygma Solar Suite subscription is paid until " . date('d M Y', strtotime($p['period_to'])) . '.' : '')
            . "\n\nDownload the invoice (PDF): " . self::invoiceLink($p) . "\n\nRegards,\n" . self::biz()['bizName'];
    }

    /** Trimmed text cut to $max, or null when empty (for other owner libraries). */
    public static function sOut($v, int $max): ?string
    {
        return self::s($v, $max);
    }

    public static function inr(float $n): string
    {
        return '₹' . number_format($n, 2);
    }

    private static function s($v, int $max): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : mb_substr($v, 0, $max);
    }
}
