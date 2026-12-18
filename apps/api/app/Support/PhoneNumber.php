<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Normalises phone numbers to E.164. South Africa (+27) is the default
 * country: "082 123 4567" becomes "+27821234567". Numbers from other
 * countries must be entered with their + prefix.
 */
final class PhoneNumber
{
    public const SOUTH_AFRICA = '+27';

    /** Returns the E.164 number, or null if it is not a valid phone number. */
    public static function normalise(string $input): ?string
    {
        $digits = preg_replace('/[^\d+]/', '', trim($input)) ?? '';

        if (str_starts_with($digits, '00')) {
            $digits = '+'.substr($digits, 2);
        } elseif (preg_match('/^0\d{9}$/', $digits) === 1) {
            $digits = self::SOUTH_AFRICA.substr($digits, 1);
        } elseif (preg_match('/^27\d{9}$/', $digits) === 1) {
            $digits = '+'.$digits;
        }

        if (preg_match('/^\+[1-9]\d{7,14}$/', $digits) !== 1) {
            return null;
        }

        // South African numbers are always +27 followed by nine digits.
        if (str_starts_with($digits, self::SOUTH_AFRICA) && preg_match('/^\+27[1-8]\d{8}$/', $digits) !== 1) {
            return null;
        }

        return $digits;
    }

    public static function isSouthAfrican(string $e164): bool
    {
        return str_starts_with($e164, self::SOUTH_AFRICA);
    }

    /** "+27821234567" → "+27 82 ••• 4567". */
    public static function mask(string $e164): string
    {
        if (self::isSouthAfrican($e164)) {
            return '+27 '.substr($e164, 3, 2).' ••• '.substr($e164, -4);
        }

        return substr($e164, 0, 4).' ••• '.substr($e164, -4);
    }

    /** "thabo@example.co.za" → "th•••@example.co.za". */
    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 2).'•••@'.$domain;
    }

    public static function maskAny(string $destination): string
    {
        return str_contains($destination, '@') ? self::maskEmail($destination) : self::mask($destination);
    }
}
