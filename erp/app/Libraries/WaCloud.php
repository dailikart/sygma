<?php

namespace App\Libraries;

use RuntimeException;

/**
 * WhatsApp Business Platform (Meta Cloud API), one Meta app (the owner's) for every company.
 * Each company connects ITS OWN number (its own WhatsApp Business Account, billed to the company by Meta).
 * Meta sends messages and delivery statuses to /owner/webhooks/meta; they are filed in the company whose
 * number they were sent to (by phone_number_id).
 */
class WaCloud
{
    public const T_NUMBERS = 'saas_wa_numbers';

    private static array $cache = [];

    public static function install($db, $forge): void
    {
        if (! $db->tableExists(self::T_NUMBERS, false)) {
            $forge->addField([
                'id'              => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
                'phone_number_id' => ['type' => 'VARCHAR', 'constraint' => 40],
                'waba_id'         => ['type' => 'VARCHAR', 'constraint' => 40],
                'display_phone'   => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
                'verified_name'   => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
                'company_id'      => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'token'           => ['type' => 'TEXT', 'null' => true],
                'connected_by'    => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
                'connected_at'    => ['type' => 'DATETIME', 'null' => true],
                'last_in_at'      => ['type' => 'DATETIME', 'null' => true],
                'last_error'      => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            ]);
            $forge->addPrimaryKey('id');
            $forge->addUniqueKey('phone_number_id');
            $forge->addKey('company_id');
            $forge->createTable(self::T_NUMBERS, true);
        }
    }

    /** The current company's connected number (null: not connected / single-company install). */
    public static function current(): ?array
    {
        $c = Saas::current();
        if (! $c) {
            return null;
        }

        return self::$cache[$c['id']] ??= (Saas::db()->table(self::T_NUMBERS)->where('company_id', $c['id'])->get()->getRowArray() ?: null);
    }

    public static function byPhoneId(string $id): ?array
    {
        return $id === '' ? null : (Saas::db()->table(self::T_NUMBERS)->where('phone_number_id', $id)->get()->getRowArray() ?: null);
    }

    /** Checks the number with Meta, subscribes the WhatsApp account to the app and stores it for the company. */
    public static function connect(int $companyId, string $phoneId, string $wabaId, string $token, string $who): array
    {
        $phoneId = preg_replace('/\D/', '', $phoneId);
        $wabaId  = preg_replace('/\D/', '', $wabaId);
        $token   = trim($token) ?: OwnerLeads::get('metaSystemToken'); // WhatsApp account shared with the owner's business as partner
        if ($phoneId === '' || $wabaId === '' || $token === '') {
            throw new RuntimeException('Enter the Phone number ID and the WhatsApp Business Account ID (and an access token, unless the account is shared with Sygma as partner).');
        }
        $have = self::byPhoneId($phoneId);
        if ($have && (int) $have['company_id'] !== $companyId) {
            throw new RuntimeException('This WhatsApp number is already connected to another Sygma account.');
        }
        $info = self::call('GET', $phoneId, ['fields' => 'display_phone_number,verified_name,quality_rating'], $token);
        if (empty($info['display_phone_number'])) {
            throw new RuntimeException('Meta did not accept the number or token: ' . ($info['error']['message'] ?? 'no answer') . '.');
        }
        $sub = self::call('POST', $wabaId . '/subscribed_apps', [], $token);
        if (empty($sub['success'])) {
            throw new RuntimeException('Could not subscribe the WhatsApp account to the app: ' . ($sub['error']['message'] ?? 'no answer') . '.');
        }
        $token = $token === OwnerLeads::get('metaSystemToken') ? '' : $token; // keep using the owner's token (renewed in one place)
        $row = ['waba_id' => $wabaId, 'display_phone' => (string) $info['display_phone_number'], 'verified_name' => (string) ($info['verified_name'] ?? ''),
            'company_id' => $companyId, 'token' => $token === '' ? null : self::enc($token), 'connected_by' => mb_substr($who, 0, 150), 'connected_at' => date('Y-m-d H:i:s'), 'last_error' => null];
        $db = Saas::db();
        $have ? $db->table(self::T_NUMBERS)->where('id', $have['id'])->update($row) : $db->table(self::T_NUMBERS)->insert($row + ['phone_number_id' => $phoneId]);
        self::$cache = [];
        Saas::log('whatsapp_connected', $companyId, $row['display_phone'] . ' (' . $row['verified_name'] . ') by ' . $who, 0);

        return self::byPhoneId($phoneId);
    }

    public static function disconnect(array $row): void
    {
        self::call('DELETE', $row['waba_id'] . '/subscribed_apps', [], self::token($row)); // best effort
        Saas::db()->table(self::T_NUMBERS)->where('id', $row['id'])->delete();
        self::$cache = [];
        Saas::log('whatsapp_disconnected', $row['company_id'] ? (int) $row['company_id'] : null, (string) $row['display_phone'], 0);
    }

    // ---- sending ---------------------------------------------------------------

    public static function sendText(array $row, string $to, string $text): array
    {
        return self::send($row, ['to' => WhatsApp::normalizePhone($to), 'type' => 'text', 'text' => ['body' => mb_substr($text, 0, 4096), 'preview_url' => true]]);
    }

    /** @param list<string> $params body {{1}}, {{2}}, … */
    public static function sendTemplate(array $row, string $to, string $name, string $lang, array $params): array
    {
        $tpl = ['name' => $name, 'language' => ['code' => $lang ?: 'en']];
        if ($params) {
            $tpl['components'] = [['type' => 'body', 'parameters' => array_map(static fn ($p) => ['type' => 'text', 'text' => trim((string) $p) === '' ? '-' : (string) $p], array_values($params))]];
        }

        return self::send($row, ['to' => WhatsApp::normalizePhone($to), 'type' => 'template', 'template' => $tpl]);
    }

    private static function send(array $row, array $msg): array
    {
        $r = self::call('POST', $row['phone_number_id'] . '/messages', ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual'] + $msg, self::token($row), true);
        $id = (string) ($r['messages'][0]['id'] ?? '');

        return $id !== '' ? ['ok' => true, 'id' => $id, 'response' => $r] : ['ok' => false, 'error' => (string) ($r['error']['message'] ?? 'no answer from Meta'), 'response' => $r];
    }

    /** Downloads a received photo / document. @return array{0:string,1:string} [bytes, mime type] */
    public static function media(array $row, string $mediaId): array
    {
        $meta = self::call('GET', $mediaId, [], self::token($row));
        if (empty($meta['url'])) {
            return ['', ''];
        }
        $ch = curl_init((string) $meta['url']);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . self::token($row)]]);
        $bytes = curl_exec($ch);
        curl_close($ch);

        return [is_string($bytes) ? $bytes : '', (string) ($meta['mime_type'] ?? '')];
    }

    public static function token(array $row): string
    {
        $t = (string) $row['token'];
        if ($t === '') {
            return OwnerLeads::get('metaSystemToken');
        }
        if (str_starts_with($t, 'enc:')) {
            try {
                return (string) service('encrypter')->decrypt(base64_decode(substr($t, 4)));
            } catch (\Throwable) {
                return '';
            }
        }

        return $t;
    }

    public static function call(string $method, string $path, array $params, string $token, bool $json = false): array
    {
        $url = MetaConnect::graph() . '/' . ltrim($path, '/');
        $ch  = curl_init($method === 'GET' ? $url . '?' . http_build_query($params) : $url);
        $hdr = ['Authorization: Bearer ' . $token];
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_CUSTOMREQUEST => $method]);
        if ($method !== 'GET') {
            if ($json) {
                $hdr[] = 'Content-Type: application/json';
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($params));
            } else {
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
            }
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $hdr);
        $body = curl_exec($ch);
        $err  = $body === false ? curl_error($ch) : '';
        curl_close($ch);
        $data = is_string($body) ? json_decode($body, true) : null;

        return is_array($data) ? $data : ['error' => ['message' => $err ?: 'no answer from Meta']];
    }

    private static function enc(string $t): string
    {
        try {
            return 'enc:' . base64_encode(service('encrypter')->encrypt($t));
        } catch (\Throwable) {
            return $t;
        }
    }
}
