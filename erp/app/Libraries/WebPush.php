<?php

namespace App\Libraries;

use RuntimeException;
use Throwable;

/**
 * Phone / browser notifications through the browsers' own free push services (Web Push).
 * No paid service and no Firebase account: the browser gives us an address (endpoint)
 * and keys, we encrypt the message (RFC 8291, aes128gcm) and sign it with our own
 * VAPID key (RFC 8292). Keys are made once per company and kept in Settings.
 */
class WebPush
{
    /** DER header of a P-256 public key; the 65-byte raw point follows it. */
    private const P256_SPKI = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public static function supported(): bool
    {
        return function_exists('openssl_pkey_derive') && function_exists('curl_init')
            && in_array('aes-128-gcm', openssl_get_cipher_methods(), true);
    }

    /** VAPID public key (base64url, raw point) for the browser's subscribe(); made on first use. */
    public static function publicKey(): string
    {
        return self::keys()['public'];
    }

    /** @return array{public: string, private: string} */
    private static function keys(): array
    {
        $pub  = (string) setting('Solar.pushPublicKey');
        $priv = (string) setting('Solar.pushPrivateKey');
        if ($pub !== '' && $priv !== '' && openssl_pkey_get_private($priv)) {
            return ['public' => $pub, 'private' => $priv];
        }
        [$privPem, $raw] = self::newKey();
        setting('Solar.pushPrivateKey', $privPem);
        setting('Solar.pushPublicKey', self::b64($raw));

        return ['public' => self::b64($raw), 'private' => $privPem];
    }

    /** @return array{0: string, 1: string} PEM private key and raw 65-byte public point */
    private static function newKey(): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if (! $key) {
            throw new RuntimeException('Could not make a push key (OpenSSL EC missing).');
        }
        openssl_pkey_export($key, $pem);
        $d = openssl_pkey_get_details($key)['ec'];

        return [$pem, "\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT)];
    }

    /**
     * Sends a notification to every phone / browser the users turned on. Never throws.
     *
     * @param list<int> $userIds
     */
    public static function toUsers(array $userIds, array $message): int
    {
        if ($userIds === [] || ! self::supported()) {
            return 0;
        }
        try {
            $db   = db_connect();
            if (! $db->tableExists('push_subscriptions')) {
                return 0;
            }
            $subs = $db->table('push_subscriptions')->whereIn('user_id', $userIds)->get()->getResultArray();
            $sent = 0;
            foreach ($subs as $s) {
                $code = self::send($s, $message);
                if ($code >= 200 && $code < 300) {
                    $sent++;
                    $db->table('push_subscriptions')->where('id', $s['id'])->update(['last_used_at' => date('Y-m-d H:i:s'), 'fail_count' => 0]);
                } elseif (in_array($code, [404, 410], true) || (int) $s['fail_count'] >= 20) {
                    // The user switched notifications off or uninstalled the app: forget this phone.
                    $db->table('push_subscriptions')->where('id', $s['id'])->delete();
                } else {
                    $db->table('push_subscriptions')->where('id', $s['id'])->set('fail_count', 'fail_count + 1', false)->update();
                }
            }

            return $sent;
        } catch (Throwable $e) {
            log_message('error', 'Web push failed: ' . $e->getMessage());

            return 0;
        }
    }

    /**
     * One push. Returns the push service's HTTP status (0 = network error).
     *
     * @param array{endpoint: string, p256dh: string, auth: string} $sub
     */
    public static function send(array $sub, array $message): int
    {
        $req = self::request($sub, json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $ch  = curl_init($sub['endpoint']);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $req['body'],
            CURLOPT_HTTPHEADER     => $req['headers'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT        => 5,
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($code >= 400 && ! in_array($code, [404, 410], true)) {
            log_message('warning', 'Web push to ' . parse_url($sub['endpoint'], PHP_URL_HOST) . ' answered ' . $code);
        }

        return $code;
    }

    /**
     * Builds the encrypted body and headers (kept separate from the HTTP call so tests can check it).
     *
     * @return array{body: string, headers: list<string>}
     */
    public static function request(array $sub, string $payload): array
    {
        $uaPublic = self::unb64($sub['p256dh']);
        $authSec  = self::unb64($sub['auth']);
        if (strlen($uaPublic) !== 65 || $uaPublic[0] !== "\x04" || strlen($authSec) < 16) {
            throw new RuntimeException('Bad push keys from the browser.');
        }

        // RFC 8291: one-time key, shared secret, then key and nonce for AES-128-GCM.
        [$asPem, $asPublic] = self::newKey();
        $peer   = openssl_pkey_get_public(self::pem($uaPublic));
        $shared = openssl_pkey_derive($peer, openssl_pkey_get_private($asPem), 32);
        if ($shared === false) {
            throw new RuntimeException('Push key exchange failed.');
        }
        $ikm   = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $uaPublic . $asPublic, $authSec);
        $salt  = random_bytes(16);
        $cek   = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $tag   = '';
        $ct    = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        $body  = $salt . pack('N', 4096) . chr(65) . $asPublic . $ct . $tag;

        $keys = self::keys();
        $url  = parse_url($sub['endpoint']);
        $jwt  = self::jwt(['aud' => $url['scheme'] . '://' . $url['host'], 'exp' => time() + 12 * 3600, 'sub' => self::subject()], $keys['private']);

        return ['body' => $body, 'headers' => [
            'Content-Type: application/octet-stream',
            'Content-Encoding: aes128gcm',
            'TTL: 86400',
            'Urgency: high',
            'Authorization: vapid t=' . $jwt . ', k=' . $keys['public'],
        ]];
    }

    /** VAPID contact: the company's web address (no personal email needed). */
    private static function subject(): string
    {
        $base = rtrim(base_url(), '/');

        return str_starts_with($base, 'https://') ? $base : 'https://sygmasolarsuite.com';
    }

    private static function jwt(array $claims, string $privPem): string
    {
        $data = self::b64('{"typ":"JWT","alg":"ES256"}') . '.' . self::b64(json_encode($claims, JSON_UNESCAPED_SLASHES));
        if (! openssl_sign($data, $der, openssl_pkey_get_private($privPem), OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Could not sign the push token.');
        }

        return $data . '.' . self::b64(self::derToRaw($der));
    }

    /** OpenSSL gives an ASN.1 signature; JWT wants r and s as 32 bytes each. */
    private static function derToRaw(string $der): string
    {
        $pos = 2 + (ord($der[1]) & 0x80 ? (ord($der[1]) & 0x7f) : 0);
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $len  = ord($der[$pos + 1]);
            $int  = ltrim(substr($der, $pos + 2, $len), "\0");
            $out .= str_pad($int, 32, "\0", STR_PAD_LEFT);
            $pos += 2 + $len;
        }

        return $out;
    }

    private static function pem(string $rawPublic): string
    {
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin(self::P256_SPKI) . $rawPublic), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    public static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    public static function unb64(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/'), true);
    }
}
