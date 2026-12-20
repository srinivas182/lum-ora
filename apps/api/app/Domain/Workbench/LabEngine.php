<?php

declare(strict_types=1);

namespace App\Domain\Workbench;

/**
 * The server's copy of the virtual lab engine (Sprint 10A, S10-2): a port of
 * `packages/core/src/labs.ts`, checked against `labs.fixtures.json`. Outputs
 * are always recomputed here from the learner's inputs.
 */
final class LabEngine
{
    /** @var array<string, list<string>> */
    public const MODELS = ['pendulum' => ['length', 'mass'], 'plant' => ['light', 'water'], 'dissolve' => ['temperature', 'stirs'], 'shadow' => ['height', 'angle'], 'float' => ['mass', 'volume']];

    /**
     * @param  array<string, int|float>  $inputs
     * @return array<string, int|float>
     */
    public function run(string $model, array $inputs): array
    {
        $v = fn (string $k): float => (float) ($inputs[$k] ?? 0);

        return match ($model) {
            'pendulum' => ['period' => $this->num(round(2 * M_PI * sqrt(max(0, $v('length')) / 100 / 9.81), 2))],
            'plant' => (function () use ($v): array {
                $light = max(0, $v('light'));
                $water = max(0, $v('water'));
                $fromLight = $light / ($light + 4);
                $fromWater = max(0, 1 - (($water - 100) / 100) ** 2);

                return ['growth' => $this->num(round(12 * $fromLight * $fromWater, 1))];
            })(),
            'dissolve' => ['time' => (int) round(600 / (1 + max(0, $v('temperature')) / 20) / (1 + max(0, $v('stirs')) / 30))],
            'shadow' => ['shadow' => $this->num(round(max(0, $v('height')) / tan(min(89, max(1, $v('angle'))) * M_PI / 180), 1))],
            'float' => (function () use ($v): array {
                $density = $v('volume') > 0 ? $v('mass') / $v('volume') : 0.0;

                return ['density' => $this->num(round($density, 2)), 'floats' => $density < 1 ? 1 : 0];
            })(),
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $scene
     * @param  array<string, mixed>  $trial
     */
    public function validTrial(array $scene, array $trial): bool
    {
        $inputs = (array) ($trial['inputs'] ?? []);
        $keys = array_column((array) $scene['variables'], 'key');
        foreach (array_keys($inputs) as $k) {
            if (! in_array($k, $keys, true)) {
                return false;
            }
        }
        foreach ((array) $scene['variables'] as $var) {
            $x = $inputs[$var['key']] ?? null;
            if (! is_int($x) && ! is_float($x)) {
                return false;
            }
            if ($x < $var['min'] || $x > $var['max']) {
                return false;
            }
            $steps = ($x - $var['min']) / $var['step'];
            if (abs($steps - round($steps)) >= 1e-6) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $scene
     * @param  array<string, mixed>  $design  {trials: [{inputs}], answer: int|null}
     * @param  list<array<string, mixed>>  $tests
     * @return array{passed: bool, checks: list<array{key: string, passed: bool, message: string, params: array<string, int|string>}>, stats: array{trials: int, results: list<array<string, int|float>>}}
     */
    public function check(array $scene, array $design, array $tests): array
    {
        $checks = [];
        $all = array_values((array) ($design['trials'] ?? []));
        $trials = array_values(array_filter($all, fn ($t): bool => is_array($t) && $this->validTrial($scene, $t)));
        $unique = [];
        foreach ($trials as $t) {
            $key = implode('|', array_map(fn (array $var): string => (string) $t['inputs'][$var['key']], (array) $scene['variables']));
            $unique[$key] ??= $t;
        }
        $results = [];
        foreach ($unique as $t) {
            $results[] = $t['inputs'] + $this->run((string) $scene['model'], ((array) ($scene['fixed'] ?? [])) + $t['inputs']);
        }
        if (count($trials) !== count($all)) {
            $checks[] = $this->c('range', false, 'workbench.lab.range', []);
        }
        $answer = $design['answer'] ?? null;
        foreach ($tests as $t) {
            if (($t['key'] ?? '') === 'trials') {
                $min = (int) $t['min'];
                $checks[] = count($unique) >= $min ? $this->c('trials', true, 'workbench.lab.trials', ['n' => count($unique)]) : $this->c('trials', false, 'workbench.lab.trials.few', ['n' => count($unique), 'min' => $min]);
                if (! empty($t['one_change'])) {
                    $list = array_values($unique);
                    $fair = false;
                    for ($i = 0; $i < count($list) && ! $fair; $i++) {
                        for ($j = $i + 1; $j < count($list) && ! $fair; $j++) {
                            $diff = 0;
                            foreach ((array) $scene['variables'] as $var) {
                                $diff += $list[$i]['inputs'][$var['key']] != $list[$j]['inputs'][$var['key']] ? 1 : 0;
                            }
                            $fair = $diff === 1;
                        }
                    }
                    $checks[] = $fair ? $this->c('fair', true, 'workbench.lab.fair', []) : $this->c('fair', false, 'workbench.lab.fair.not', []);
                }
            }
            if (($t['key'] ?? '') === 'answer') {
                $checks[] = $answer === (int) $t['correct'] ? $this->c('answer', true, 'workbench.lab.answer', []) : $this->c('answer', false, $answer === null ? 'workbench.lab.answer.none' : 'workbench.lab.answer.wrong', []);
            }
        }
        $passed = $checks !== [];
        foreach ($checks as $c) {
            $passed = $passed && $c['passed'];
        }

        return ['passed' => $passed, 'checks' => $checks, 'stats' => ['trials' => count($unique), 'results' => $results]];
    }

    /** Whole numbers as ints, so results match the client's JSON exactly. */
    private function num(float $x): int|float
    {
        return $x == floor($x) ? (int) $x : $x;
    }

    /**
     * @param  array<string, int|string>  $params
     * @return array{key: string, passed: bool, message: string, params: array<string, int|string>}
     */
    private function c(string $key, bool $passed, string $message, array $params): array
    {
        return ['key' => $key, 'passed' => $passed, 'message' => $message, 'params' => $params];
    }
}
