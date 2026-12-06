<?php

namespace App\Controllers;

use App\Libraries\LeadInbox;

/**
 * Meta (Facebook / Instagram) Lead Ads and Google Ads lead forms → Leads.
 *
 * Meta:   GET  webhooks/meta  – subscription check (hub.verify_token must match).
 *         POST webhooks/meta  – "leadgen" events; each lead's answers are then read from the
 *                                Graph API with the Page access token. Signed with the app secret.
 * Google: POST webhooks/google – the lead's answers in the body; "google_key" must match.
 * Website: POST webhooks/website – the company's own website form (JSON or form fields),
 *          header X-Api-Key (or Authorization: Bearer) must match. Every field is free text.
 */
class LeadWebhooks extends BaseController
{
    private const GOOGLE_FIELDS = [
        'FULL_NAME' => 'name', 'PHONE_NUMBER' => 'phone', 'WORK_PHONE' => 'phone', 'EMAIL' => 'email', 'WORK_EMAIL' => 'email',
        'CITY' => 'city', 'STREET_ADDRESS' => 'address', 'COMPANY_NAME' => 'company',
    ];

    public function metaVerify()
    {
        helper('app');
        $q = $this->request->getGet();
        if (($q['hub_mode'] ?? $q['hub.mode'] ?? '') === 'subscribe' && setting('Solar.metaEnabled')
            && hash_equals(LeadInbox::secret('metaVerifyToken'), (string) ($q['hub_verify_token'] ?? $q['hub.verify_token'] ?? ''))) {
            return $this->response->setContentType('text/plain')->setBody((string) ($q['hub_challenge'] ?? $q['hub.challenge'] ?? ''));
        }

        return $this->response->setStatusCode(403)->setBody('Forbidden');
    }

    public function meta()
    {
        helper('app');
        if (! setting('Solar.metaEnabled')) {
            return $this->response->setStatusCode(404);
        }
        $raw    = (string) $this->request->getBody();
        $secret = (string) setting('Solar.metaAppSecret');
        if ($secret !== '') {
            $sig = (string) $this->request->getHeaderLine('X-Hub-Signature-256');
            if (! hash_equals('sha256=' . hash_hmac('sha256', $raw, $secret), $sig)) {
                return $this->response->setStatusCode(403)->setBody('Bad signature');
            }
        }
        $json  = json_decode($raw, true) ?: [];
        $stats = ['added' => 0, 'merged' => 0, 'skipped' => 0];
        foreach ((array) ($json['entry'] ?? []) as $entry) {
            // Messenger / Instagram direct messages → Inbox
            $tok = (string) setting('Solar.metaPageToken');
            foreach ((array) ($entry['messaging'] ?? []) as $ev) {
                if ($tok !== '') {
                    try {
                        \App\Libraries\DmInbox::handle((array) $ev, ($json['object'] ?? '') === 'instagram' ? 'instagram' : 'messenger', (string) (setting('Solar.metaPageId') ?: $entry['id'] ?? ''), $tok);
                    } catch (\Throwable $e) {
                        log_message('error', 'Meta message: ' . $e->getMessage());
                    }
                }
            }
            foreach ((array) ($entry['changes'] ?? []) as $ch) {
                if (($ch['field'] ?? '') !== 'leadgen' || empty($ch['value']['leadgen_id'])) {
                    continue;
                }
                $id   = (string) $ch['value']['leadgen_id'];
                $lead = $this->metaLead($id);
                $stats[LeadInbox::add('Facebook / Instagram', 'FB-' . $id, $lead)]++;
            }
        }
        LeadInbox::notify();
        setting('Solar.metaLastResult', date('d-m-Y h:i A') . sprintf(' – %d new, %d added to existing, %d already imported.', $stats['added'], $stats['merged'], $stats['skipped']));

        return $this->response->setJSON(['ok' => true]);
    }

    public function google()
    {
        helper('app');
        $json = json_decode((string) $this->request->getBody(), true) ?: [];
        if (! setting('Solar.googleEnabled') || ! hash_equals(LeadInbox::secret('googleKey'), (string) ($json['google_key'] ?? ''))) {
            return $this->response->setStatusCode(403)->setJSON(['error' => 'Invalid key']);
        }
        $f = ['note' => ''];
        $first = $last = '';
        foreach ((array) ($json['user_column_data'] ?? []) as $col) {
            $id  = strtoupper((string) ($col['column_id'] ?? ''));
            $val = trim((string) ($col['string_value'] ?? ''));
            if ($val === '') {
                continue;
            }
            if ($id === 'FIRST_NAME') {
                $first = $val;
            } elseif ($id === 'LAST_NAME') {
                $last = $val;
            } elseif (isset(self::GOOGLE_FIELDS[$id]) && empty($f[self::GOOGLE_FIELDS[$id]])) {
                $f[self::GOOGLE_FIELDS[$id]] = $val;
            } else {
                $f['note'] .= ($col['column_name'] ?? $id) . ': ' . $val . "\n";
            }
        }
        $f['name'] = ($f['name'] ?? '') ?: trim($first . ' ' . $last);
        if (! empty($json['is_test'])) {
            $f['name'] = ($f['name'] ?: 'Google') . ' (Google test lead)';
        }
        $f['note'] = trim($f['note'] . (! empty($json['campaign_id']) ? 'Google Ads campaign ' . $json['campaign_id'] : ''));
        $f['campaign'] = ! empty($json['campaign_id']) ? 'Google Ads campaign ' . $json['campaign_id'] : '';
        $ref       = 'GA-' . (string) ($json['lead_id'] ?? '');
        $result    = LeadInbox::add('Google Ads', $ref === 'GA-' ? '' : $ref, $f);
        LeadInbox::notify();
        setting('Solar.googleLastResult', date('d-m-Y h:i A') . ' – ' . ['added' => 'new lead added', 'merged' => 'added to an existing lead', 'skipped' => 'already imported'][$result] . (! empty($json['is_test']) ? ' (test)' : '') . '.');

        return $this->response->setJSON(new \stdClass());
    }

    /** Labels for the website fields that go into the lead's notes. */
    private const WEBSITE_NOTES = [
        'eb_bill' => 'Monthly EB bill', 'install_timeline' => 'Planned install timeline', 'required_kw' => 'Required kW',
        'message' => 'Message', 'address' => 'Address', 'otp_verified' => 'OTP verified', 'page_url' => 'Page',
        'utm_source' => 'UTM source', 'utm_medium' => 'UTM medium', 'utm_campaign' => 'UTM campaign', 'utm_content' => 'UTM content', 'utm_term' => 'UTM term',
    ];

    /**
     * The company's website form. Accepts JSON or form-encoded fields; nothing is
     * restricted to fixed choices: unknown answers and new fields are kept in the notes.
     */
    public function website()
    {
        helper('app');
        if (! setting('Solar.websiteEnabled')) {
            return $this->response->setStatusCode(403)->setJSON(['ok' => false, 'error' => 'Website form import is switched off in Settings → Lead integrations']);
        }
        $key = trim((string) $this->request->getHeaderLine('X-Api-Key'));
        if ($key === '' && preg_match('/^Bearer\s+(\S+)/i', (string) $this->request->getHeaderLine('Authorization'), $m)) {
            $key = $m[1];
        }
        if ($key === '' || ! hash_equals(LeadInbox::secret('websiteKey'), $key)) {
            return $this->response->setStatusCode(401)->setJSON(['ok' => false, 'error' => 'Invalid API key']);
        }
        $raw = (string) $this->request->getBody();
        $in  = json_decode($raw, true);
        if (! is_array($in)) {
            $in = (array) $this->request->getPost();
        }
        $in = isset($in['data']) && is_array($in['data']) && ! isset($in['name']) && ! isset($in['phone']) ? $in['data'] : $in; // {"data": {...}} wrappers
        $txt = static function ($v): string {
            if (is_bool($v)) {
                return $v ? 'Yes' : 'No';
            }
            if (is_array($v)) {
                return implode(', ', array_map(static fn ($x) => is_scalar($x) ? (string) $x : json_encode($x), $v));
            }

            return trim((string) $v);
        };
        $low = [];
        foreach ($in as $k => $v) {
            $low[strtolower(trim((string) $k))] = $v;
        }
        $get = static function (string ...$keys) use ($low, $txt): string {
            foreach ($keys as $k) {
                if (isset($low[$k]) && $txt($low[$k]) !== '') {
                    return $txt($low[$k]);
                }
            }

            return '';
        };
        $f = [
            'name'  => $get('name', 'full_name', 'fullname'),
            'phone' => $get('phone', 'mobile', 'whatsapp', 'phone_number'),
            'email' => $get('email'),
            'city'  => $get('city', 'location'),
            'address' => $get('address'),
            'campaign' => $get('utm_campaign'),
        ];
        if ($f['name'] === '' && $f['phone'] === '' && $f['email'] === '') {
            return $this->response->setStatusCode(422)->setJSON(['ok' => false, 'error' => 'Send at least a name, phone or email']);
        }
        $lines = [];
        foreach (self::WEBSITE_NOTES as $k => $label) {
            if (array_key_exists($k, $low)) {
                $v = $k === 'otp_verified' ? (filter_var($low[$k], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === null ? $txt($low[$k]) : (filter_var($low[$k], FILTER_VALIDATE_BOOLEAN) ? 'Yes' : 'No')) : $txt($low[$k]);
                if ($v !== '') {
                    $lines[] = $label . ': ' . $v;
                }
            }
        }
        if ($f['email'] !== '' && ! filter_var($f['email'], FILTER_VALIDATE_EMAIL)) {
            $lines[] = 'Email (as typed): ' . $f['email'];
        }
        $known = array_merge(array_keys(self::WEBSITE_NOTES), ['name', 'full_name', 'fullname', 'phone', 'mobile', 'whatsapp', 'phone_number', 'email', 'city', 'location', 'lead_id', 'id', 'submission_id', 'api_key', 'key']);
        foreach ($low as $k => $v) { // future fields: kept, never refused
            if (! in_array($k, $known, true) && $txt($v) !== '') {
                $lines[] = ucfirst(str_replace('_', ' ', $k)) . ': ' . mb_substr($txt($v), 0, 300);
            }
        }
        $f['note'] = 'Website form' . "\n" . implode("\n", $lines);
        // EB bill "3000", "₹3,000 - 5,000", "Above 5000": the first amount (or the middle of a range) as the monthly bill
        $bill = str_replace(',', '', $get('eb_bill', 'monthly_bill'));
        if (preg_match_all('/(\d+(?:\.\d+)?)\s*(k\b)?/i', $bill, $nums) && $nums[0]) { // "10k" = 10000
            $n = [];
            foreach (array_slice(array_keys($nums[1]), 0, 2) as $i) {
                $n[] = (float) $nums[1][$i] * ($nums[2][$i] !== '' ? 1000 : 1);
            }
            $f['monthly_bill'] = count($n) === 2 && $n[1] > $n[0] ? ($n[0] + $n[1]) / 2 : $n[0];
        }
        if (is_numeric(str_replace(',', '', $get('required_kw')))) {
            $f['kw'] = (float) str_replace(',', '', $get('required_kw'));
        }
        $id  = $get('lead_id', 'submission_id', 'id');
        $ref = 'WEB-' . ($id !== '' ? mb_substr(preg_replace('/\s+/', '', $id), 0, 60) : substr(sha1($raw !== '' ? $raw : json_encode($in)), 0, 20));
        $result = LeadInbox::add('Website', $ref, $f);
        LeadInbox::notify();
        setting('Solar.websiteLastResult', date('d-m-Y h:i A') . ' – ' . ['added' => 'new lead added', 'merged' => 'added to an existing lead (same phone)', 'skipped' => 'same form already received'][$result] . ': ' . ($f['name'] ?: $f['phone']) . '.');

        return $this->response->setJSON(['ok' => true, 'result' => $result, 'lead_id' => $result === 'skipped' ? null : LeadInbox::$lastId]);
    }

    /** A Meta lead's answers from the Graph API; if that fails the lead is still saved with the reason. */
    private function metaLead(string $id): array
    {
        return LeadInbox::metaLead($id, (string) setting('Solar.metaPageToken'), (string) setting('Solar.metaGraphUrl'));
    }
}
