<?php

declare(strict_types=1);

namespace App\Domain\Workbench\Code;

/**
 * Marks a code-lab challenge (Sprint 19A): runs the program in every robot
 * world (or once for output challenges) and applies the challenge's checks.
 * Mirrors checkCode() in packages/core/src/code.ts.
 */
final class CodeEngine
{
    /**
     * @param  array<string, mixed>  $scene  {kind: robot|output, worlds?: list<world>}
     * @param  list<array<string, mixed>>  $tests
     * @return array{passed: bool, checks: list<array{key: string, passed: bool, message: string}>, stats: array{lines: int, steps: int}, runs: list<array<string, mixed>>}
     */
    public function check(array $scene, string $src, array $tests): array
    {
        $worlds = ($scene['kind'] ?? 'output') === 'robot' ? array_values((array) ($scene['worlds'] ?? [])) : [null];
        $runs = array_map(fn ($w): array => (new LumoraCode)->run(mb_substr($src, 0, 20000), is_array($w) ? $w : null), $worlds);
        $failed = null;
        foreach ($runs as $r) {
            if ($r['error'] !== null) {
                $failed = $r['error'];
                break;
            }
        }
        $checks = [['key' => 'runs', 'passed' => $failed === null, 'message' => $failed !== null ? "Line {$failed['line']}: {$failed['message']}" : 'Your program runs.']];
        foreach ($tests as $t) {
            switch ($t['key'] ?? '') {
                case 'goal':
                    $ok = true;
                    foreach ($runs as $i => $r) {
                        $g = $worlds[$i]['goal'] ?? null;
                        $ok = $ok && $r['error'] === null && $r['robot'] !== null && is_array($g) && $r['robot']['x'] === (int) $g['x'] && $r['robot']['y'] === (int) $g['y'];
                    }
                    $checks[] = ['key' => 'goal', 'passed' => $ok, 'message' => $ok ? (count($worlds) > 1 ? 'The robot reaches the goal in all '.count($worlds).' worlds.' : 'The robot reaches the goal.') : 'The robot hasn’t reached the goal (★) yet.'];
                    break;
                case 'painted':
                    $cells = (array) ($t['cells'] ?? []);
                    $ok = true;
                    foreach ($runs as $r) {
                        foreach ($cells as $c) {
                            $ok = $ok && $r['error'] === null && isset($r['painted'][$c[0].','.$c[1]]);
                        }
                    }
                    $checks[] = ['key' => 'painted', 'passed' => $ok, 'message' => $ok ? 'Every marked square is painted.' : 'Paint all '.count($cells).' marked squares.'];
                    break;
                case 'output':
                    $want = array_map(fn ($l): string => trim((string) $l), (array) ($t['lines'] ?? []));
                    $got = array_map(fn ($l): string => trim((string) $l), $runs[0]['output'] ?? []);
                    $ok = $runs[0]['error'] === null && $got === $want;
                    $checks[] = ['key' => 'output', 'passed' => $ok, 'message' => $ok ? 'The output is exactly right.' : 'Expected: '.implode(' / ', array_map('strval', (array) ($t['lines'] ?? [])))];
                    break;
                case 'uses':
                    $what = (string) ($t['what'] ?? 'loop');
                    $ok = false;
                    foreach ($runs as $r) {
                        $ok = $ok || (bool) ($r['uses'][$what] ?? false);
                    }
                    $word = ['loop' => 'a loop (repeat or while)', 'if' => 'an if', 'function' => 'a function', 'variable' => 'a variable (let)'][$what] ?? $what;
                    $checks[] = ['key' => 'uses_'.$what, 'passed' => $ok, 'message' => $ok ? "You used {$word}." : "Use {$word}."];
                    break;
                case 'max_lines':
                    $n = (int) ($runs[0]['lines'] ?? 0);
                    $max = (int) ($t['lines'] ?? 0);
                    $checks[] = ['key' => 'max_lines', 'passed' => $n <= $max, 'message' => $n <= $max ? "{$n} lines: neat." : "{$n} lines. Can you do it in {$max} or fewer?"];
                    break;
            }
        }
        $passed = true;
        foreach ($checks as $c) {
            $passed = $passed && $c['passed'];
        }

        return ['passed' => $passed, 'checks' => $checks, 'stats' => ['lines' => (int) ($runs[0]['lines'] ?? 0), 'steps' => (int) array_sum(array_column($runs, 'steps'))], 'runs' => $runs];
    }
}
