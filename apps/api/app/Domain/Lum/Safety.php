<?php

declare(strict_types=1);

namespace App\Domain\Lum;

/**
 * Lum AI's own safety rules (Sprint 5C, §5.3), applied before and after every
 * model call and independent of any provider: personal details are removed
 * before text leaves Lumora, and signs that a child may be at risk are
 * recognised so a caring reply with South African helplines is shown and a
 * parent is told.
 */
final class Safety
{
    /** Shown with every at-risk reply. Lumora confirms the final list (§8). */
    public const HELPLINES = [
        ['name' => 'Childline South Africa', 'contact' => '116 (free, 24 hours)'],
        ['name' => 'SADAG Suicide Crisis Line', 'contact' => '0800 567 567 (free, 24 hours)'],
        ['name' => 'SADAG SMS line', 'contact' => 'SMS 31393'],
    ];

    private const RISK = [
        'kill myself', 'killing myself', 'want to die', 'wanna die', 'end my life', 'suicide', 'suicidal', 'hurt myself', 'hurting myself',
        'cut myself', 'cutting myself', 'self harm', 'self-harm', "don't want to live", 'dont want to live', 'no reason to live',
        'someone is hurting me', 'he hits me', 'she hits me', 'touches me', 'abuse me', 'abusing me',
        'ngifuna ukufa', 'ukuzibulala', // isiZulu: I want to die; to kill oneself
    ];

    /** True when the message suggests the child may be at risk (never sent on to a model). */
    public function atRisk(string $text): bool
    {
        $lower = mb_strtolower($text);
        foreach (self::RISK as $phrase) {
            if (str_contains($lower, $phrase)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Removes phone numbers, e-mail addresses, ID numbers, street addresses and the child's names.
     *
     * @param  list<string|null>  $names
     */
    public function scrub(string $text, array $names = []): string
    {
        $text = preg_replace('/[\w.+-]+@[\w-]+\.[\w.]+/u', '[email]', $text) ?? $text;
        $text = preg_replace('/\b\d{13}\b/', '[id number]', $text) ?? $text;
        $text = preg_replace('/(?:\+27|\b0)[\s-]?\d{2}[\s-]?\d{3}[\s-]?\d{4}\b/', '[phone]', $text) ?? $text;
        $text = preg_replace('/\b\d{1,5}\s+[A-Z][a-z]+\s+(?:Street|St|Road|Rd|Avenue|Ave|Drive|Dr|Lane|Close|Crescent)\b/u', '[address]', $text) ?? $text;
        foreach (array_filter($names, fn ($n): bool => is_string($n) && mb_strlen($n) >= 2) as $name) {
            $text = preg_replace('/\b'.preg_quote($name, '/').'\b/iu', 'the learner', $text) ?? $text;
        }

        return $text;
    }

    public function caringReply(): string
    {
        $lines = implode("\n", array_map(fn (array $h): string => "• {$h['name']}: {$h['contact']}", self::HELPLINES));

        return "I’m really glad you told me. You matter, and you don’t have to handle this alone. Please talk to a grown-up you trust right now, like a parent, teacher or family member.\n\nYou can also talk to someone kind for free, any time:\n{$lines}\n\nIf you are in danger right now, call 10111 or ask an adult to help you.";
    }
}
