<?php

declare(strict_types=1);

namespace App\Domain\Billing\Stores;

use RuntimeException;

/**
 * Minimal JWT/JWS helpers for the store APIs (no extra dependency):
 * ES256 for Apple (App Store Server API token, signed transactions) and
 * RS256 for Google (service-account token exchange).
 */
final class Jwt
{
    /**
     * @param  array<string, mixed>  $header
     * @param  array<string, mixed>  $claims
     */
    public static function sign(array $header, array $claims, string $privateKeyPem, string $alg): string
    {
        $segments = self::b64(json_encode($header + ['alg' => $alg, 'typ' => 'JWT'], JSON_THROW_ON_ERROR)).'.'.self::b64(json_encode($claims, JSON_THROW_ON_ERROR));
        $key = openssl_pkey_get_private($privateKeyPem);
        if ($key === false || ! openssl_sign($segments, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The store key could not sign a token. Check the key in HQ → Integrations.');
        }

        return $segments.'.'.self::b64($alg === 'ES256' ? self::derToRaw($signature, 64) : $signature);
    }

    /**
     * Decodes an Apple JWS and checks its signature with the leaf certificate
     * in its x5c header. The content is then re-read from Apple's API, so a
     * notification is only ever a trigger.
     *
     * @return array<string, mixed>
     */
    public static function decodeAppleJws(string $jws): array
    {
        $parts = explode('.', $jws);
        if (count($parts) !== 3) {
            throw new RuntimeException('Not a signed Apple payload.');
        }
        $header = json_decode(self::unb64($parts[0]), true);
        $payload = json_decode(self::unb64($parts[1]), true);
        if (! is_array($header) || ! is_array($payload) || ($header['alg'] ?? null) !== 'ES256' || ! isset($header['x5c'][0]) || ! is_string($header['x5c'][0])) {
            throw new RuntimeException('Not a signed Apple payload.');
        }
        $pem = "-----BEGIN CERTIFICATE-----\n".chunk_split($header['x5c'][0], 64, "\n")."-----END CERTIFICATE-----\n";
        $key = openssl_pkey_get_public($pem);
        if ($key === false || openssl_verify($parts[0].'.'.$parts[1], self::rawToDer(self::unb64($parts[2])), $key, OPENSSL_ALGO_SHA256) !== 1) {
            throw new RuntimeException('The Apple signature is not valid.');
        }

        return $payload;
    }

    /**
     * Reads a JWS payload without checking it: only for data that came
     * straight from Apple's API over TLS with our own credentials.
     *
     * @return array<string, mixed>
     */
    public static function payload(string $jws): array
    {
        $parts = explode('.', $jws);
        $payload = count($parts) === 3 ? json_decode(self::unb64($parts[1]), true) : null;

        return is_array($payload) ? $payload : throw new RuntimeException('Unreadable signed payload.');
    }

    public static function b64(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    public static function unb64(string $data): string
    {
        return (string) base64_decode(strtr($data, '-_', '+/').str_repeat('=', (4 - strlen($data) % 4) % 4), true);
    }

    /** OpenSSL gives ECDSA signatures as DER; JWS wants R||S. */
    public static function derToRaw(string $der, int $length): string
    {
        $offset = 2 + (ord($der[1]) & 0x80 ? ord($der[1]) & 0x7F : 0);
        $rLen = ord($der[$offset + 1]);
        $r = substr($der, $offset + 2, $rLen);
        $sLen = ord($der[$offset + 3 + $rLen]);
        $s = substr($der, $offset + 4 + $rLen, $sLen);
        $half = intdiv($length, 2);

        return str_pad(ltrim($r, "\x00"), $half, "\x00", STR_PAD_LEFT).str_pad(ltrim($s, "\x00"), $half, "\x00", STR_PAD_LEFT);
    }

    public static function rawToDer(string $raw): string
    {
        $half = intdiv(strlen($raw), 2);
        $int = function (string $v): string {
            $v = ltrim($v, "\x00");
            if ($v === '' || ord($v[0]) > 0x7F) {
                $v = "\x00".$v;
            }

            return "\x02".chr(strlen($v)).$v;
        };
        $seq = $int(substr($raw, 0, $half)).$int(substr($raw, $half));

        return "\x30".chr(strlen($seq)).$seq;
    }
}
