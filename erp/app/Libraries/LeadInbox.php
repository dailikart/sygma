<?php

namespace App\Libraries;

/**
 * One place where leads from outside come in (IndiaMART, Meta Lead Ads, Google Ads):
 *  - never imported twice (external_ref, e.g. "IM-123", "FB-456", "GA-789");
 *  - a repeat enquiry from a phone that already has an open lead becomes a follow-up on that lead;
 *  - otherwise a new lead with today's follow-up date; marketing is notified (once per batch).
 */
class LeadInbox
{
    /** @var array<string, list<string>> source => new lead labels, for one notification per source */
    private static array $batch = [];
    /** Lead added or merged into by the last add() call. */
    public static int $lastId = 0;

    /**
     * @param array{name?:string, phone?:string, email?:string, city?:string, address?:string, company?:string, note?:string, kw?:float, title?:string} $f
     *
     * @return 'added'|'merged'|'skipped'
     */
    public static function add(string $source, string $ref, array $f): string
    {
        $db = db_connect();
        if ($ref === '' || $db->table('leads')->where('external_ref', $ref)->countAllResults()
            || $db->table('lead_followups')->like('note', '[' . $ref . ']')->countAllResults()) {
            return 'skipped';
        }
        $phone   = self::phone((string) ($f['phone'] ?? ''));
        $name    = trim((string) ($f['name'] ?? '')) ?: $source . ' enquiry';
        $company = trim((string) ($f['company'] ?? ''));
        $note    = trim((string) ($f['note'] ?? '')) . ($company !== '' && ! str_contains((string) ($f['note'] ?? ''), $company) ? "\nCompany: " . $company : '');
        $now     = date('Y-m-d H:i:s');

        $existing = $phone !== '' ? $db->table('leads')->where('phone', $phone)->where('deleted_at', null)->whereNotIn('status', ['lost'])->orderBy('id', 'DESC')->get()->getRowArray() : null;
        if ($existing) {
            $db->table('lead_followups')->insert([
                'lead_id' => $existing['id'], 'note' => 'New ' . $source . ' enquiry [' . $ref . "]:\n" . mb_substr(trim($note), 0, 2000),
                'status_after' => $existing['status'], 'next_followup_date' => date('Y-m-d'), 'created_by' => null, 'created_at' => $now,
            ]);
            $db->table('leads')->where('id', $existing['id'])->update(['next_followup_date' => date('Y-m-d'), 'updated_at' => $now]);

            self::$lastId = (int) $existing['id'];

            return 'merged';
        }
        $kw = (float) ($f['kw'] ?? 0);
        if ($kw <= 0 && preg_match('/(\d+(?:\.\d+)?)\s*(?:kw|kilo\s*watt)/i', $note . ' ' . ($f['title'] ?? ''), $m)) {
            $kw = (float) $m[1];
        }
        $db->table('leads')->insert([
            'name' => mb_substr($name, 0, 150), 'phone' => $phone !== '' ? $phone : null,
            'email' => filter_var(trim((string) ($f['email'] ?? '')), FILTER_VALIDATE_EMAIL) ?: null,
            'address' => trim((string) ($f['address'] ?? '')) ?: null, 'city' => trim((string) ($f['city'] ?? '')) ?: null,
            'source' => $source, 'external_ref' => $ref, 'campaign' => mb_substr(trim((string) ($f['campaign'] ?? $f['title'] ?? '')), 0, 190) ?: null, 'customer_type' => customer_type($company !== '' ? 'b2b' : 'b2c'),
            'required_kw' => $kw > 0 && $kw < 10000 ? $kw : 0, 'monthly_bill' => max(0, min(9999999, (float) ($f['monthly_bill'] ?? 0))), 'status' => 'new',
            'next_followup_date' => date('Y-m-d'), 'notes' => mb_substr(trim($note), 0, 2000) ?: null,
            'created_by' => null, 'created_at' => $now, 'updated_at' => $now,
        ]);
        self::$lastId = (int) $db->insertID();
        self::$batch[$source][] = $name . (! empty($f['title']) ? ' – ' . $f['title'] : '');

        return 'added';
    }

    /** One notification per source for the leads added since the last call. */
    public static function notify(): void
    {
        foreach (self::$batch as $source => $names) {
            Notifier::role(['marketing', 'admin', 'superadmin'], count($names) === 1 ? 'New ' . $source . ' lead: ' . $names[0] : count($names) . ' new ' . $source . ' leads',
                implode("\n", array_slice($names, 0, 5)), 'admin/leads?source=' . rawurlencode($source));
        }
        self::$batch = [];
    }

    /** Indian mobile as 10 digits ("+91-98765 43210" → "9876543210"). */
    public static function phone(string $raw): string
    {
        $d = preg_replace('/\D/', '', $raw);
        if (strlen($d) > 10 && str_starts_with($d, '91')) {
            $d = substr($d, -10);
        }
        if (strlen($d) === 11 && $d[0] === '0') {
            $d = substr($d, 1);
        }

        return $d;
    }

    /** "Add to settings" helper: a random secret stored once in the given Solar setting. */
    public static function secret(string $settingKey): string
    {
        $t = (string) setting('Solar.' . $settingKey);
        if ($t === '') {
            $t = bin2hex(random_bytes(16));
            setting('Solar.' . $settingKey, $t);
        }

        return $t;
    }
    private const META_FIELDS = [
        'full_name' => 'name', 'phone_number' => 'phone', 'email' => 'email', 'city' => 'city',
        'street_address' => 'address', 'company_name' => 'company',
    ];

    /**
     * A custom form question that holds the phone, place or EB bill ("Whatsapp number", "Select your location",
     * "Your average eb bill"): fills that lead field when the standard one is empty. Used for new leads and old notes.
     */
    public static function customField(array &$f, string $label, string $val): void
    {
        $l = strtolower($label);
        if (empty($f['phone']) && preg_match('/phone|mobile|whats\s*app|contact|number/', $l) && strlen(self::phone($val)) === 10) {
            $f['phone'] = $val;
        } elseif (empty($f['city']) && preg_match('/location|city|district|town|place|area|village|taluk/', $l)) {
            $f['city'] = mb_substr(ucwords(trim(preg_replace('/[_\s]+/', ' ', $val))), 0, 80);
        } elseif (empty($f['monthly_bill']) && preg_match('/bill/', $l) && preg_match_all('/\d[\d,]*/', $val, $m)) {
            $f['monthly_bill'] = max(array_map(static fn ($n) => (float) str_replace(',', '', $n), $m[0]));
        }
    }

    /** Old leads whose phone, city or bill stayed in the notes ("Whatsapp number: …"): copy them into the fields. */
    public static function fillFromNotes(): int
    {
        $db = db_connect();
        $n  = 0;
        foreach ($db->table('leads')->select('id, phone, city, monthly_bill, notes')->where('notes IS NOT NULL')
            ->groupStart()->where('phone', null)->orWhere('phone', '')->orWhere('city', null)->orWhere('city', '')->orWhere('monthly_bill', 0)->groupEnd()
            ->get()->getResultArray() as $r) {
            $f = ['phone' => (string) $r['phone'], 'city' => (string) $r['city'], 'monthly_bill' => (float) $r['monthly_bill']];
            foreach (preg_split('/\R/', (string) $r['notes']) as $line) {
                if (preg_match('/^([^:]{2,60}):\s*(.+)$/', trim($line), $m)) {
                    self::customField($f, $m[1], trim($m[2]));
                }
            }
            $set = [];
            if ($f['phone'] !== '' && ($r['phone'] ?? '') === '' && ($p = self::phone($f['phone'])) !== '') {
                $set['phone'] = $p;
            }
            if ($f['city'] !== '' && ($r['city'] ?? '') === '') {
                $set['city'] = $f['city'];
            }
            if ($f['monthly_bill'] > 0 && (float) $r['monthly_bill'] == 0) {
                $set['monthly_bill'] = min(9999999, $f['monthly_bill']);
            }
            if ($set) {
                $db->table('leads')->where('id', $r['id'])->update($set);
                $n++;
            }
        }

        return $n;
    }

    /** A Meta lead's answers from the Graph API; if that fails the lead is still saved with the reason. */
    public static function metaLead(string $id, string $token, string $graphUrl): array
    {
        $error = 'no Page access token in Settings';
        if ($token !== '') {
            $url = rtrim($graphUrl, '/') . '/' . rawurlencode($id) . '?' . http_build_query([
                'fields' => 'field_data,created_time,ad_name,campaign_name,form_id,platform', 'access_token' => $token,
            ]);
            $ch = curl_init($url);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 8]);
            $body = curl_exec($ch);
            $error = $body === false ? curl_error($ch) : '';
            curl_close($ch);
            $data = is_string($body) ? json_decode($body, true) : null;
            if (is_array($data) && isset($data['field_data'])) {
                $f = ['note' => ''];
                $first = $last = '';
                foreach ((array) $data['field_data'] as $fd) {
                    $name = strtolower((string) ($fd['name'] ?? ''));
                    $val  = trim(implode(', ', (array) ($fd['values'] ?? [])));
                    if ($val === '') {
                        continue;
                    }
                    if ($name === 'first_name') {
                        $first = $val;
                    } elseif ($name === 'last_name') {
                        $last = $val;
                    } elseif (isset(self::META_FIELDS[$name]) && empty($f[self::META_FIELDS[$name]])) {
                        $f[self::META_FIELDS[$name]] = $val;
                    } else {
                        $label = ucfirst(str_replace('_', ' ', $name));
                        $f['note'] .= $label . ': ' . $val . "\n";
                        self::customField($f, $label, $val);
                    }
                }
                $f['name']  = ($f['name'] ?? '') ?: trim($first . ' ' . $last);
                $f['title'] = (string) ($data['ad_name'] ?? '');
                $f['campaign'] = trim((string) ($data['campaign_name'] ?? '') . (! empty($data['ad_name']) ? ' / ' . $data['ad_name'] : ''));
                $f['note']  = trim($f['note'] . (! empty($data['campaign_name']) ? 'Campaign: ' . $data['campaign_name'] . "\n" : '')
                    . (! empty($data['ad_name']) ? 'Ad: ' . $data['ad_name'] . "\n" : '') . (($data['platform'] ?? '') === 'ig' ? 'Platform: Instagram' : 'Platform: Facebook'));

                return $f;
            }
            if (is_array($data) && isset($data['error']['message'])) {
                $error = 'Meta: ' . $data['error']['message'];
            } elseif ($error === '') {
                $error = 'unexpected reply from Meta';
            }
        }
        log_message('error', 'Meta lead ' . $id . ' details not read: ' . $error);

        return ['name' => 'Facebook lead ' . $id, 'note' => 'Details could not be read automatically (' . $error . '). Open Meta Business Suite → Leads Center to see this lead, then fix the token in Settings.'];
    }
}
