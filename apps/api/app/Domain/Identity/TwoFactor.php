<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Time-based one-time passwords (RFC 6238: SHA-1, 6 digits, 30-second steps)
 * for HQ staff, compatible with Google Authenticator, Microsoft Authenticator,
 * 1Password and others. Implemented here (about 100 lines, covered by the RFC
 * test vectors) instead of adding a dependency.
 *
 * A code is accepted once only, within one step either side of now.
 */
final class TwoFactor
{
    public const DIGITS = 6;

    public const PERIOD = 30;

    public const WINDOW = 1;

    public const RECOVERY_CODES = 10;

    private const BASE32 = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    /** A new random 160-bit secret, Base32-encoded. */
    public function newSecret(): string
    {
        return self::base32Encode(random_bytes(20));
    }

    /** The otpauth:// URI an authenticator app reads from the QR code. */
    public function provisioningUri(string $secret, string $account, string $issuer = 'Lumora HQ'): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account).'?'.http_build_query([
            'secret' => $secret,
            'issuer' => $issuer,
            'algorithm' => 'SHA1',
            'digits' => self::DIGITS,
            'period' => self::PERIOD,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /** The code for a moment in time (RFC 6238 §4). */
    public function codeAt(string $secret, int $timestamp): string
    {
        return $this->hotp(self::base32Decode($secret), intdiv($timestamp, self::PERIOD), self::DIGITS);
    }

    /** Checks a code for a user, refusing a code that was already used. */
    public function verify(User $user, string $secret, string $code, ?int $now = null): bool
    {
        $code = preg_replace('/\D/', '', $code) ?? '';
        if (strlen($code) !== self::DIGITS) {
            return false;
        }

        $step = intdiv($now ?? time(), self::PERIOD);
        $key = self::base32Decode($secret);

        for ($offset = -self::WINDOW; $offset <= self::WINDOW; $offset++) {
            if (hash_equals($this->hotp($key, $step + $offset, self::DIGITS), $code)) {
                // Replay protection: each step's code works once per user.
                return Cache::add("totp-used:{$user->id}:".($step + $offset), true, self::PERIOD * (self::WINDOW * 2 + 2));
            }
        }

        return false;
    }

    /** @return list<string> e.g. "K7MD-2QXP" */
    public function newRecoveryCodes(): array
    {
        return array_map(fn (): string => Str::upper(Str::random(4).'-'.Str::random(4)), range(1, self::RECOVERY_CODES));
    }

    /** Uses up a recovery code (stored hashed). Returns the remaining hashes, or null if the code is wrong. */
    public function useRecoveryCode(User $user, string $code): bool
    {
        /** @var list<string> $hashes */
        $hashes = $user->two_factor_recovery_codes ?? [];
        $hash = self::hashRecoveryCode($code);
        $index = array_search($hash, $hashes, true);
        if ($index === false) {
            return false;
        }

        unset($hashes[$index]);
        $user->forceFill(['two_factor_recovery_codes' => array_values($hashes)])->save();
        activity('auth')->performedOn($user)->causedBy($user)->withProperties(['remaining' => count($hashes)])->event('recovery_code_used')->log('Two-factor recovery code used');

        return true;
    }

    public static function hashRecoveryCode(string $code): string
    {
        return hash_hmac('sha256', 'recovery|'.Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? ''), (string) config('app.key'));
    }

    private function hotp(string $key, int $counter, int $digits): string
    {
        $binary = pack('N*', 0, $counter); // 8-byte big-endian counter (fits for centuries)
        $hash = hash_hmac('sha1', $binary, $key, true);
        $offset = ord($hash[19]) & 0xF;
        $value = ((ord($hash[$offset]) & 0x7F) << 24)
            | (ord($hash[$offset + 1]) << 16)
            | (ord($hash[$offset + 2]) << 8)
            | ord($hash[$offset + 3]);

        return str_pad((string) ($value % (10 ** $digits)), $digits, '0', STR_PAD_LEFT);
    }

    public static function base32Encode(string $bytes): string
    {
        $bits = '';
        foreach (str_split($bytes) as $char) {
            $bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::BASE32[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    public static function base32Decode(string $text): string
    {
        $text = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $text) ?? '');
        $bits = '';
        foreach (str_split($text) as $char) {
            $bits .= str_pad(decbin((int) strpos(self::BASE32, $char)), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr((int) bindec($byte));
            }
        }

        return $out;
    }
}
