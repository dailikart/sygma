<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use RuntimeException;

/**
 * The software owner's own sales pipeline (owner panel → Leads): solar companies
 * interested in Sygma Solar Suite, from Meta Lead Ads, the website demo form or
 * typed in. Stages up to "Won", when the lead becomes a company.
 * Stored in the owner tables (saas_leads, saas_lead_notes, saas_settings), never
 * inside a client company.
 */
class OwnerLeads
{
    public const T_LEADS = 'saas_leads';
    public const T_NOTES = 'saas_lead_notes';
    public const T_SET   = 'saas_settings';

    public const STAGES = [
        'new'            => ['New', 'info'],
        'contacted'      => ['Contacted', 'primary'],
        'demo_scheduled' => ['Demo scheduled', 'warning'],
        'demo_given'     => ['Demo given', 'warning'],
        'quotation_sent' => ['Quotation sent', 'primary'],
        'negotiation'    => ['Negotiation', 'primary'],
        'won'            => ['Won – company created', 'success'],
        'lost'           => ['Lost', 'secondary'],
    ];

    public const SOURCES = ['meta' => 'Facebook / Instagram ad', 'website' => 'Website demo form', 'trial' => 'Free trial signup', 'phone' => 'Phone / WhatsApp', 'referral' => 'Referral', 'indiamart' => 'IndiaMART', 'event' => 'Event / visit', 'other' => 'Other'];

    public static function install(BaseConnection $db, $forge): void
    {
        if (! $db->tableExists(self::T_LEADS, false)) {
            $forge->addField([
                'id'                => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
                'name'              => ['type' => 'VARCHAR', 'constraint' => 150],
                'company_name'      => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
                'phone'             => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
                'email'             => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
                'city'              => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
                'state'             => ['type' => 'VARCHAR', 'constraint' => 60, 'null' => true],
                'source'            => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'other'],
                'campaign'          => ['type' => 'VARCHAR', 'constraint' => 190, 'null' => true],
                'external_ref'      => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
                'stage'             => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'new'],
                'interest'          => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'next_followup'     => ['type' => 'DATE', 'null' => true],
                'demo_at'           => ['type' => 'DATETIME', 'null' => true],
                'demo_given_at'     => ['type' => 'DATETIME', 'null' => true],
                'quote_plan'        => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'quote_users'       => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'quote_amount'      => ['type' => 'DECIMAL', 'constraint' => '12,2', 'null' => true],
                'quote_valid_until' => ['type' => 'DATE', 'null' => true],
                'quote_sent_at'     => ['type' => 'DATETIME', 'null' => true],
                'quote_note'        => ['type' => 'TEXT', 'null' => true],
                'lost_reason'       => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
                'company_id'        => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'notes'             => ['type' => 'TEXT', 'null' => true],
                'created_at'        => ['type' => 'DATETIME', 'null' => true],
                'updated_at'        => ['type' => 'DATETIME', 'null' => true],
            ]);
            $forge->addPrimaryKey('id');
            $forge->addKey('stage');
            $forge->addKey('phone');
            $forge->addKey('next_followup');
            $forge->addUniqueKey('external_ref');
            $forge->createTable(self::T_LEADS, true);
        }
        if (! $db->tableExists(self::T_NOTES, false)) {
            $forge->addField([
                'id'         => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
                'lead_id'    => ['type' => 'INT', 'unsigned' => true],
                'owner_id'   => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'kind'       => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'note'],
                'text'       => ['type' => 'TEXT'],
                'created_at' => ['type' => 'DATETIME', 'null' => true],
            ]);
            $forge->addPrimaryKey('id');
            $forge->addKey('lead_id');
            $forge->createTable(self::T_NOTES, true);
        }
        MetaConnect::install($db, $forge);
        WaCloud::install($db, $forge);
        if (! $db->tableExists(self::T_SET, false)) {
            $forge->addField([
                'k' => ['type' => 'VARCHAR', 'constraint' => 60],
                'v' => ['type' => 'TEXT', 'null' => true],
            ]);
            $forge->addPrimaryKey('k');
            $forge->createTable(self::T_SET, true);
        }
    }

    public static function get(string $k, string $default = ''): string
    {
        $r = Saas::db()->table(self::T_SET)->where('k', $k)->get()->getRowArray();

        return $r ? (string) $r['v'] : $default;
    }

    public static function set(string $k, ?string $v): void
    {
        $db = Saas::db();
        $db->table(self::T_SET)->where('k', $k)->delete();
        $db->table(self::T_SET)->insert(['k' => $k, 'v' => $v]);
    }

    /** A random token kept in the owner settings (Meta verify token). */
    public static function secret(string $k): string
    {
        $v = self::get($k);
        if ($v === '') {
            $v = bin2hex(random_bytes(16));
            self::set($k, $v);
        }

        return $v;
    }

    /**
     * Adds a lead, or adds the new details to an open lead with the same phone / email.
     *
     * @return array{0:string,1:int} ['added'|'merged'|'skipped', lead id]
     */
    public static function add(string $source, ?string $ref, array $f, ?int $ownerId = null): array
    {
        $db  = Saas::db();
        $now = date('Y-m-d H:i:s');
        if ($ref) {
            $have = $db->table(self::T_LEADS)->where('external_ref', $ref)->get()->getRowArray();
            if ($have) {
                return [self::fillMissing($have, $f, $ownerId) ? 'filled' : 'skipped', (int) $have['id']];
            }
        }
        $phone = LeadInbox::phone((string) ($f['phone'] ?? ''));
        $email = strtolower(trim((string) ($f['email'] ?? '')));
        $note  = trim((string) ($f['note'] ?? ''));
        $b     = $db->table(self::T_LEADS)->whereNotIn('stage', ['won', 'lost']);
        if ($phone !== '' || $email !== '') {
            $b->groupStart();
            if ($phone !== '') {
                $b->where('phone', $phone);
            }
            if ($email !== '') {
                $phone !== '' ? $b->orWhere('email', $email) : $b->where('email', $email);
            }
            $b->groupEnd();
            if ($open = $b->orderBy('id', 'DESC')->get()->getRowArray()) {
                self::note((int) $open['id'], 'enquiry', 'Enquired again (' . (self::SOURCES[$source] ?? $source) . ')' . ($note !== '' ? ":\n" . $note : ''), $ownerId);
                $db->table(self::T_LEADS)->where('id', $open['id'])->update(['updated_at' => $now, 'next_followup' => date('Y-m-d')]);

                return ['merged', (int) $open['id']];
            }
        }
        $name = trim((string) ($f['name'] ?? '')) ?: (trim((string) ($f['company_name'] ?? '')) ?: ($phone ?: ($email ?: 'Enquiry')));
        $db->table(self::T_LEADS)->insert([
            'name' => mb_substr($name, 0, 150), 'company_name' => self::s($f['company_name'] ?? null, 150), 'phone' => $phone ?: null,
            'email' => $email ?: null, 'city' => self::s($f['city'] ?? null, 80), 'state' => self::s($f['state'] ?? null, 60),
            'source' => isset(self::SOURCES[$source]) ? $source : 'other', 'campaign' => self::s($f['campaign'] ?? null, 190),
            'external_ref' => $ref ?: null, 'stage' => 'new', 'interest' => self::s($f['interest'] ?? null, 255),
            'next_followup' => date('Y-m-d'), 'notes' => $note ?: null, 'created_at' => self::receivedAt($f) ?? $now, 'updated_at' => $now,
        ]);
        $id = (int) $db->insertID();
        self::note($id, 'created', 'Lead from ' . (self::SOURCES[$source] ?? $source) . (! empty($f['campaign']) ? ' – ' . $f['campaign'] : ''), $ownerId);

        if ($source !== 'other' && $ownerId === null) {
            self::alert($id); // came in by itself (ad, website): tell the owner now
        }

        return ['added', $id];
    }

    /**
     * A lead saved earlier with only its Meta lead ID (the answers could not be read then, e.g. the
     * Page token had expired): fill in the name, phone, email … now that they are known.
     */
    private static function fillMissing(array $lead, array $f, ?int $ownerId): bool
    {
        $phone = LeadInbox::phone((string) ($f['phone'] ?? ''));
        $email = strtolower(trim((string) ($f['email'] ?? '')));
        if ((string) ($lead['phone'] ?? '') !== '' || (string) ($lead['email'] ?? '') !== '' || ($phone === '' && $email === '')) {
            return false;
        }
        $set = ['phone' => $phone ?: null, 'email' => $email ?: null, 'updated_at' => date('Y-m-d H:i:s')];
        if ($at = self::receivedAt($f)) {
            $set['created_at'] = $at;
        }
        if (($n = trim((string) ($f['name'] ?? ''))) !== '') {
            $set['name'] = mb_substr($n, 0, 150);
        }
        foreach (['company_name' => 150, 'city' => 80, 'state' => 60, 'campaign' => 190, 'interest' => 255] as $k => $max) {
            if (empty($lead[$k]) && ($v = self::s($f[$k] ?? null, $max)) !== null) {
                $set[$k] = $v;
            }
        }
        $note = trim((string) ($f['note'] ?? ''));
        if ($note !== '') {
            $set['notes'] = trim(preg_replace('/^Lead ID \d+: (could not read the answers|add the Page access token)[^\n]*\n?/m', '', (string) $lead['notes']) . "\n" . $note);
        }
        Saas::db()->table(self::T_LEADS)->where('id', $lead['id'])->update($set);
        self::note((int) $lead['id'], 'enquiry', 'Details read from Meta: ' . trim(($set['name'] ?? $lead['name']) . ' ' . ($phone ?: $email)), $ownerId);

        return true;
    }

    /** The time Meta says the form was filled (Y-m-d H:i:s), if known and sensible. */
    private static function receivedAt(array $f): ?string
    {
        $at = (string) ($f['received_at'] ?? '');

        return $at !== '' && strtotime($at) <= time() && strtotime($at) > time() - 400 * 86400 ? $at : null;
    }

    /** Kinds of history entry that mean the lead was actually contacted. */
    public const CONTACT_KINDS = ['call', 'whatsapp', 'email', 'meeting'];

    /** Adds a history entry; $at (Y-m-d H:i:s) is when it happened, now by default. */
    public static function note(int $leadId, string $kind, string $text, ?int $ownerId = null, ?string $at = null): void
    {
        Saas::db()->table(self::T_NOTES)->insert(['lead_id' => $leadId, 'owner_id' => $ownerId, 'kind' => $kind, 'text' => mb_substr($text, 0, 5000), 'created_at' => $at ?? date('Y-m-d H:i:s')]);
    }

    /** The latest contact (call, WhatsApp, email, meeting or note) of each lead: [lead_id => note row]. */
    public static function lastContacts(array $leadIds): array
    {
        if (! $leadIds) {
            return [];
        }
        $rows = Saas::db()->table(self::T_NOTES)->select('lead_id, kind, text, created_at')->whereIn('lead_id', $leadIds)
            ->whereIn('kind', [...self::CONTACT_KINDS, 'note'])->orderBy('created_at')->orderBy('id')->get()->getResultArray();
        $out = [];
        foreach ($rows as $r) {
            $out[$r['lead_id']] = $r; // later rows win
        }
        return $out;
    }

    /** Meta Lead Ads: the lead's answers from the Graph API (or the reason they could not be read). */
    public static function metaLead(string $leadgenId, ?string $token = null): array
    {
        $token = $token ?: self::get('metaPageToken');
        $f     = ['note' => '', 'campaign' => ''];
        if ($token === '') {
            $f['note'] = "Lead ID {$leadgenId}: add the Page access token in Leads → Meta ads setup to read the answers.";

            return $f;
        }
        $url = rtrim(self::get('metaGraphUrl', 'https://graph.facebook.com/v27.0'), '/') . '/' . rawurlencode($leadgenId) . '?' . http_build_query([
            'fields' => 'field_data,created_time,ad_name,campaign_name,form_id,platform', 'access_token' => $token]);
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8]);
        $body = curl_exec($ch);
        $err  = $body === false ? curl_error($ch) : '';
        curl_close($ch);
        $data = is_string($body) ? json_decode($body, true) : null;
        if (! is_array($data) || ! isset($data['field_data'])) {
            $f['note'] = "Lead ID {$leadgenId}: could not read the answers from Meta (" . ($err ?: (string) ($data['error']['message'] ?? 'no answer')) . ').';

            return $f;
        }

        return self::metaFields($data);
    }

    /** A lead from the Graph API (field_data, campaign_name, ad_name, platform) → lead fields. */
    public static function metaFields(array $data): array
    {
        $f   = ['note' => '', 'campaign' => ''];
        $map   = ['full_name' => 'name', 'name' => 'name', 'phone_number' => 'phone', 'phone' => 'phone', 'email' => 'email', 'city' => 'city', 'state' => 'state',
            'company_name' => 'company_name', 'company' => 'company_name'];
        $first = $last = '';
        foreach ((array) $data['field_data'] as $fd) {
            $k = strtolower((string) ($fd['name'] ?? ''));
            $v = trim(implode(', ', (array) ($fd['values'] ?? [])));
            if ($v === '') {
                continue;
            }
            if ($k === 'first_name') {
                $first = $v;
            } elseif ($k === 'last_name') {
                $last = $v;
            } elseif (isset($map[$k]) && empty($f[$map[$k]])) {
                $f[$map[$k]] = $v;
            } else {
                $f['note'] .= ucfirst(str_replace('_', ' ', $k)) . ': ' . $v . "\n";
            }
        }
        $f['name'] = ($f['name'] ?? '') ?: trim($first . ' ' . $last);
        $f['campaign'] = trim(($data['campaign_name'] ?? '') . (! empty($data['ad_name']) ? ' / ' . $data['ad_name'] : '') . (! empty($data['platform']) ? ' (' . $data['platform'] . ')' : ''));
        $f['note'] = trim($f['note']);
        // when the customer filled the form (a lead fetched later still shows its real date)
        if (! empty($data['created_time']) && ($t = strtotime((string) $data['created_time'])) && $t <= time()) {
            $f['received_at'] = date('Y-m-d H:i:s', $t);
        }

        return $f;
    }

    /** GET/POST on the Graph API with a token; returns the JSON (with 'error' on failure). */
    private static function graphCall(string $method, string $path, array $q): array
    {
        $url = rtrim(self::get('metaGraphUrl', 'https://graph.facebook.com/v27.0'), '/') . '/' . ltrim($path, '/');
        $ch  = curl_init($method === 'GET' ? $url . '?' . http_build_query($q) : $url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8]);
        if ($method !== 'GET') {
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($q)]);
        }
        $body = curl_exec($ch);
        $err  = $body === false ? curl_error($ch) : '';
        curl_close($ch);
        $d = is_string($body) ? json_decode($body, true) : null;

        return is_array($d) ? $d : ['error' => ['message' => $err ?: 'no answer from Meta']];
    }

    /**
     * Fetches the leads of your own Page(s) straight from Meta (all lead forms, last $days days) and adds
     * the ones that are missing, so a lead is never lost when Meta's notification did not arrive.
     * Also re-subscribes the Page to the app (the usual reason notifications stop).
     *
     * @return array{added: int, skipped: int, forms: int, errors: list<string>, pages: list<string>}
     */
    public static function pullMeta(int $days = 30): array
    {
        $out    = ['added' => 0, 'filled' => 0, 'skipped' => 0, 'forms' => 0, 'errors' => [], 'pages' => []];
        $tokens = [];
        if (($t = self::get('metaPageToken')) !== '') {
            $tokens[] = $t;
        }
        foreach (MetaConnect::forCompany(null) as $pg) {
            $tokens[] = MetaConnect::token($pg);
        }
        if (! $tokens) {
            $out['errors'][] = 'No Page access token saved and no Page connected.';

            return $out;
        }
        $since = time() - $days * 86400;
        foreach (array_unique($tokens) as $tok) {
            $me = self::graphCall('GET', 'me', ['fields' => 'id,name', 'access_token' => $tok]);
            if (empty($me['id'])) {
                $out['errors'][] = 'Page token not accepted by Meta: ' . ($me['error']['message'] ?? '?') . ' → make a new long-lived Page access token and save it.';

                continue;
            }
            $out['pages'][] = (string) ($me['name'] ?? $me['id']);
            $sub = self::graphCall('POST', $me['id'] . '/subscribed_apps', ['subscribed_fields' => 'leadgen', 'access_token' => $tok]);
            if (empty($sub['success'])) {
                $out['errors'][] = ($me['name'] ?? $me['id']) . ': could not subscribe the Page to the app (' . ($sub['error']['message'] ?? '?') . ').';
            }
            $forms = self::graphCall('GET', $me['id'] . '/leadgen_forms', ['fields' => 'id,name', 'limit' => 100, 'access_token' => $tok]);
            if (isset($forms['error'])) {
                $out['errors'][] = ($me['name'] ?? $me['id']) . ': lead forms not readable (' . $forms['error']['message'] . ').';

                continue;
            }
            foreach ((array) ($forms['data'] ?? []) as $form) {
                $out['forms']++;
                $q = ['fields' => 'id,created_time,field_data,ad_name,campaign_name,platform', 'limit' => 100, 'access_token' => $tok,
                    'filtering' => json_encode([['field' => 'time_created', 'operator' => 'GREATER_THAN', 'value' => $since]])];
                for ($page = 0, $next = $form['id'] . '/leads'; $next !== null && $page < 20; $page++) {
                    $r = self::graphCall('GET', $next, $q);
                    if (isset($r['error'])) {
                        $out['errors'][] = 'Form "' . ($form['name'] ?? $form['id']) . '": ' . $r['error']['message'];

                        break;
                    }
                    foreach ((array) ($r['data'] ?? []) as $lead) {
                        $f = self::metaFields($lead);
                        if (! empty($form['name'])) {
                            $f['campaign'] = trim(($f['campaign'] ?: '') . ' · form ' . $form['name'], ' ·');
                        }
                        [$how] = self::add('meta', 'meta:' . $lead['id'], $f);
                        $out[$how === 'merged' ? 'skipped' : $how]++;
                    }
                    $after = $r['paging']['cursors']['after'] ?? null;
                    $next  = ! empty($r['paging']['next']) && $after ? $form['id'] . '/leads' : null;
                    $q['after'] = $after;
                }
            }
        }

        return $out;
    }

    /** Counts per stage + follow-ups due (today or earlier) for open leads. */
    public static function counts(): array
    {
        $db  = Saas::db();
        $out = array_fill_keys(array_keys(self::STAGES), 0);
        foreach ($db->table(self::T_LEADS)->select('stage, COUNT(*) n')->groupBy('stage')->get()->getResultArray() as $r) {
            $out[$r['stage']] = (int) $r['n'];
        }
        $out['due'] = $db->table(self::T_LEADS)->whereNotIn('stage', ['won', 'lost'])->where('next_followup <=', date('Y-m-d'))->countAllResults();
        $out['today'] = $db->table(self::T_LEADS)->where('created_at >=', date('Y-m-d 00:00:00'))->countAllResults();

        return $out;
    }

    /** Email to the owner about a new lead (Business details email, else the owner login email). */
    public static function alert(int $id): void
    {
        try {
            $l  = Saas::db()->table(self::T_LEADS)->where('id', $id)->get()->getRowArray();
            $to = OwnerBilling::biz()['bizEmail'] ?: (string) env('saas.ownerEmail', '');
            if (! $l || ! filter_var($to, FILTER_VALIDATE_EMAIL) || self::get('leadAlertEmail', '1') !== '1') {
                return;
            }
            $host = Saas::ownerHosts()[0] ?? '';
            $link = $host !== '' ? 'https://' . $host . '/owner/leads/' . $id : '';
            OwnerBilling::mail($to, 'New lead: ' . $l['name'] . ($l['phone'] ? ' (' . $l['phone'] . ')' : '') . ' – ' . (self::SOURCES[$l['source']] ?? $l['source']),
                "A new lead just came in.\n\nName: {$l['name']}\n" . ($l['company_name'] ? "Company: {$l['company_name']}\n" : '') . ($l['phone'] ? "Phone: {$l['phone']}\n" : '')
                . ($l['email'] ? "Email: {$l['email']}\n" : '') . ($l['city'] ? "City: {$l['city']}\n" : '') . 'Source: ' . (self::SOURCES[$l['source']] ?? $l['source']) . ($l['campaign'] ? ' – ' . $l['campaign'] : '')
                . ($l['notes'] ? "\n\n{$l['notes']}" : '') . ($link ? "\n\nOpen: {$link}" : '') . ($l['phone'] ? "\nWhatsApp: https://wa.me/91{$l['phone']}" : ''));
        } catch (\Throwable $e) {
            log_message('error', 'Lead alert: ' . $e->getMessage());
        }
    }

    private static function s($v, int $max): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : mb_substr($v, 0, $max);
    }
}
