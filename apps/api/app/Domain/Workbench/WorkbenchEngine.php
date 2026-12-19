<?php

declare(strict_types=1);

namespace App\Domain\Workbench;

/**
 * The server's copy of the Workbench engine (Sprint 9A, S9-1): a line-by-line
 * port of `packages/core/src/workbench.ts`, checked against the same
 * `workbench.fixtures.json`, so a challenge only counts when the server gets
 * the same result from the saved design.
 *
 * Placement: {kind, material, length, depth, x, y, z?}. Scene: {width,
 * height, ground[], road?}. Tests: reach | load{load} | stability{height} |
 * limit{parts?, budget?}.
 */
final class WorkbenchEngine
{
    /** @var array<string, array{strength: int, weight: int, cost: int}> */
    public const MATERIALS = [
        'wood' => ['strength' => 12, 'weight' => 1, 'cost' => 1],
        'steel' => ['strength' => 30, 'weight' => 3, 'cost' => 3],
        'concrete' => ['strength' => 20, 'weight' => 4, 'cost' => 2],
        'stone' => ['strength' => 8, 'weight' => 3, 'cost' => 1],
    ];

    public const KINDS = ['pier', 'beam', 'block', 'brace'];

    /**
     * @param  array<string, mixed>  $p
     * @return list<array{0: int, 1: int}>
     */
    public function cells(array $p): array
    {
        $out = [];
        $x = (int) $p['x'];
        $y = (int) $p['y'];
        if ($p['kind'] === 'beam') {
            for ($i = 0; $i < (int) $p['length']; $i++) {
                for ($j = 0; $j < (int) $p['depth']; $j++) {
                    $out[] = [$x + $i, $y + $j];
                }
            }
        } elseif ($p['kind'] === 'pier') {
            for ($j = 0; $j < (int) $p['length']; $j++) {
                $out[] = [$x, $y + $j];
            }
        } else {
            $out[] = [$x, $y];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $scene
     * @param  list<array<string, mixed>>  $design
     * @param  ?list<array<string, mixed>>  $allowed
     * @return list<array{key: string, passed: bool, message: string, params: array<string, int|string>}>
     */
    public function validate(array $scene, array $design, ?array $allowed = null): array
    {
        $problems = [];
        $taken = [];
        foreach ($design as $i => $p) {
            $kind = (string) ($p['kind'] ?? '');
            $length = $p['length'] ?? null;
            $depth = $p['depth'] ?? null;
            $lengthOk = in_array($kind, ['beam', 'pier'], true) ? is_int($length) && $length >= 1 && $length <= 4 : $length === 1;
            $depthOk = $kind === 'beam' ? is_int($depth) && $depth >= 1 && $depth <= 2 : $depth === 1;
            if (! in_array($kind, self::KINDS, true) || ! isset(self::MATERIALS[(string) ($p['material'] ?? '')]) || ! $lengthOk || ! $depthOk || ! is_int($p['x'] ?? null) || ! is_int($p['y'] ?? null)) {
                $problems[] = $this->check('part', false, 'workbench.check.part', ['n' => $i + 1]);

                continue;
            }
            if ($allowed !== null && ! $this->isAllowed($p, $allowed)) {
                $problems[] = $this->check('allowed', false, 'workbench.check.allowed', ['n' => $i + 1]);

                continue;
            }
            foreach ($this->cells($p) as [$x, $y]) {
                if ($x < 0 || $y < 0 || $x >= (int) $scene['width'] || $y >= (int) $scene['height']) {
                    $problems[] = $this->check('outside', false, 'workbench.check.outside', ['n' => $i + 1]);

                    continue 2;
                }
                if ($y < (int) ($scene['ground'][$x] ?? 0)) {
                    $problems[] = $this->check('earth', false, 'workbench.check.earth', ['n' => $i + 1]);

                    continue 2;
                }
                $k = "{$x},{$y}";
                if (isset($taken[$k])) {
                    $problems[] = $this->check('overlap', false, 'workbench.check.overlap', ['n' => $i + 1, 'other' => $taken[$k] + 1]);

                    continue 2;
                }
                $taken[$k] = $i;
            }
        }

        return $problems;
    }

    /**
     * @param  array<string, mixed>  $scene
     * @param  list<array<string, mixed>>  $design
     * @return list<bool>
     */
    public function supported(array $scene, array $design): array
    {
        $held = array_fill(0, count($design), false);
        $owner = $this->owners($design);
        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($design as $i => $p) {
                if ($held[$i]) {
                    continue;
                }
                foreach ($this->cells($p) as [$x, $y]) {
                    $ok = $y === (int) ($scene['ground'][$x] ?? 0);
                    $below = $owner["{$x},".($y - 1)] ?? null;
                    $ok = $ok || ($below !== null && $below !== $i && $held[$below]);
                    if (! $ok && $p['kind'] === 'brace') {
                        foreach ([$x - 1, $x + 1] as $sx) {
                            $side = $owner["{$sx},{$y}"] ?? null;
                            if (($side !== null && $held[$side] && $design[$side]['kind'] === 'pier') || $y < (int) ($scene['ground'][$sx] ?? 0)) {
                                $ok = true;
                            }
                        }
                    }
                    if ($ok) {
                        $held[$i] = true;
                        $changed = true;
                        break;
                    }
                }
            }
        }

        return $held;
    }

    /**
     * @param  array<string, mixed>  $scene
     * @return ?array{from: int, to: int}
     */
    public function gap(array $scene): ?array
    {
        $road = (int) ($scene['road'] ?? 0);
        $from = -1;
        $to = -1;
        foreach ((array) $scene['ground'] as $x => $g) {
            if ((int) $g < $road) {
                if ($from < 0) {
                    $from = (int) $x;
                }
                $to = (int) $x;
            }
        }

        return $from < 0 ? null : ['from' => $from, 'to' => $to];
    }

    /**
     * @param  array<string, mixed>  $scene
     * @param  list<array<string, mixed>>  $design
     * @param  list<array<string, mixed>>  $tests
     * @param  ?list<array<string, mixed>>  $allowed
     * @return array{passed: bool, checks: list<array{key: string, passed: bool, message: string, params: array<string, int|string>}>, stats: array{parts: int, cost: int, height: int, spans: list<array{from: int, to: int, carries: int|float}>}}
     */
    public function run(array $scene, array $design, array $tests, ?array $allowed = null): array
    {
        $invalid = $this->validate($scene, $design, $allowed);
        $cost = 0;
        $height = 0;
        // Stats count every well-formed part, even in a design that cannot be placed (as the client does).
        foreach ($design as $p) {
            if (in_array($p['kind'] ?? null, self::KINDS, true) && isset(self::MATERIALS[(string) ($p['material'] ?? '')]) && is_int($p['length'] ?? null) && is_int($p['depth'] ?? null) && is_int($p['x'] ?? null) && is_int($p['y'] ?? null)
                && $p['length'] >= 1 && $p['length'] <= 4 && $p['depth'] >= 1 && $p['depth'] <= 2) {
                foreach ($this->cells($p) as [, $y]) {
                    $cost += self::MATERIALS[(string) $p['material']]['cost'];
                    $height = max($height, $y + 1);
                }
            }
        }
        $stats = ['parts' => count($design), 'cost' => $cost, 'height' => $height, 'spans' => []];
        if ($invalid !== []) {
            return ['passed' => false, 'checks' => $invalid, 'stats' => $stats];
        }

        $checks = [];
        $held = $this->supported($scene, $design);
        $floating = count(array_filter($held, fn (bool $h): bool => ! $h));
        if ($floating > 0) {
            $checks[] = $this->check('supported', false, 'workbench.check.floating', ['n' => $floating]);
        } elseif ($design !== []) {
            $checks[] = $this->check('supported', true, 'workbench.check.supported', []);
        }

        $road = (int) ($scene['road'] ?? 0);
        $owner = $this->owners($design);
        $deckAt = function (int $x) use ($design, $held, $road): bool {
            foreach ($design as $i => $p) {
                if ($p['kind'] === 'beam' && $held[$i] && (int) $p['y'] === $road && $x >= (int) $p['x'] && $x < (int) $p['x'] + (int) $p['length']) {
                    return true;
                }
            }

            return false;
        };

        foreach ($tests as $t) {
            $key = (string) ($t['key'] ?? '');
            if ($key === 'reach') {
                $g = $this->gap($scene);
                $missing = 0;
                if ($g !== null) {
                    for ($x = $g['from']; $x <= $g['to']; $x++) {
                        $missing += $deckAt($x) ? 0 : 1;
                    }
                }
                $checks[] = $missing === 0 ? $this->check('reach', true, 'workbench.check.reach', []) : $this->check('reach', false, 'workbench.check.reach.gap', ['n' => $missing]);
            }
            if ($key === 'load') {
                $g = $this->gap($scene);
                if ($g === null) {
                    continue;
                }
                $load = (int) ($t['load'] ?? 0);
                $partUnder = function (int $x, string $want) use ($owner, $held, $design, $road): bool {
                    $b = $owner["{$x},".($road - 1)] ?? null;

                    return $b !== null && $held[$b] && ($want === 'brace' ? $design[$b]['kind'] === 'brace' : $design[$b]['kind'] !== 'brace');
                };
                $points = [];
                for ($x = $g['from'] - 1; $x <= $g['to'] + 1; $x++) {
                    if ((int) ($scene['ground'][$x] ?? 0) >= $road || $partUnder($x, 'support')) {
                        $points[] = $x;
                    }
                }
                $worst = null;
                for ($k = 0; $k + 1 < count($points); $k++) {
                    [$s1, $s2] = [$points[$k], $points[$k + 1]];
                    if ($s2 - $s1 < 2) {
                        continue;
                    }
                    $span = max(1, $s2 - $s1 - ($partUnder($s1 + 1, 'brace') ? 1 : 0) - ($partUnder($s2 - 1, 'brace') ? 1 : 0));
                    $best = null;
                    foreach ($design as $i => $p) {
                        if ($p['kind'] === 'beam' && $held[$i] && (int) $p['y'] === $road && (int) $p['x'] <= $s1 && (int) $p['x'] + (int) $p['length'] - 1 >= $s2) {
                            $m = self::MATERIALS[(string) $p['material']]['strength'];
                            $c = intdiv($m * (int) $p['depth'] * (int) $p['depth'] * 10, $span) / 10;
                            $best = $best === null ? $c : max($best, $c);
                        }
                    }
                    $carries = $best ?? 0;
                    $carries = $carries == (int) $carries ? (int) $carries : $carries;
                    $s = ['from' => $s1, 'to' => $s2, 'carries' => $carries];
                    $stats['spans'][] = $s;
                    if ($carries < $load && ($worst === null || $carries < $worst['carries'])) {
                        $worst = $s;
                    }
                }
                $checks[] = match (true) {
                    $worst === null => $this->check('load', true, 'workbench.check.load', ['load' => $load]),
                    $worst['carries'] == 0 => $this->check('load', false, 'workbench.check.load.joint', ['from' => $worst['from'], 'to' => $worst['to']]),
                    default => $this->check('load', false, 'workbench.check.load.sag', ['carries' => $worst['carries'], 'load' => $load, 'from' => $worst['from'], 'to' => $worst['to']]),
                };
            }
            if ($key === 'stability') {
                $target = (int) ($t['height'] ?? 0);
                $base = [];
                $mass = 0;
                $moment = 0.0;
                foreach ($design as $i => $p) {
                    $cells = $this->cells($p);
                    $onGround = false;
                    foreach ($cells as [$x, $y]) {
                        $onGround = $onGround || $y === (int) ($scene['ground'][$x] ?? 0);
                        $w = self::MATERIALS[(string) $p['material']]['weight'];
                        $mass += $w;
                        $moment += $w * ($x + 0.5);
                    }
                    if ($held[$i] && $onGround) {
                        foreach ($cells as [$x]) {
                            $base[] = $x;
                        }
                    }
                }
                $com = $mass > 0 ? $moment / $mass : 0;
                $over = $base !== [] && $com >= min($base) && $com <= max($base) + 1;
                $checks[] = $over ? $this->check('balance', true, 'workbench.check.balance', []) : $this->check('balance', false, 'workbench.check.topple', []);
                $checks[] = $height >= $target ? $this->check('height', true, 'workbench.check.height', ['height' => $target]) : $this->check('height', false, 'workbench.check.height.short', ['height' => $height, 'target' => $target]);
            }
            if ($key === 'limit') {
                if (isset($t['parts'])) {
                    $max = (int) $t['parts'];
                    $checks[] = count($design) <= $max ? $this->check('parts', true, 'workbench.check.parts', ['n' => count($design), 'max' => $max]) : $this->check('parts', false, 'workbench.check.parts.over', ['n' => count($design), 'max' => $max]);
                }
                if (isset($t['budget'])) {
                    $budget = (int) $t['budget'];
                    $checks[] = $cost <= $budget ? $this->check('budget', true, 'workbench.check.budget', ['cost' => $cost, 'budget' => $budget]) : $this->check('budget', false, 'workbench.check.budget.over', ['cost' => $cost, 'budget' => $budget]);
                }
            }
        }
        $passed = $design !== [];
        foreach ($checks as $c) {
            $passed = $passed && $c['passed'];
        }

        return ['passed' => $passed, 'checks' => $checks, 'stats' => $stats];
    }

    /**
     * @param  array<string, mixed>  $p
     * @param  list<array<string, mixed>>  $allowed
     */
    private function isAllowed(array $p, array $allowed): bool
    {
        foreach ($allowed as $a) {
            if (($a['kind'] ?? null) === $p['kind'] && in_array($p['material'], (array) ($a['materials'] ?? []), true)
                && (! isset($a['lengths']) || in_array($p['length'], (array) $a['lengths'], true))
                && (! isset($a['depths']) || in_array($p['depth'], (array) $a['depths'], true))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $design
     * @return array<string, int>
     */
    private function owners(array $design): array
    {
        $owner = [];
        foreach ($design as $i => $p) {
            foreach ($this->cells($p) as [$x, $y]) {
                $owner["{$x},{$y}"] = $i;
            }
        }

        return $owner;
    }

    /**
     * @param  array<string, int|string>  $params
     * @return array{key: string, passed: bool, message: string, params: array<string, int|string>}
     */
    private function check(string $key, bool $passed, string $message, array $params): array
    {
        return ['key' => $key, 'passed' => $passed, 'message' => $message, 'params' => $params];
    }
}
