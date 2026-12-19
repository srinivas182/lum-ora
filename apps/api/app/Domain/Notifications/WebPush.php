<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Billing\Stores\Jwt;
use RuntimeException;

/**
 * Web Push for the website (Sprint 6C): message encryption (RFC 8291,
 * aes128gcm) and VAPID signing (RFC 8292) with PHP's own OpenSSL, so no
 * third-party library is needed. Keys are generated and kept in HQ →
 * Integrations → Web Push.
 */
final class WebPush
{
    /** DER prefix of an uncompressed P-256 public key (SubjectPublicKeyInfo). */
    private const SPKI_P256 = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    /** @return array{public_key: string, private_key: string} base64url raw public key and PEM private key */
    public static function generateVapidKeys(): array
    {
        $key = self::newKey();
        openssl_pkey_export($key, $pem);

        return ['public_key' => self::b64(self::rawPublic($key)), 'private_key' => (string) $pem];
    }

    /**
     * Encrypts a payload for one browser subscription.
     *
     * @return string the request body (header + ciphertext)
     */
    public static function encrypt(string $payload, string $p256dh, string $auth, mixed $localKey = null, ?string $salt = null): string
    {
        $uaPublic = self::unb64($p256dh);
        $authSecret = self::unb64($auth);
        if (strlen($uaPublic) !== 65 || strlen($authSecret) !== 16) {
            throw new RuntimeException('Invalid push subscription keys.');
        }
        // $localKey and $salt are only passed by tests (RFC 8291 test vector).
        $local = $localKey instanceof \OpenSSLAsymmetricKey ? $localKey : self::newKey();
        $asPublic = self::rawPublic($local);
        $shared = self::ecdh($local, $uaPublic);

        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0".$uaPublic.$asPublic, $authSecret);
        $salt ??= random_bytes(16);
        [$cek, $nonce] = self::contentKeys($ikm, $salt);

        $tag = '';
        $cipher = openssl_encrypt($payload."\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($cipher === false) {
            throw new RuntimeException('Push encryption failed.');
        }

        return $salt.pack('N', 4096).chr(65).$asPublic.$cipher.$tag;
    }

    /**
     * Decrypts a body (used by the tests, playing the browser's part).
     *
     * @param  \OpenSSLAsymmetricKey  $uaPrivate
     */
    public static function decrypt(string $body, $uaPrivate, string $authSecret): string
    {
        $salt = substr($body, 0, 16);
        $idLength = ord($body[20]);
        $asPublic = substr($body, 21, $idLength);
        $rest = substr($body, 21 + $idLength);
        $uaPublic = self::rawPublic($uaPrivate);
        $ikm = hash_hkdf('sha256', self::ecdh($uaPrivate, $asPublic), 32, "WebPush: info\0".$uaPublic.$asPublic, $authSecret);
        [$cek, $nonce] = self::contentKeys($ikm, $salt);
        $plain = openssl_decrypt(substr($rest, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($rest, -16));
        if ($plain === false) {
            throw new RuntimeException('Push decryption failed.');
        }

        return rtrim($plain, "\x00\x02");
    }

    /** The Authorization header value for a push service (VAPID). */
    public static function vapidHeader(string $endpoint, string $publicKey, string $privateKeyPem, string $subject): string
    {
        $parts = parse_url($endpoint);
        $audience = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? '');
        $jwt = Jwt::sign([], ['aud' => $audience, 'exp' => time() + 12 * 3600, 'sub' => $subject], $privateKeyPem, 'ES256');

        return "vapid t={$jwt}, k={$publicKey}";
    }

    /** A P-256 private key from its raw 32-byte secret (tests use the RFC 8291 vector). */
    public static function privateKeyFromRaw(string $d): \OpenSSLAsymmetricKey
    {
        $der = hex2bin('30310201010420').$d.hex2bin('a00a06082a8648ce3d030107');
        $key = openssl_pkey_get_private("-----BEGIN EC PRIVATE KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END EC PRIVATE KEY-----\n");
        if ($key === false) {
            throw new RuntimeException('Invalid private key.');
        }

        return $key;
    }

    /** @return \OpenSSLAsymmetricKey */
    public static function newKey()
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if ($key === false) {
            throw new RuntimeException('Could not create a P-256 key.');
        }

        return $key;
    }

    /** @param  \OpenSSLAsymmetricKey  $key */
    public static function rawPublic($key): string
    {
        $ec = openssl_pkey_get_details($key)['ec'] ?? [];

        return "\x04".str_pad((string) ($ec['x'] ?? ''), 32, "\0", STR_PAD_LEFT).str_pad((string) ($ec['y'] ?? ''), 32, "\0", STR_PAD_LEFT);
    }

    public static function b64(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    public static function unb64(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/').str_repeat('=', (4 - strlen($text) % 4) % 4), true);
    }

    /** @param  \OpenSSLAsymmetricKey  $private */
    private static function ecdh($private, string $peerRaw): string
    {
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin(self::SPKI_P256).$peerRaw), 64, "\n")."-----END PUBLIC KEY-----\n";
        $peer = openssl_pkey_get_public($pem);
        $secret = $peer === false ? false : openssl_pkey_derive($peer, $private, 32);
        if ($secret === false) {
            throw new RuntimeException('Key agreement failed.');
        }

        return $secret;
    }

    /** @return array{0: string, 1: string} content key and nonce */
    private static function contentKeys(string $ikm, string $salt): array
    {
        return [
            hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt),
            hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt),
        ];
    }
}
