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

    /** A Meta lead's answers from the Graph API; if that fails the lead is still saved with the reason. */
    private function metaLead(string $id): array
    {
        return LeadInbox::metaLead($id, (string) setting('Solar.metaPageToken'), (string) setting('Solar.metaGraphUrl'));
    }
}
