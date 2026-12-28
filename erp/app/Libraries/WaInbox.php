<?php

namespace App\Libraries;

/**
 * WhatsApp inbox of the current company: incoming messages (from the Meta webhook) become leads,
 * get the company's auto-replies (welcome menu, option answers, bill-photo thanks, away message),
 * and staff reply from Sygma. Runs inside the company (Saas::within).
 */
class WaInbox
{
    /** One webhook "messages" change for this company's number. */
    public static function handle(array $value, array $number): void
    {
        $names = [];
        foreach ((array) ($value['contacts'] ?? []) as $c) {
            $names[(string) ($c['wa_id'] ?? '')] = (string) ($c['profile']['name'] ?? '');
        }
        foreach ((array) ($value['messages'] ?? []) as $m) {
            try {
                self::inbound($m, $names[(string) ($m['from'] ?? '')] ?? '', $number);
            } catch (\Throwable $e) {
                log_message('error', 'WhatsApp inbound: ' . $e->getMessage());
            }
        }
        foreach ((array) ($value['statuses'] ?? []) as $s) {
            $up = ['status' => mb_substr((string) ($s['status'] ?? ''), 0, 12)];
            if (! empty($s['errors'][0])) {
                $up['error'] = mb_substr((string) ($s['errors'][0]['title'] ?? $s['errors'][0]['message'] ?? 'failed'), 0, 255);
            }
            db_connect()->table('wa_messages')->where('wa_message_id', self::msgKey((string) ($s['id'] ?? '')))->update($up);
        }
        Saas::db()->table(WaCloud::T_NUMBERS)->where('id', $number['id'])->update(['last_in_at' => date('Y-m-d H:i:s')]);
    }

    private static function inbound(array $m, string $name, array $number): void
    {
        $db   = db_connect();
        $wamid = (string) ($m['id'] ?? '');
        if ($wamid === '' || $db->table('wa_messages')->where('wa_message_id', self::msgKey($wamid))->countAllResults()) {
            return; // Meta may send the same message twice
        }
        $waId = preg_replace('/\D/', '', (string) ($m['from'] ?? ''));
        $type = (string) ($m['type'] ?? 'text');
        $text = match ($type) {
            'text'        => (string) ($m['text']['body'] ?? ''),
            'button'      => (string) ($m['button']['text'] ?? ''),
            'interactive' => (string) ($m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? ''),
            'image', 'document', 'video', 'audio' => (string) ($m[$type]['caption'] ?? $m[$type]['filename'] ?? ''),
            'location'    => trim(($m['location']['name'] ?? '') . ' ' . ($m['location']['address'] ?? '') . ' (' . ($m['location']['latitude'] ?? '') . ', ' . ($m['location']['longitude'] ?? '') . ')'),
            default       => '[' . $type . ']',
        };
        $ad   = ! empty($m['referral']) ? trim((string) ($m['referral']['headline'] ?? $m['referral']['body'] ?? 'WhatsApp ad')) : '';
        $now  = date('Y-m-d H:i:s');

        $contact = $db->table('wa_contacts')->where('wa_id', $waId)->where('channel', 'whatsapp')->get()->getRowArray();
        $newChat = ! $contact || ! $contact['last_in_at'] || strtotime($contact['last_in_at']) < time() - 86400;
        if (! $contact) {
            $db->table('wa_contacts')->insert(['channel' => 'whatsapp', 'wa_id' => $waId, 'name' => $name ?: null, 'created_at' => $now]);
            $contact = $db->table('wa_contacts')->where('id', $db->insertID())->get()->getRowArray();
        }

        // photo / document → keep a copy (EB bill, site photo)
        $path = $mime = null;
        if (in_array($type, ['image', 'document', 'video', 'audio'], true) && ! empty($m[$type]['id'])) {
            [$bytes, $mime] = WaCloud::media($number, (string) $m[$type]['id']);
            if ($bytes !== '') {
                $ext  = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf', 'video/mp4' => 'mp4', 'audio/ogg' => 'ogg'][strtok((string) $mime, ';')] ?? 'bin';
                $rel  = 'whatsapp/' . date('Y/m') . '/' . substr(sha1($wamid), 0, 16) . '.' . $ext;
                @mkdir(dirname(upload_path($rel)), 0775, true);
                file_put_contents(upload_path($rel), $bytes);
                $path = $rel;
            }
        }
        $db->table('wa_messages')->insert(['contact_id' => $contact['id'], 'direction' => 'in', 'type' => $type, 'body' => $text, 'media_path' => $path,
            'media_mime' => $mime ?: null, 'wa_message_id' => self::msgKey($wamid), 'status' => 'received', 'created_at' => $now]);
        $db->table('wa_contacts')->where('id', $contact['id'])->set('unread', 'unread + 1', false)->set([
            'last_in_at' => $now, 'last_message_at' => $now, 'last_text' => mb_substr($text !== '' ? $text : '[' . $type . ']', 0, 255),
            'name' => $name ?: $contact['name'], 'ad_headline' => $ad ?: $contact['ad_headline'],
        ])->update();

        // lead
        $leadId = (int) $contact['lead_id'];
        $phone  = LeadInbox::phone($waId);
        if (! $leadId) {
            $lead = $phone !== '' ? $db->table('leads')->select('id')->where('phone', $phone)->where('deleted_at', null)->orderBy('id', 'DESC')->get()->getRowArray() : null;
            if (! $lead) {
                LeadInbox::add($ad !== '' ? 'WhatsApp ad' : 'WhatsApp', 'WA-' . $wamid, ['name' => $name ?: 'WhatsApp ' . $phone, 'phone' => $phone, 'campaign' => $ad,
                    'note' => trim('First WhatsApp message: ' . ($text !== '' ? $text : '[' . $type . ']') . ($ad !== '' ? "\nAd: " . $ad : ''))]);
                LeadInbox::notify();
                $lead = $db->table('leads')->select('id')->where('external_ref', 'WA-' . $wamid)->get()->getRowArray();
            }
            $leadId = (int) ($lead['id'] ?? 0);
            if ($leadId) {
                $db->table('wa_contacts')->where('id', $contact['id'])->update(['lead_id' => $leadId]);
            }
        }
        if ($newChat) {
            $to = $leadId ? (int) ($db->table('leads')->select('assigned_to')->where('id', $leadId)->get()->getRow()->assigned_to ?? 0) : 0;
            $title = 'WhatsApp: ' . ($name ?: $phone) . ($ad !== '' ? ' (from ad)' : '');
            $to ? Notifier::users([$to], $title, mb_substr($text, 0, 150), 'admin/whatsapp?c=' . $contact['id'])
                : Notifier::role('marketing', $title, mb_substr($text, 0, 150), 'admin/whatsapp?c=' . $contact['id']);
        }

        // "STOP" → no more lead series messages for this lead
        if ($leadId && $type === 'text' && in_array(strtolower(trim($text, " .!\t\n")), ['stop', 'unsubscribe'], true)) {
            LeadSeries::stop($leadId);
        }

        self::autoReply(array_merge($contact, ['name' => $name ?: $contact['name']]), $newChat, $type, $text, $leadId, static function (string $msg) use ($contact, $number): void {
            $r = WaCloud::sendText($number, $contact['wa_id'], $msg);
            self::recordOut($contact['wa_id'], 'text', $msg, $r['id'] ?? null, null, $r['ok'] ? 'sent' : 'failed', $r['ok'] ? null : ($r['error'] ?? ''));
        });
    }

    /**
     * The company's auto-replies (Settings → WhatsApp auto-replies), also used for Messenger / Instagram chats.
     * Free: always inside the 24-hour window. $send(string $text) delivers and records one message.
     */
    public static function autoReply(array $contact, bool $newChat, string $type, string $text, int $leadId, callable $send): void
    {
        if (! setting('Solar.waAutoReply')) {
            return;
        }
        $db    = db_connect();
        $first = trim(explode(' ', (string) $contact['name'])[0] ?? '');
        $vars  = ['{name}' => $first !== '' ? $first : 'there', '{company}' => (string) setting('Solar.companyName'), '{hours}' => (string) setting('Solar.waHours')];
        $say   = static function (string $msg) use ($send, $vars): void {
            $msg = trim(strtr($msg, $vars));
            if ($msg !== '') {
                $send($msg);
            }
        };
        if (! self::officeOpen()) {
            if ($contact['away_on'] !== date('Y-m-d')) {
                $say((string) setting('Solar.waAwayText'));
                $db->table('wa_contacts')->where('id', $contact['id'])->update(['away_on' => date('Y-m-d')]);
            }

            return;
        }
        $menu = self::menu();
        $key  = strtolower(trim($text));
        $again = (bool) preg_match('/^(hi+|hii+|hello+|helo|hai+|hey+|vanakkam|namaste|menu|main menu|start|0)[\s!.,]*$/u', $key); // greeting or "menu" → the menu again
        if ($newChat || ($type === 'text' && $again)) {
            $say((string) setting('Solar.waWelcome') . ($menu ? "\n\n" . implode("\n", array_map(static fn ($k, $o) => $k . '. ' . $o['title'], array_keys($menu), $menu)) : ''));
            $db->table('wa_contacts')->where('id', $contact['id'])->update(['menu_state' => 'menu']);
        } elseif ($type === 'text' && isset($menu[$key])) {
            $say($menu[$key]['reply']);
            $db->table('wa_contacts')->where('id', $contact['id'])->update(['menu_state' => (string) $key]);
            if ($leadId) {
                $db->table('lead_followups')->insert(['lead_id' => $leadId, 'note' => 'WhatsApp: chose "' . $menu[$key]['title'] . '"', 'status_after' => $db->table('leads')->select('status')->where('id', $leadId)->get()->getRow()->status ?? 'new',
                    'next_followup_date' => date('Y-m-d'), 'created_by' => null, 'created_at' => date('Y-m-d H:i:s')]);
            }
        } elseif (in_array($type, ['image', 'document'], true) && $contact['menu_state'] !== null && $contact['menu_state'] !== 'thanked') {
            $say((string) setting('Solar.waBillThanks'));
            $db->table('wa_contacts')->where('id', $contact['id'])->update(['menu_state' => 'thanked']);
        }
    }

    /** "1 | Get a quote | reply…" lines → [key => [title, reply]] */
    public static function menu(): array
    {
        $out = [];
        foreach (preg_split('/\R/', (string) setting('Solar.waMenu')) as $line) {
            $p = array_map('trim', explode('|', $line, 3));
            if (count($p) === 3 && $p[0] !== '' && $p[1] !== '') {
                $out[strtolower($p[0])] = ['title' => $p[1], 'reply' => $p[2]];
            }
        }

        return $out;
    }

    public static function officeOpen(?int $now = null): bool
    {
        if (! preg_match('/^(\d{1,2}):(\d{2})\s*-\s*(\d{1,2}):(\d{2})$/', trim((string) setting('Solar.waHours')), $m)) {
            return true;
        }
        $now ??= time();
        $min  = (int) date('G', $now) * 60 + (int) date('i', $now);

        return $min >= (int) $m[1] * 60 + (int) $m[2] && $min < (int) $m[3] * 60 + (int) $m[4];
    }

    /** Stores a message we sent (auto-reply, staff reply, template). */
    public static function recordOut(string $to, string $type, string $body, ?string $wamid, ?int $userId, string $status = 'sent', ?string $error = null): void
    {
        $db   = db_connect();
        $waId = WhatsApp::normalizePhone($to);
        if (! $db->tableExists('wa_contacts')) {
            return;
        }
        $c = $db->table('wa_contacts')->where('wa_id', $waId)->where('channel', 'whatsapp')->get()->getRowArray();
        if (! $c) {
            $db->table('wa_contacts')->insert(['channel' => 'whatsapp', 'wa_id' => $waId, 'created_at' => date('Y-m-d H:i:s')]);
            $c = ['id' => $db->insertID()];
        }
        self::recordOutTo((int) $c['id'], $type, $body, $wamid, $userId, $status, $error);
    }

    /** Stores a message we sent to a known contact (any channel). */
    /**
     * Message id as stored (column holds 120 characters). Instagram / Messenger ids can be longer and
     * share a long common start, so a long id is stored as a hash instead of being cut.
     */
    public static function msgKey(string $id): ?string
    {
        return $id === '' ? null : (strlen($id) <= 120 ? $id : 'h:' . sha1($id));
    }

    public static function recordOutTo(int $contactId, string $type, string $body, ?string $msgId, ?int $userId, string $status = 'sent', ?string $error = null): void
    {
        $db = db_connect();
        $db->table('wa_messages')->insert(['contact_id' => $contactId, 'direction' => 'out', 'type' => $type, 'body' => $body, 'wa_message_id' => self::msgKey((string) $msgId),
            'status' => $status, 'error' => $error ? mb_substr($error, 0, 255) : null, 'user_id' => $userId, 'created_at' => date('Y-m-d H:i:s')]);
        $db->table('wa_contacts')->where('id', $contactId)->update(['last_message_at' => date('Y-m-d H:i:s'), 'last_text' => mb_substr('↩ ' . $body, 0, 255)]);
    }
}
