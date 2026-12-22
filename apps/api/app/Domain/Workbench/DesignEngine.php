<?php

declare(strict_types=1);

namespace App\Domain\Workbench;

/**
 * Design-principle checks for the design canvas (Sprint 19B, S19-2). A port of
 * packages/core/src/design.ts; both pass packages/core/src/design.fixtures.json.
 */
final class DesignEngine
{
    public const MAX_ELEMENTS = 40;

    /** WCAG contrast ratio between two #rrggbb colours, rounded to 2 decimals. */
    public static function contrast(string $a, string $b): float
    {
        $x = self::lum($a);
        $y = self::lum($b);
        [$hi, $lo] = $x >= $y ? [$x, $y] : [$y, $x];

        return round(($hi + 0.05) / ($lo + 0.05), 2);
    }

    /**
     * The colour behind element $index: the topmost rectangle or ellipse below it covering its centre, else the background.
     *
     * @param  list<array<string, mixed>>  $els
     */
    public static function behind(string $background, array $els, int $index): string
    {
        $el = $els[$index] ?? null;
        if ($el === null) {
            return $background;
        }
        $cx = (float) $el['x'] + (float) $el['w'] / 2;
        $cy = (float) $el['y'] + (float) $el['h'] / 2;
        for ($i = $index - 1; $i >= 0; $i--) {
            $s = $els[$i];
            if ($s['type'] === 'rect' && $cx >= $s['x'] && $cx <= $s['x'] + $s['w'] && $cy >= $s['y'] && $cy <= $s['y'] + $s['h']) {
                return (string) $s['fill'];
            }
            if ($s['type'] === 'ellipse') {
                $rx = (float) $s['w'] / 2;
                $ry = (float) $s['h'] / 2;
                if ($rx > 0 && $ry > 0 && (($cx - $s['x'] - $rx) / $rx) ** 2 + (($cy - $s['y'] - $ry) / $ry) ** 2 <= 1) {
                    return (string) $s['fill'];
                }
            }
        }

        return $background;
    }

    /**
     * @param  array<string, mixed>  $scene  {artboard: {w, h, label}}
     * @param  array<string, mixed>  $doc  {background, elements}
     * @param  list<array<string, mixed>>  $tests
     * @return array{passed: bool, checks: list<array<string, mixed>>, stats: array{elements: int, colours: int, worst_contrast: float|null}}
     */
    public function check(array $scene, array $doc, array $tests): array
    {
        /** @var list<array<string, mixed>> $els */
        $els = array_values(array_slice(array_filter((array) ($doc['elements'] ?? []), 'is_array'), 0, self::MAX_ELEMENTS));
        $bg = (string) ($doc['background'] ?? '#ffffff');
        $w = (float) ($scene['artboard']['w'] ?? 0);
        $h = (float) ($scene['artboard']['h'] ?? 0);
        $texts = [];
        foreach ($els as $i => $e) {
            if (($e['type'] ?? '') === 'text' && trim((string) ($e['text'] ?? '')) !== '') {
                $texts[$i] = $e;
            }
        }
        $colours = array_unique([self::norm($bg), ...array_map(fn (array $e): string => self::norm((string) ($e['fill'] ?? '')), $els)]);
        $worst = null;
        $checks = [];
        foreach ($tests as $t) {
            switch ($t['key'] ?? '') {
                case 'inside':
                    $out = [];
                    foreach ($els as $e) {
                        if ($e['x'] < 0 || $e['y'] < 0 || $w < $e['x'] + $e['w'] || $h < $e['y'] + $e['h']) {
                            $out[] = (string) $e['id'];
                        }
                    }
                    $checks[] = ['key' => 'inside', 'passed' => $out === [], 'message' => $out === [] ? 'Everything is on the artboard.' : count($out).' part(s) hang off the edge. Pull them back in.', 'ids' => $out];
                    break;
                case 'contrast':
                    $bad = [];
                    $low = null;
                    foreach ($texts as $i => $e) {
                        $ratio = self::contrast((string) $e['fill'], self::behind($bg, $els, $i));
                        $size = (float) ($e['size'] ?? 16);
                        $large = $size >= 24 || ($size >= 19 && (bool) ($e['bold'] ?? false));
                        if ($ratio < ($large ? 3 : 4.5)) {
                            $bad[] = (string) $e['id'];
                        }
                        $low = $low === null ? $ratio : min($low, $ratio);
                    }
                    $worst = $low;
                    $checks[] = ['key' => 'contrast', 'passed' => $bad === [] && $texts !== [], 'ids' => $bad, 'message' => $texts === [] ? 'Add some text first.' : ($bad === [] ? "Easy to read: the lowest contrast is {$low}:1." : "Hard to read: contrast {$low}:1. Text needs 4.5:1 (3:1 when large). Darken the text or lighten what is behind it.")];
                    break;
                case 'hierarchy':
                    $head = 0.0;
                    $body = 0.0;
                    foreach ($texts as $e) {
                        if (($e['role'] ?? null) === 'headline') {
                            $head = max($head, (float) ($e['size'] ?? 16));
                        } else {
                            $body = max($body, (float) ($e['size'] ?? 16));
                        }
                    }
                    $ok = $head > 0 && $body > 0 && $head >= $body * 2;
                    $checks[] = ['key' => 'hierarchy', 'passed' => $ok, 'message' => $head == 0 ? 'Mark one text as the headline.' : ($ok ? 'Clear hierarchy: the headline stands out.' : 'Make the headline at least twice the other text ('.self::num($head).' vs '.self::num($body).').')];
                    break;
                case 'roles':
                    $word = ['headline' => 'a headline', 'body' => 'body text', 'cta' => 'a call to action', 'logo' => 'a logo'];
                    $missing = [];
                    foreach ((array) ($t['roles'] ?? []) as $r) {
                        $found = false;
                        foreach ($els as $e) {
                            $found = $found || (($e['role'] ?? null) === $r && (($e['type'] ?? '') !== 'text' || trim((string) ($e['text'] ?? '')) !== ''));
                        }
                        if (! $found) {
                            $missing[] = $word[$r] ?? (string) $r;
                        }
                    }
                    $checks[] = ['key' => 'roles', 'passed' => $missing === [], 'message' => $missing === [] ? 'All the parts are there.' : 'Add '.implode(' and ', $missing).'.'];
                    break;
                case 'colours':
                    $max = (int) ($t['max'] ?? 4);
                    $n = count($colours);
                    $checks[] = ['key' => 'colours', 'passed' => $n <= $max, 'message' => $n <= $max ? "{$n} colours: a tidy palette." : "{$n} colours. Use {$max} or fewer."];
                    break;
                case 'aligned':
                    $groups = [];
                    foreach ($els as $e) {
                        $l = 'l'.(int) round((float) $e['x'] / 4);
                        $c = 'c'.(int) round(((float) $e['x'] + (float) $e['w'] / 2) / 4);
                        $groups[$l] = ($groups[$l] ?? 0) + 1;
                        $groups[$c] = ($groups[$c] ?? 0) + 1;
                    }
                    $best = $groups === [] ? 0 : max($groups);
                    $min = (int) ($t['min'] ?? 3);
                    $checks[] = ['key' => 'aligned', 'passed' => $best >= $min, 'message' => $best >= $min ? "{$best} parts line up." : "Line up at least {$min} parts on the same left edge or centre."];
                    break;
            }
        }
        $passed = true;
        foreach ($checks as $c) {
            $passed = $passed && $c['passed'];
        }

        return ['passed' => $passed, 'checks' => $checks, 'stats' => ['elements' => count($els), 'colours' => count($colours), 'worst_contrast' => $worst]];
    }

    private static function lum(string $c): float
    {
        $rgb = self::rgb($c) ?? [0, 0, 0];
        $lin = array_map(function (int $v): float {
            $s = $v / 255;

            return $s <= 0.03928 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
    }

    /** @return array{0: int, 1: int, 2: int}|null */
    private static function rgb(string $c): ?array
    {
        if (preg_match('/^#?([0-9a-f]{6})$/i', trim($c), $m) !== 1) {
            return null;
        }
        $n = (int) hexdec($m[1]);

        return [($n >> 16) & 255, ($n >> 8) & 255, $n & 255];
    }

    private static function norm(string $c): string
    {
        return self::rgb($c) !== null ? '#'.strtolower(str_replace('#', '', trim($c))) : strtolower(trim($c));
    }

    private static function num(float $n): string
    {
        return floor($n) === $n ? (string) (int) $n : (string) $n;
    }
}
