<?php

namespace App\Shared\Push;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Notificări Web Push fără pachete externe: VAPID (JWT ES256, RFC 8292) +
 * criptare aes128gcm (RFC 8291), doar cu OpenSSL din PHP.
 */
class WebPush
{
    private const P256_SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    public function configured(): bool
    {
        return config('sitesupply.push.public_key') !== '' && config('sitesupply.push.private_key') !== '';
    }

    /** @return array{public: string, private: string} chei VAPID noi (base64url) */
    public static function generateKeys(): array
    {
        [$private, $public] = self::newKeyPair();

        return ['public' => self::b64($public), 'private' => self::b64($private)];
    }

    /**
     * Trimite o notificare. Întoarce codul HTTP (201 = ok, 404/410 = abonament expirat).
     *
     * @param  array<string, mixed>  $payload
     */
    public function send(string $endpoint, string $userPublicKey, string $userAuth, array $payload, int $ttl = 86400): int
    {
        if (! $this->configured()) {
            throw new RuntimeException('Lipsesc cheile VAPID (php artisan sitesupply:push-chei).');
        }

        $body = $this->encrypt(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), self::unb64($userPublicKey), self::unb64($userAuth));
        $parts = parse_url($endpoint);
        $audience = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        $response = Http::timeout(15)->withHeaders([
            'Authorization' => 'vapid t='.$this->jwt($audience).', k='.config('sitesupply.push.public_key'),
            'Content-Encoding' => 'aes128gcm',
            'Content-Type' => 'application/octet-stream',
            'TTL' => (string) $ttl,
            'Urgency' => 'normal',
        ])->withBody($body, 'application/octet-stream')->post($endpoint);

        return $response->status();
    }

    /** Criptare aes128gcm (RFC 8291) pentru cheia publică (65 octeți) și secretul (16) ale abonatului. */
    public function encrypt(string $plaintext, string $uaPublic, string $authSecret, ?string $salt = null): string
    {
        [$asPrivate, $asPublic, $asKey] = self::newKeyPair(withKey: true);

        $shared = openssl_pkey_derive(self::publicKeyPem($uaPublic), $asKey, 32);
        if ($shared === false) {
            throw new RuntimeException('Cheia abonamentului push nu e validă.');
        }

        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0".$uaPublic.$asPublic, $authSecret);
        $salt ??= random_bytes(16);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);

        $cipher = openssl_encrypt($plaintext."\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);

        return $salt.pack('N', 4096).chr(strlen($asPublic)).$asPublic.$cipher.$tag;
    }

    private function jwt(string $audience): string
    {
        $header = self::b64(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = self::b64(json_encode(['aud' => $audience, 'exp' => time() + 12 * 3600, 'sub' => config('sitesupply.push.subject')]));
        $key = self::privateKeyPem(self::unb64(config('sitesupply.push.private_key')), self::unb64(config('sitesupply.push.public_key')));

        if (! openssl_sign("$header.$claims", $der, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Semnare VAPID eșuată – verifică VAPID_PRIVATE_KEY.');
        }

        return "$header.$claims.".self::b64(self::derToRaw($der));
    }

    /** @return array{0: string, 1: string, 2?: \OpenSSLAsymmetricKey} [d (32), public (65), cheia] */
    private static function newKeyPair(bool $withKey = false): array
    {
        $options = ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
        $key = @openssl_pkey_new($options);
        // Windows (Laragon/XAMPP): OpenSSL nu-și găsește openssl.cnf
        if ($key === false && ($cnf = self::opensslConfig())) {
            $key = @openssl_pkey_new($options + ['config' => $cnf]);
        }
        if ($key === false) {
            throw new RuntimeException('OpenSSL nu poate genera chei EC: '.openssl_error_string());
        }
        $ec = openssl_pkey_get_details($key)['ec'];
        $pad = fn (string $v) => str_pad($v, 32, "\0", STR_PAD_LEFT);
        $public = "\x04".$pad($ec['x']).$pad($ec['y']);

        return $withKey ? [$pad($ec['d']), $public, $key] : [$pad($ec['d']), $public];
    }

    private static function opensslConfig(): ?string
    {
        foreach ([getenv('OPENSSL_CONF') ?: '', dirname(PHP_BINARY).'/extras/ssl/openssl.cnf', dirname(PHP_BINARY).'/extras/openssl/openssl.cnf'] as $path) {
            if ($path !== '' && is_file($path)) {
                return $path;
            }
        }

        return null;
    }

    public static function publicKeyPem(string $raw65): string
    {
        $der = hex2bin(self::P256_SPKI_PREFIX).$raw65;

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    public static function privateKeyPem(string $d, string $public): string
    {
        // SEC1 ECPrivateKey: versiune 1, d, curba P-256, cheia publică
        $der = hex2bin('30770201010420').$d.hex2bin('a00a06082a8648ce3d030107a144034200').$public;

        return "-----BEGIN EC PRIVATE KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END EC PRIVATE KEY-----\n";
    }

    /** Semnătura ECDSA din DER în formatul JWT (r||s, 64 octeți). */
    public static function derToRaw(string $der): string
    {
        $offset = 2 + (ord($der[1]) & 0x80 ? ord($der[1]) & 0x7F : 0);
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$offset + 1]);
            $int = ltrim(substr($der, $offset + 2, $len), "\0");
            $out .= str_pad($int, 32, "\0", STR_PAD_LEFT);
            $offset += 2 + $len;
        }

        return $out;
    }

    public static function b64(string $bin): string
    {
        return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
    }

    public static function unb64(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'));
    }
}
