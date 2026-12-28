<?php

declare(strict_types=1);

namespace App\Domain\Safety;

/**
 * Screens short text that learners send to others (Sprint 22A: Career Talk
 * questions). Refuses contact details, links and a small list of blocked
 * words straight away; everything else still goes to a human moderator.
 */
final class TextScreen
{
    /** Kept short and conservative: the moderator catches the rest. English, isiZulu and Afrikaans. */
    private const BLOCKED = ['fuck', 'shit', 'bitch', 'cunt', 'dick', 'porn', 'sex', 'nude', 'kill yourself', 'kys', 'nigger', 'kaffir', 'faggot', 'msunu', 'nyo', 'poes', 'naai', 'whatsapp me', 'dm me', 'snapchat', 'instagram'];

    /** @return string|null why the text is refused, or null when it may go to the moderator */
    public function refuse(string $text): ?string
    {
        $t = mb_strtolower($text);
        if (preg_match('/[\w.+-]+@[\w-]+\.[\w.]+/u', $t) === 1) {
            return 'Please don’t share email addresses.';
        }
        $digits = preg_replace('/\D/', '', $t) ?? '';
        if (preg_match('/(\+?\d[\d\s().-]{7,}\d)/', $t) === 1 && strlen($digits) >= 9) {
            return 'Please don’t share phone numbers.';
        }
        if (preg_match('#(https?://|www\.|\b[a-z0-9-]+\.(com|co\.za|org|net|io|me|ly|gg)\b|t\.me/|wa\.me/)#u', $t) === 1) {
            return 'Please don’t share links.';
        }
        foreach (self::BLOCKED as $w) {
            if (preg_match('/\b'.preg_quote($w, '/').'\b/u', $t) === 1) {
                return 'Please keep questions kind and about careers.';
            }
        }

        return null;
    }
}
