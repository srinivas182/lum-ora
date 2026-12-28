<?php

declare(strict_types=1);

namespace App\Domain\Workbench;

/**
 * Venture builder (Sprint 23A, S23-1..3): the server's copy of
 * `packages/core/src/venture.ts`, checked against the same
 * `venture.fixtures.json`. Money is entered in rand and worked out in whole
 * cents so the browser, the app and the server get the same numbers.
 *
 * Plan: {idea{name, problem, solution}, customer{who, where, notes[{person, said}]},
 * price{cost, price, fixed, units}, pitch}. Tests: idea | customer{notes?} |
 * price{margin?, breakeven?} | pitch{min, max}.
 */
final class VentureEngine
{
    public const SECTIONS = ['idea', 'customer', 'price', 'pitch'];

    public const LIMITS = ['name' => 40, 'text' => 300, 'person' => 40, 'said' => 200, 'notes' => 6, 'pitch' => 1200, 'money' => 1_000_000, 'units' => 100_000];

    /** @return array<string, mixed> */
    public static function blank(): array
    {
        return ['idea' => ['name' => '', 'problem' => '', 'solution' => ''], 'customer' => ['who' => '', 'where' => '', 'notes' => []], 'price' => ['cost' => null, 'price' => null, 'fixed' => null, 'units' => null], 'pitch' => ''];
    }

    public static function chars(mixed $s): int
    {
        return mb_strlen(trim(is_scalar($s) ? (string) $s : ''));
    }

    public static function words(mixed $s): int
    {
        $t = trim(is_scalar($s) ? (string) $s : '');

        return $t === '' ? 0 : count(array_filter((array) preg_split('/[ \t\r\n]+/', $t), fn ($w): bool => $w !== ''));
    }

    /**
     * Keeps only the known fields, trimmed to the limits (the stored plan).
     *
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    public function clean(array $plan): array
    {
        $s = fn (mixed $v, int $max): string => mb_substr(is_scalar($v) ? (string) $v : '', 0, $max);
        $n = fn (mixed $v): int|float|null => (is_int($v) || is_float($v)) && ! is_nan((float) $v) ? $v : null;
        $notes = [];
        foreach (array_slice(array_values((array) data_get($plan, 'customer.notes', [])), 0, self::LIMITS['notes']) as $note) {
            $notes[] = ['person' => $s(data_get($note, 'person'), self::LIMITS['person']), 'said' => $s(data_get($note, 'said'), self::LIMITS['said'])];
        }

        return [
            'idea' => ['name' => $s(data_get($plan, 'idea.name'), self::LIMITS['name']), 'problem' => $s(data_get($plan, 'idea.problem'), self::LIMITS['text']), 'solution' => $s(data_get($plan, 'idea.solution'), self::LIMITS['text'])],
            'customer' => ['who' => $s(data_get($plan, 'customer.who'), self::LIMITS['text']), 'where' => $s(data_get($plan, 'customer.where'), self::LIMITS['text']), 'notes' => $notes],
            'price' => ['cost' => $n(data_get($plan, 'price.cost')), 'price' => $n(data_get($plan, 'price.price')), 'fixed' => $n(data_get($plan, 'price.fixed')), 'units' => $n(data_get($plan, 'price.units'))],
            'pitch' => $s($plan['pitch'] ?? '', self::LIMITS['pitch']),
        ];
    }

    /**
     * Every piece of free text in a plan, for safety screening.
     *
     * @param  array<string, mixed>  $plan
     * @return list<string>
     */
    public function texts(array $plan): array
    {
        $out = [data_get($plan, 'idea.name'), data_get($plan, 'idea.problem'), data_get($plan, 'idea.solution'), data_get($plan, 'customer.who'), data_get($plan, 'customer.where'), $plan['pitch'] ?? ''];
        foreach ((array) data_get($plan, 'customer.notes', []) as $note) {
            $out[] = data_get($note, 'person');
            $out[] = data_get($note, 'said');
        }

        return array_values(array_filter(array_map(fn ($t): string => is_scalar($t) ? (string) $t : '', $out), fn (string $t): bool => trim($t) !== ''));
    }

    private static function cents(mixed $v): ?int
    {
        return (is_int($v) || is_float($v)) && is_finite((float) $v) && $v >= 0 && $v <= self::LIMITS['money'] ? (int) round($v * 100) : null;
    }

    private static function count(mixed $v): ?int
    {
        return (is_int($v) || (is_float($v) && floor($v) === $v)) && $v >= 0 && $v <= self::LIMITS['units'] ? (int) $v : null;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array{profit_cents: ?int, margin: ?int, breakeven: ?int, monthly_cents: ?int, words: int, notes: int}
     */
    public function numbers(array $plan): array
    {
        $cost = self::cents(data_get($plan, 'price.cost'));
        $price = self::cents(data_get($plan, 'price.price'));
        $fixed = self::cents(data_get($plan, 'price.fixed')) ?? 0;
        $units = self::count(data_get($plan, 'price.units'));
        $profit = $cost !== null && $price !== null ? $price - $cost : null;
        $margin = $profit !== null && $price > 0 ? intdiv($profit * 100, $price) : null;
        $breakeven = $profit !== null && $profit > 0 ? ($fixed === 0 ? 0 : (int) ceil($fixed / $profit)) : null;
        $monthly = $profit !== null && $units !== null ? $units * $profit - $fixed : null;
        $notes = count(array_filter((array) data_get($plan, 'customer.notes', []), fn ($n): bool => self::chars(data_get($n, 'person')) >= 1 && self::chars(data_get($n, 'said')) >= 10));

        return ['profit_cents' => $profit, 'margin' => $margin, 'breakeven' => $breakeven, 'monthly_cents' => $monthly, 'words' => self::words($plan['pitch'] ?? ''), 'notes' => $notes];
    }

    /**
     * @param  array<string, mixed>  $scene
     * @param  array<string, mixed>  $plan
     * @param  list<array<string, mixed>>  $tests
     * @return array{passed: bool, checks: list<array{key: string, passed: bool, message: string, params: array<string, int|string>}>, stats: array{profit_cents: ?int, margin: ?int, breakeven: ?int, monthly_cents: ?int, words: int, notes: int}}
     */
    public function check(array $scene, array $plan, array $tests): array
    {
        $stats = $this->numbers($plan);
        $checks = [];
        foreach ($tests as $t) {
            $key = (string) ($t['key'] ?? '');
            if ($key === 'idea') {
                $missing = null;
                foreach ([['name', 2], ['problem', 15], ['solution', 15]] as [$part, $min]) {
                    if (self::chars(data_get($plan, "idea.{$part}")) < $min) {
                        $missing = [$part, $min];
                        break;
                    }
                }
                $checks[] = $missing !== null ? $this->c('idea', false, 'venture.check.idea.missing', ['part' => $missing[0], 'min' => $missing[1]]) : $this->c('idea', true, 'venture.check.idea');
            }
            if ($key === 'customer') {
                $need = (int) ($t['notes'] ?? 0);
                $checks[] = self::chars(data_get($plan, 'customer.who')) < 10 ? $this->c('customer', false, 'venture.check.customer.who') : $this->c('customer', true, 'venture.check.customer');
                if ($need > 0) {
                    $checks[] = $stats['notes'] >= $need ? $this->c('notes', true, 'venture.check.notes', ['n' => $stats['notes']]) : $this->c('notes', false, 'venture.check.notes.short', ['n' => $stats['notes'], 'need' => $need]);
                }
            }
            if ($key === 'price') {
                $breakeven = (bool) ($t['breakeven'] ?? false);
                $fixedRaw = data_get($plan, 'price.fixed');
                if (self::cents(data_get($plan, 'price.cost')) === null || self::cents(data_get($plan, 'price.price')) === null
                    || ($breakeven && (self::count(data_get($plan, 'price.units')) === null || ($fixedRaw !== null && self::cents($fixedRaw) === null)))) {
                    $checks[] = $this->c('price', false, 'venture.check.numbers');

                    continue;
                }
                $profit = $stats['profit_cents'] ?? 0;
                $checks[] = $profit > 0 ? $this->c('price', true, 'venture.check.price', ['profit' => $profit]) : $this->c('price', false, 'venture.check.price.loss', ['profit' => $profit]);
                if (isset($t['margin'])) {
                    $m = $stats['margin'] ?? 0;
                    $target = (int) $t['margin'];
                    $checks[] = $m >= $target ? $this->c('margin', true, 'venture.check.margin', ['margin' => $m, 'target' => $target]) : $this->c('margin', false, 'venture.check.margin.low', ['margin' => $m, 'target' => $target]);
                }
                if ($breakeven) {
                    $units = self::count(data_get($plan, 'price.units')) ?? 0;
                    $checks[] = match (true) {
                        $stats['breakeven'] === null => $this->c('breakeven', false, 'venture.check.breakeven.never'),
                        $stats['breakeven'] <= $units => $this->c('breakeven', true, 'venture.check.breakeven', ['breakeven' => $stats['breakeven'], 'units' => $units]),
                        default => $this->c('breakeven', false, 'venture.check.breakeven.over', ['breakeven' => $stats['breakeven'], 'units' => $units]),
                    };
                }
            }
            if ($key === 'pitch') {
                $n = $stats['words'];
                $min = (int) ($t['min'] ?? 0);
                $max = (int) ($t['max'] ?? PHP_INT_MAX);
                $checks[] = $n < $min ? $this->c('pitch', false, 'venture.check.pitch.short', ['n' => $n, 'min' => $min])
                    : ($n > $max ? $this->c('pitch', false, 'venture.check.pitch.long', ['n' => $n, 'max' => $max]) : $this->c('pitch', true, 'venture.check.pitch', ['n' => $n]));
            }
        }
        $passed = $checks !== [];
        foreach ($checks as $c) {
            $passed = $passed && $c['passed'];
        }

        return ['passed' => $passed, 'checks' => $checks, 'stats' => $stats];
    }

    /**
     * @param  array<string, int|string>  $params
     * @return array{key: string, passed: bool, message: string, params: array<string, int|string>}
     */
    private function c(string $key, bool $passed, string $message, array $params = []): array
    {
        return ['key' => $key, 'passed' => $passed, 'message' => $message, 'params' => $params];
    }
}
