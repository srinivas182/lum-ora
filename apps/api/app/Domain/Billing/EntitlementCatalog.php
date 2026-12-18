<?php

declare(strict_types=1);

namespace App\Domain\Billing;

/**
 * Every feature a plan can switch on or limit. HQ edits the values per plan
 * (HQ → Plans); the keys, labels and types live here so the website, the app
 * and the server agree on what each one means.
 *
 * Types: "bool" (on/off) or "limit" (a number; null = unlimited, 0 = none).
 */
final class EntitlementCatalog
{
    /** @var array<string, array{label: string, type: 'bool'|'limit', unit: string, from_sprint: int}> */
    public const FEATURES = [
        'lessons.weekly_limit' => ['label' => 'Lessons a week', 'type' => 'limit', 'unit' => 'lessons', 'from_sprint' => 4],
        'tests.full' => ['label' => 'Full tests and mock exams', 'type' => 'bool', 'unit' => '', 'from_sprint' => 4],
        'lum_ai.daily_messages' => ['label' => 'Lum AI messages a day', 'type' => 'limit', 'unit' => 'messages', 'from_sprint' => 5],
        'skills.count' => ['label' => 'Skills Workbench skills', 'type' => 'limit', 'unit' => 'skills', 'from_sprint' => 7],
        'portfolio.full' => ['label' => 'Full portfolio', 'type' => 'bool', 'unit' => '', 'from_sprint' => 8],
        'career_tools.full' => ['label' => 'Full career tools', 'type' => 'bool', 'unit' => '', 'from_sprint' => 14],
        'teacher_credit.monthly' => ['label' => 'Live teacher credits a month', 'type' => 'limit', 'unit' => 'credits', 'from_sprint' => 17],
    ];

    /**
     * Proposed matrix (Sprint 2 spec, D4). Seeded once; HQ owns it after that.
     *
     * @var array<string, array<string, bool|int|null>>
     */
    public const DEFAULTS = [
        'standard' => ['lessons.weekly_limit' => 5, 'tests.full' => false, 'lum_ai.daily_messages' => 0, 'skills.count' => 1, 'portfolio.full' => false, 'career_tools.full' => false, 'teacher_credit.monthly' => 0],
        'premium' => ['lessons.weekly_limit' => null, 'tests.full' => true, 'lum_ai.daily_messages' => 30, 'skills.count' => null, 'portfolio.full' => true, 'career_tools.full' => false, 'teacher_credit.monthly' => 0],
        'platinum' => ['lessons.weekly_limit' => null, 'tests.full' => true, 'lum_ai.daily_messages' => 100, 'skills.count' => null, 'portfolio.full' => true, 'career_tools.full' => true, 'teacher_credit.monthly' => 1],
    ];

    /**
     * Cleans HQ input: unknown keys dropped, booleans and limits typed.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, bool|int|null>
     */
    public static function normalise(array $values): array
    {
        $clean = [];
        foreach (self::FEATURES as $key => $feature) {
            $value = $values[$key] ?? null;
            $clean[$key] = $feature['type'] === 'bool'
                ? filter_var($value, FILTER_VALIDATE_BOOLEAN)
                : ($value === null || $value === '' ? null : max(0, (int) $value));
        }

        return $clean;
    }

    /** "Unlimited", "30 messages", "Included", "—". */
    public static function display(string $key, bool|int|null $value): string
    {
        $feature = self::FEATURES[$key] ?? null;
        if ($feature === null) {
            return '';
        }
        if ($feature['type'] === 'bool') {
            return $value ? 'Included' : 'Not included';
        }

        return match (true) {
            $value === null => 'Unlimited',
            $value === 0 || $value === false => 'Not included',
            // "1 skill", "1 credit", "5 lessons".
            $value === 1 => trim('1 '.rtrim($feature['unit'], 's')),
            default => trim($value.' '.$feature['unit']),
        };
    }
}
