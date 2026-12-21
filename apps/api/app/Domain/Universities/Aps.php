<?php

declare(strict_types=1);

namespace App\Domain\Universities;

/**
 * The APS engine (Sprint 14A, S14-1). Pure functions, so every rule can be
 * tested without a database.
 *
 * Rules (per university, kept in HQ): `subjects` = how many of the best
 * subjects count, excluding Life Orientation; `life_orientation` = exclude,
 * include (its points are added) or half (half its points, rounded down,
 * are added); `scale` = levels (NSC level 1–7), levels_with_90 (8 points for
 * 90% or more) or percent (the percentages themselves).
 */
final class Aps
{
    public const LO = 'LO';

    /** NSC achievement level from a percentage (national bands). */
    public static function level(int $percent): int
    {
        return match (true) {
            $percent >= 80 => 7,
            $percent >= 70 => 6,
            $percent >= 60 => 5,
            $percent >= 50 => 4,
            $percent >= 40 => 3,
            $percent >= 30 => 2,
            default => 1,
        };
    }

    public static function points(int $percent, string $scale): int
    {
        return match ($scale) {
            'percent' => $percent,
            'levels_with_90' => $percent >= 90 ? 8 : self::level($percent),
            default => self::level($percent),
        };
    }

    /**
     * @param  array<string, int>  $marks  subject code => percentage
     * @param  array<string, mixed>  $rules
     * @return array{aps: int, counted: list<string>, complete: bool}
     */
    public static function score(array $marks, array $rules): array
    {
        $scale = (string) ($rules['scale'] ?? 'levels');
        $n = (int) ($rules['subjects'] ?? 6);
        $others = array_filter($marks, fn (string $code): bool => $code !== self::LO, ARRAY_FILTER_USE_KEY);
        $points = array_map(fn (int $p): int => self::points($p, $scale), $others);
        arsort($points);
        $best = array_slice($points, 0, $n, true);
        $aps = array_sum($best);
        $counted = array_map('strval', array_keys($best));
        if (isset($marks[self::LO]) && ($rules['life_orientation'] ?? 'exclude') !== 'exclude') {
            $lo = self::points($marks[self::LO], $scale);
            $aps += ($rules['life_orientation'] === 'half') ? intdiv($lo, 2) : $lo;
            $counted[] = self::LO;
        }

        return ['aps' => $aps, 'counted' => $counted, 'complete' => count($others) >= $n];
    }

    /**
     * Checks a programme against the learner's marks (S14-3).
     *
     * @param  array<string, int>  $marks
     * @param  list<list<array{code: string, name: string, min_level: int}>>  $requirements  "one of" groups
     * @return array{status: 'meets'|'close'|'not_yet', aps_needed: int|null, aps_short: int, missing: list<array{subjects: list<string>, need: int, have: int|null}>}
     */
    public static function check(array $marks, int $aps, ?int $minAps, ?int $mathsLitAps, array $requirements): array
    {
        $mathsLit = isset($marks['MATH_LIT']) && ! isset($marks['MATH']) && ! isset($marks['TECH_MATH']);
        $needed = $mathsLit && $mathsLitAps !== null ? $mathsLitAps : $minAps;
        $short = $needed === null ? 0 : max(0, $needed - $aps);
        $missing = [];
        $levelGaps = 0;
        foreach ($requirements as $group) {
            $best = null;
            $met = false;
            foreach ($group as $option) {
                $have = isset($marks[$option['code']]) ? self::level($marks[$option['code']]) : null;
                if ($have !== null && $have >= $option['min_level']) {
                    $met = true;
                    break;
                }
                if ($have !== null && ($best === null || $option['min_level'] - $have < $best['need'] - (int) $best['have'])) {
                    $best = ['need' => $option['min_level'], 'have' => $have];
                }
            }
            if (! $met) {
                $missing[] = ['subjects' => array_column($group, 'name'), 'need' => $best['need'] ?? $group[0]['min_level'], 'have' => $best['have'] ?? null];
                $levelGaps += $best === null ? 99 : $best['need'] - (int) $best['have'];
            }
        }
        $status = match (true) {
            $short === 0 && $missing === [] => 'meets',
            ($missing === [] && $short <= ($needed > 60 ? 30 : 3)) || ($short === 0 && count($missing) === 1 && $levelGaps === 1) => 'close',
            default => 'not_yet',
        };

        return ['status' => $status, 'aps_needed' => $needed, 'aps_short' => $short, 'missing' => $missing];
    }
}
