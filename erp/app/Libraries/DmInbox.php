<?php

namespace App\Libraries;

/**
 * Facebook Messenger and Instagram direct messages in the same inbox as WhatsApp (Marketing → Inbox).
 * Meta sends them to the webhook as entry[].messaging[]; each new chat becomes a lead and gets the
 * company's auto-replies. Runs inside the company (Saas::within) or in single-company mode.
 */
class DmInbox
{
    /**
     * @param array  $event   one entry.messaging[] item
     * @param string $channel messenger | instagram
     * @param string $pageId  the company's Facebook Page (replies go out through it)
     */
    public static function handle(array $event, string $channel, string $pageId, string $token): void
    {
        $msg = (array) ($event['message'] ?? []);
        $mid = (string) ($msg['mid'] ?? '');
        $own = $channel === 'instagram' ? '' : $pageId;
        $from = (string) ($event['sender']['id'] ?? '');
        if ($mid === '' || $from === '' || ! empty($msg['is_echo']) || $from === $own || ! empty($msg['is_deleted'])) {
            return; // our own replies come back as "echo"; reactions, reads etc. have no message
        }
        $db = db_connect();
        if ($db->table('wa_messages')->where('wa_message_id', WaInbox::msgKey($mid))->countAllResults()) {
            return;
        }
        $now  = date('Y-m-d H:i:s');
        $text = trim((string) ($msg['text'] ?? ''));
        $type = 'text';
        $link = '';
        foreach ((array) ($msg['attachments'] ?? []) as $a) {
            $type = in_array($a['type'] ?? '', ['image', 'video', 'audio', 'file'], true) ? ($a['type'] === 'file' ? 'document' : $a['type']) : 'text';
            $link = (string) ($a['payload']['url'] ?? '');
            break;
        }
        $ref = (array) ($msg['referral'] ?? $event['referral'] ?? []);
        $ad  = ($ref['source'] ?? '') === 'ADS' || ! empty($ref['ad_id']) ? trim((string) ($ref['ads_context_data']['ad_title'] ?? $ref['ad_id'] ?? 'Ad')) : '';

        $contact = $db->table('wa_contacts')->where(['channel' => $channel, 'wa_id' => $from])->get()->getRowArray();
        $newChat = ! $contact || ! $contact['last_in_at'] || strtotime($contact['last_in_at']) < time() - 86400;
        if (! $contact) {
            $name = MetaConnect::dmName($channel, $from, $token);
            $db->table('wa_contacts')->insert(['channel' => $channel, 'wa_id' => $from, 'page_id' => $pageId, 'name' => $name !== '' ? mb_substr($name, 0, 150) : null, 'created_at' => $now]);
            $contact = $db->table('wa_contacts')->where('id', $db->insertID())->get()->getRowArray();
        }
        $label = $channel === 'instagram' ? 'Instagram' : 'Messenger';

        // a photo is kept (EB bill); Meta's attachment links expire
        $path = $mime = null;
        if ($link !== '' && in_array($type, ['image', 'document'], true)) {
            $ch = curl_init($link);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 25, CURLOPT_MAXFILESIZE => 16 * 1024 * 1024]);
            $bytes = curl_exec($ch);
            $mime  = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            curl_close($ch);
            if (is_string($bytes) && $bytes !== '') {
                $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif', 'application/pdf' => 'pdf'][strtok($mime, ';')] ?? 'bin';
                $rel = 'whatsapp/' . date('Y/m') . '/' . substr(sha1($mid), 0, 16) . '.' . $ext;
                @mkdir(dirname(upload_path($rel)), 0775, true);
                file_put_contents(upload_path($rel), $bytes);
                $path = $rel;
            }
        }
        $db->table('wa_messages')->insert(['contact_id' => $contact['id'], 'direction' => 'in', 'type' => $type, 'body' => $text, 'media_path' => $path,
            'media_mime' => $path ? $mime : null, 'wa_message_id' => WaInbox::msgKey($mid), 'status' => 'received', 'created_at' => $now]);
        $db->table('wa_contacts')->where('id', $contact['id'])->set('unread', 'unread + 1', false)->set([
            'last_in_at' => $now, 'last_message_at' => $now, 'last_text' => mb_substr($text !== '' ? $text : '[' . $type . ']', 0, 255),
            'ad_headline' => $ad !== '' ? mb_substr($ad, 0, 255) : $contact['ad_headline'],
        ])->update();

        // lead: one per chat; a mobile number typed in the chat is added to it
        $phone  = preg_match('/(?:\+?91[\s-]?)?([6-9]\d{4}[\s-]?\d{5})\b/', $text, $pm) ? LeadInbox::phone($pm[1]) : '';
        $leadId = (int) $contact['lead_id'];
        if (! $leadId) {
            $ref = 'DM-' . $channel . '-' . $from;
            LeadInbox::add($ad !== '' ? $label . ' ad' : $label, $ref, ['name' => $contact['name'] ?: $label . ' chat', 'phone' => $phone, 'campaign' => $ad,
                'note' => trim('First ' . $label . ' message: ' . ($text !== '' ? $text : '[' . $type . ']') . ($ad !== '' ? "\nAd: " . $ad : ''))]);
            LeadInbox::notify();
            $lead   = $db->table('leads')->select('id')->where('external_ref', $ref)->get()->getRowArray()
                ?: ($phone !== '' ? $db->table('leads')->select('id')->where('phone', $phone)->where('deleted_at', null)->orderBy('id', 'DESC')->get()->getRowArray() : null);
            $leadId = (int) ($lead['id'] ?? 0);
            if ($leadId) {
                $db->table('wa_contacts')->where('id', $contact['id'])->update(['lead_id' => $leadId]);
            }
        } elseif ($phone !== '') {
            $db->table('leads')->where('id', $leadId)->where('phone', null)->update(['phone' => $phone]);
        }
        if ($newChat) {
            $to    = $leadId ? (int) ($db->table('leads')->select('assigned_to')->where('id', $leadId)->get()->getRow()->assigned_to ?? 0) : 0;
            $title = $label . ': ' . ($contact['name'] ?: 'new chat') . ($ad !== '' ? ' (from ad)' : '');
            $to ? Notifier::users([$to], $title, mb_substr($text, 0, 150), 'admin/whatsapp?c=' . $contact['id'])
                : Notifier::role('marketing', $title, mb_substr($text, 0, 150), 'admin/whatsapp?c=' . $contact['id']);
        }

        WaInbox::autoReply($contact, $newChat, $type, $text, $leadId, static function (string $reply) use ($pageId, $token, $from, $contact): void {
            $r = MetaConnect::sendDm($pageId, $token, $from, $reply);
            WaInbox::recordOutTo((int) $contact['id'], 'text', $reply, $r['id'] ?? null, null, $r['ok'] ? 'sent' : 'failed', $r['ok'] ? null : ($r['error'] ?? ''));
        });
    }

    /** Page id + token to reply to a Messenger / Instagram contact in the current company. */
    public static function route(array $contact): ?array
    {
        if (Saas::enabled() && ($c = Saas::current())) {
            $row = $contact['page_id'] ? MetaConnect::byPage((string) $contact['page_id']) : null;
            $row = $row && (int) $row['company_id'] === (int) $c['id'] ? $row : (MetaConnect::forCompany((int) $c['id'])[0] ?? null);

            return $row ? [(string) $row['page_id'], MetaConnect::token($row)] : null;
        }
        $tok = (string) setting('Solar.metaPageToken');
        $pid = (string) ($contact['page_id'] ?: setting('Solar.metaPageId'));

        return $tok !== '' && $pid !== '' ? [$pid, $tok] : null;
    }
}
