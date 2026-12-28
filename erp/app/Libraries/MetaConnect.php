<?php

namespace App\Libraries;

use RuntimeException;

/**
 * "Connect Facebook" for lead ads: one Meta app (the owner's), many companies.
 *
 * A company's admin clicks Connect Facebook → Facebook login (Sygma Leads app) → back to the owner
 * address (/owner/meta/callback) → picks the Page(s) → Sygma stores a Page token and subscribes the Page
 * to the app. Meta then sends every new lead of that Page to /owner/webhooks/meta, which files it in the
 * company the Page belongs to (company_id NULL = the owner's own Page → owner Leads).
 */
class MetaConnect
{
    public const T_PAGES = 'saas_meta_pages';

    public const SCOPES = 'leads_retrieval,pages_show_list,pages_read_engagement,pages_manage_metadata,pages_manage_ads,business_management,pages_messaging,instagram_basic,instagram_manage_messages';

    public static function install($db, $forge): void
    {
        if (! $db->tableExists(self::T_PAGES, false)) {
            $forge->addField([
                'id'           => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
                'page_id'      => ['type' => 'VARCHAR', 'constraint' => 40],
                'page_name'    => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
                'company_id'   => ['type' => 'INT', 'unsigned' => true, 'null' => true],
                'token'        => ['type' => 'TEXT', 'null' => true],
                'connected_by' => ['type' => 'VARCHAR', 'constraint' => 150, 'null' => true],
                'connected_at' => ['type' => 'DATETIME', 'null' => true],
                'last_lead_at' => ['type' => 'DATETIME', 'null' => true],
                'leads'        => ['type' => 'INT', 'unsigned' => true, 'default' => 0],
                'last_error'   => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            ]);
            $forge->addPrimaryKey('id');
            $forge->addUniqueKey('page_id');
            $forge->addKey('company_id');
            $forge->createTable(self::T_PAGES, true);
        }
        if (! $db->fieldExists('ig_id', self::T_PAGES)) {
            $forge->addColumn(self::T_PAGES, [
                'ig_id'       => ['type' => 'VARCHAR', 'constraint' => 40, 'null' => true],
                'ig_username' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
                'messaging'   => ['type' => 'TINYINT', 'constraint' => 1, 'default' => 0],
            ]);
        }
    }

    /** App ID + secret are set in the owner panel (Leads → Meta ads setup). */
    public static function ready(): bool
    {
        return Saas::enabled() && OwnerLeads::get('metaAppId') !== '' && OwnerLeads::get('metaAppSecret') !== '';
    }

    public static function graph(): string
    {
        return rtrim(OwnerLeads::get('metaGraphUrl', 'https://graph.facebook.com/v27.0'), '/');
    }

    /** The address Meta sends the user back to (must be in the app's Valid OAuth Redirect URIs). */
    public static function callbackUrl(): string
    {
        $req  = service('request');
        $host = Saas::ownerHosts()[0] ?? '';
        $port = method_exists($req, 'getUri') ? $req->getUri()->getPort() : null;
        $base = rtrim((string) parse_url(base_url(), PHP_URL_PATH), '/');
        $sch  = method_exists($req, 'getUri') ? $req->getUri()->getScheme() : 'https';

        return ($sch ?: 'https') . '://' . $host . ($port && ! in_array($port, [80, 443], true) ? ':' . $port : '') . $base . '/owner/meta/callback';
    }

    /** Signed, short-lived state: which company (0 = owner), which user, where to return. */
    public static function state(int $companyId, string $who, string $return): string
    {
        $data = rtrim(strtr(base64_encode(json_encode(['c' => $companyId, 'w' => mb_substr($who, 0, 120), 'r' => $return, 't' => time(), 'n' => bin2hex(random_bytes(6))])), '+/', '-_'), '=');

        return $data . '.' . hash_hmac('sha256', $data, self::key());
    }

    public static function readState(string $state): ?array
    {
        [$data, $sig] = array_pad(explode('.', $state, 2), 2, '');
        if ($data === '' || ! hash_equals(hash_hmac('sha256', $data, self::key()), $sig)) {
            return null;
        }
        $s = json_decode((string) base64_decode(strtr($data, '-_', '+/')), true);

        return is_array($s) && (time() - (int) ($s['t'] ?? 0)) < 1800 ? $s : null;
    }

    public static function loginUrl(string $state): string
    {
        $ver = preg_match('~/(v\d+\.\d+)$~', self::graph(), $m) ? $m[1] : 'v27.0';
        $q   = ['client_id' => OwnerLeads::get('metaAppId'), 'redirect_uri' => self::callbackUrl(), 'state' => $state, 'response_type' => 'code'];
        if (($cfg = OwnerLeads::get('metaConfigId')) !== '') {
            $q['config_id'] = $cfg;           // Facebook Login for Business configuration
        } else {
            $q['scope'] = self::SCOPES;
        }

        return 'https://www.facebook.com/' . $ver . '/dialog/oauth?' . http_build_query($q);
    }

    /** code → long-lived user token → the Pages (with Page tokens that do not expire). */
    public static function pagesFromCode(string $code): array
    {
        $app = ['client_id' => OwnerLeads::get('metaAppId'), 'client_secret' => OwnerLeads::get('metaAppSecret')];
        $r   = self::call('GET', 'oauth/access_token', $app + ['redirect_uri' => self::callbackUrl(), 'code' => $code]);
        $tok = (string) ($r['access_token'] ?? '');
        if ($tok === '') {
            throw new RuntimeException('Facebook did not accept the login (' . self::err($r) . '). Please try again.');
        }
        $r = self::call('GET', 'oauth/access_token', $app + ['grant_type' => 'fb_exchange_token', 'fb_exchange_token' => $tok]);
        $tok = (string) ($r['access_token'] ?? $tok);
        $pages = [];
        foreach ((array) (self::call('GET', 'me/accounts', ['fields' => 'id,name,access_token', 'limit' => 100, 'access_token' => $tok])['data'] ?? []) as $p) {
            $pages[(string) $p['id']] = $p;
        }
        // Pages that belong to a business portfolio only (not listed in me/accounts)
        foreach ((array) (self::call('GET', 'me/businesses', ['fields' => 'id', 'limit' => 50, 'access_token' => $tok])['data'] ?? []) as $b) {
            foreach (['owned_pages', 'client_pages'] as $edge) {
                foreach ((array) (self::call('GET', $b['id'] . '/' . $edge, ['fields' => 'id,name,access_token', 'limit' => 100, 'access_token' => $tok])['data'] ?? []) as $p) {
                    if (! empty($p['access_token'])) {
                        $pages[(string) $p['id']] ??= $p;
                    }
                }
            }
        }

        return array_values(array_filter($pages, static fn ($p) => ! empty($p['id']) && ! empty($p['access_token'])));
    }

    /** Subscribes the Page to the app and files it under the company (null = owner). */
    public static function connect(array $page, ?int $companyId, string $who): void
    {
        $have = self::byPage((string) $page['id']);
        if ($have && (int) $have['company_id'] !== (int) $companyId) {
            throw new RuntimeException('The Page "' . $page['name'] . '" is already connected to another Sygma account. Disconnect it there first.');
        }
        // leads + Messenger / Instagram messages; if the login did not grant messaging, leads only
        $r = self::call('POST', $page['id'] . '/subscribed_apps', ['subscribed_fields' => 'leadgen,messages', 'access_token' => $page['access_token']]);
        $messaging = ! empty($r['success']);
        if (! $messaging) {
            $r = self::call('POST', $page['id'] . '/subscribed_apps', ['subscribed_fields' => 'leadgen', 'access_token' => $page['access_token']]);
        }
        if (empty($r['success'])) {
            throw new RuntimeException('Could not connect "' . $page['name'] . '": ' . self::err($r));
        }
        $ig = self::igOf((string) $page['id'], (string) $page['access_token']);
        $row = ['page_name' => mb_substr((string) $page['name'], 0, 150), 'company_id' => $companyId, 'token' => self::enc((string) $page['access_token']),
            'connected_by' => mb_substr($who, 0, 150), 'connected_at' => date('Y-m-d H:i:s'), 'last_error' => null, 'messaging' => $messaging ? 1 : 0,
            'ig_id' => $ig['id'] ?? null, 'ig_username' => isset($ig['username']) ? mb_substr((string) $ig['username'], 0, 100) : null];
        $db = Saas::db();
        $have ? $db->table(self::T_PAGES)->where('id', $have['id'])->update($row) : $db->table(self::T_PAGES)->insert($row + ['page_id' => (string) $page['id']]);
        Saas::log('meta_connected', $companyId, $page['name'] . ' (' . $page['id'] . ') by ' . $who, 0);
    }

    public static function disconnect(array $row): void
    {
        $tok = self::token($row);
        if ($tok !== '') {
            self::call('DELETE', $row['page_id'] . '/subscribed_apps', ['access_token' => $tok]); // best effort
        }
        Saas::db()->table(self::T_PAGES)->where('id', $row['id'])->delete();
        // Your own Page (owner Page token): keep it subscribed, or your own leads would stop coming.
        if (($own = OwnerLeads::get('metaPageToken')) !== '') {
            $me = self::call('GET', 'me', ['fields' => 'id', 'access_token' => $own]);
            if ((string) ($me['id'] ?? '') === (string) $row['page_id']) {
                self::call('POST', $row['page_id'] . '/subscribed_apps', ['subscribed_fields' => 'leadgen', 'access_token' => $own]);
            }
        }
        Saas::log('meta_disconnected', $row['company_id'] ? (int) $row['company_id'] : null, $row['page_name'] . ' (' . $row['page_id'] . ')', 0);
    }

    public static function byPage(string $pageId): ?array
    {
        return Saas::db()->table(self::T_PAGES)->where('page_id', $pageId)->get()->getRowArray() ?: null;
    }

    public static function forCompany(?int $companyId): array
    {
        $b = Saas::db()->table(self::T_PAGES);
        $companyId ? $b->where('company_id', $companyId) : $b->where('company_id', null);

        return $b->orderBy('id')->get()->getResultArray();
    }

    public static function all(): array
    {
        return Saas::db()->table(self::T_PAGES . ' p')->select('p.*, c.name company, c.is_demo')->join(Saas::T_COMPANIES . ' c', 'c.id = p.company_id', 'left')->orderBy('p.id')->get()->getResultArray();
    }

    public static function token(array $row): string
    {
        $t = (string) $row['token'];
        if (str_starts_with($t, 'enc:')) {
            try {
                return (string) service('encrypter')->decrypt(base64_decode(substr($t, 4)));
            } catch (\Throwable) {
                return '';
            }
        }

        return $t;
    }

    /** The Page whose linked Instagram business account has this id. */
    public static function byIg(string $igId): ?array
    {
        return $igId === '' ? null : (Saas::db()->table(self::T_PAGES)->where('ig_id', $igId)->get()->getRowArray() ?: null);
    }

    /** The Instagram professional account linked to a Page (business link or Page-backed link), or null. */
    public static function igOf(string $pageId, string $token): ?array
    {
        $r = self::call('GET', $pageId, ['fields' => 'instagram_business_account{id,username},connected_instagram_account{id,username}', 'access_token' => $token]);
        $ig = $r['instagram_business_account'] ?? $r['connected_instagram_account'] ?? null;

        return is_array($ig) && ! empty($ig['id']) ? $ig : null;
    }

    /**
     * byIg, and if no Page has that Instagram account yet (it was linked after the Page was connected),
     * asks Meta again for each connected Page and stores the link. At most once per 10 minutes per account.
     */
    public static function byIgOrRefresh(string $igId): ?array
    {
        if ($igId === '' || ($row = self::byIg($igId))) {
            return $row ?? null;
        }
        $miss = 'meta_igmiss_' . preg_replace('/\D/', '', $igId);
        if (cache($miss)) {
            return null;
        }
        $db = Saas::db();
        foreach ($db->table(self::T_PAGES)->get()->getResultArray() as $pg) {
            if (($tok = self::token($pg)) === '' || ! ($ig = self::igOf((string) $pg['page_id'], $tok))) {
                continue;
            }
            if ((string) $ig['id'] !== (string) $pg['ig_id']) {
                $db->table(self::T_PAGES)->where('id', $pg['id'])->update(['ig_id' => (string) $ig['id'], 'ig_username' => isset($ig['username']) ? mb_substr((string) $ig['username'], 0, 100) : null]);
            }
        }
        if ($row = self::byIg($igId)) {
            return $row;
        }
        cache()->save($miss, 1, 600);

        return null;
    }

    /** Reply to a Messenger / Instagram chat (allowed within 24 hours of the customer's last message). */
    public static function sendDm(string $pageId, string $token, string $to, string $text): array
    {
        $r = self::call('POST', $pageId . '/messages', ['recipient' => json_encode(['id' => $to]), 'message' => json_encode(['text' => $text]),
            'messaging_type' => 'RESPONSE', 'access_token' => $token]);

        return ! empty($r['message_id']) ? ['ok' => true, 'id' => (string) $r['message_id']] : ['ok' => false, 'error' => self::err($r)];
    }

    /** Name of the person behind a Messenger PSID / Instagram IGSID ('' if Meta does not tell). */
    public static function dmName(string $channel, string $id, string $token): string
    {
        $r = self::call('GET', $id, ['fields' => $channel === 'instagram' ? 'name,username' : 'first_name,last_name', 'access_token' => $token]);

        return trim((string) ($channel === 'instagram' ? ($r['name'] ?? '') ?: ($r['username'] ?? '') : trim(($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''))));
    }

    public static function noteLead(array $row, ?string $error): void
    {
        Saas::db()->table(self::T_PAGES)->where('id', $row['id'])->set('leads', 'leads + 1', false)
            ->set('last_lead_at', date('Y-m-d H:i:s'))->set('last_error', $error ? mb_substr($error, 0, 255) : null)->update();
    }

    /** Graph API call; returns the decoded answer (or ['error' => …]). */
    public static function call(string $method, string $path, array $params): array
    {
        $url = self::graph() . '/' . ltrim($path, '/');
        $ch  = curl_init($method === 'GET' ? $url . '?' . http_build_query($params) : $url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_CUSTOMREQUEST => $method]);
        if ($method !== 'GET') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
        }
        $body = curl_exec($ch);
        $err  = $body === false ? curl_error($ch) : '';
        curl_close($ch);
        $data = is_string($body) ? json_decode($body, true) : null;

        return is_array($data) ? $data : ['error' => ['message' => $err ?: 'no answer from Facebook']];
    }

    private static function err(array $r): string
    {
        return (string) ($r['error']['message'] ?? 'no answer');
    }

    private static function enc(string $t): string
    {
        try {
            return 'enc:' . base64_encode(service('encrypter')->encrypt($t));
        } catch (\Throwable) {
            return $t;
        }
    }

    private static function key(): string
    {
        return (string) (env('saas.secret') ?: env('encryption.key') ?: OwnerLeads::secret('metaStateKey'));
    }
}
