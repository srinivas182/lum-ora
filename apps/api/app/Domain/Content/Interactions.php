<?php

declare(strict_types=1);

namespace App\Domain\Content;

/**
 * Server marking for every question format (Sprint 4B). Mirrors
 * packages/core/src/interactions.ts exactly; both run
 * packages/core/src/interactions.fixtures.json in their tests. The server
 * always re-marks what a client submits.
 */
final class Interactions
{
    public const TYPES = ['multiple_choice', 'numeric', 'picture_choice', 'drag_drop', 'match', 'build', 'number_line', 'fraction_bars'];

    private const HIDDEN = ['correct', 'answer', 'correct_order', 'pairs', 'accept', 'tolerance', 'check_expression', 'solution', 'misconceptions', 'skills'];

    public function __construct(private readonly MathsVerifier $maths) {}

    /**
     * @param  array<string, mixed>  $body
     * @return array{correct: bool, partial: float, misconception?: string}
     */
    public function mark(array $body, mixed $response): array
    {
        $m = is_array($body['misconceptions'] ?? null) ? $body['misconceptions'] : [];
        $wrong = function (mixed $misconception = null): array {
            return is_string($misconception) && $misconception !== '' ? ['correct' => false, 'partial' => 0.0, 'misconception' => $misconception] : ['correct' => false, 'partial' => 0.0];
        };
        $right = ['correct' => true, 'partial' => 1.0];
        if (! is_array($response)) {
            return $wrong();
        }

        switch ($body['interaction'] ?? null) {
            case 'multiple_choice':
                $choice = $response['choice'] ?? null;

                return $choice === ($body['correct'] ?? null) ? $right : $wrong(is_string($choice) ? ($m[$choice] ?? null) : null);

            case 'picture_choice':
                $want = is_array($body['correct'] ?? null) ? $this->strings($body['correct']) : [(string) ($body['correct'] ?? '')];
                sort($want);
                $got = isset($response['choices']) && is_array($response['choices']) ? array_values(array_unique($this->strings($response['choices']))) : (isset($response['choice']) ? [(string) $response['choice']] : []);
                sort($got);
                if ($want === $got) {
                    return $right;
                }
                $hits = count(array_intersect($got, $want));
                $extra = count($got) - $hits;
                $firstWrong = array_values(array_diff($got, $want))[0] ?? null;
                $out = ['correct' => false, 'partial' => max(0.0, ($hits - $extra) / max(1, count($want)))];
                if ($firstWrong !== null && isset($m[$firstWrong]) && is_string($m[$firstWrong])) {
                    $out['misconception'] = $m[$firstWrong];
                }

                return $out;

            case 'numeric':
                $value = $response['value'] ?? null;
                if ($value === null || $value === '' || is_array($value)) {
                    return $wrong();
                }
                $given = $this->maths->parseAnswer(is_numeric($value) && ! is_string($value) ? (float) $value : (string) $value);
                $keyRaw = $body['answer'] ?? '';
                $key = $this->maths->parseAnswer(is_int($keyRaw) || is_float($keyRaw) ? (float) $keyRaw : (string) $keyRaw);
                if ($given !== null && $key !== null) {
                    return $this->maths->equal($given, $key, (float) ($body['tolerance'] ?? 0)) ? $right : $wrong($m['numeric'] ?? null);
                }

                return mb_strtolower(trim((string) $value)) === mb_strtolower(trim((string) $keyRaw)) ? $right : $wrong();

            case 'drag_drop':
                if (($body['mode'] ?? null) === 'order') {
                    $want = $this->strings($body['correct_order'] ?? []);
                    $order = $this->strings($response['order'] ?? []);
                    if ($order === $want) {
                        return $right;
                    }
                    if ($order === array_reverse($want) && isset($m['reversed'])) {
                        return $wrong($m['reversed']);
                    }

                    return ['correct' => false, 'partial' => $this->inPlace($want, $order)];
                }
                $correct = is_array($body['correct'] ?? null) ? $body['correct'] : [];
                $placement = is_array($response['placement'] ?? null) ? $response['placement'] : [];

                return $this->pairs($correct, $placement);

            case 'match':
                return $this->pairs(is_array($body['pairs'] ?? null) ? $body['pairs'] : [], is_array($response['pairs'] ?? null) ? $response['pairs'] : []);

            case 'build':
                $answer = $this->strings($body['answer'] ?? []);
                $accepted = [$answer, ...array_map(fn ($a): array => $this->strings($a), is_array($body['accept'] ?? null) ? $body['accept'] : [])];
                $parts = $this->strings($response['parts'] ?? []);
                $texts = [];
                foreach ((array) ($body['parts'] ?? []) as $p) {
                    if (is_array($p)) {
                        $texts[(string) ($p['id'] ?? '')] = (string) ($p['text'] ?? '');
                    }
                }
                $text = fn (array $ids): string => implode('', array_map(fn (string $id): string => $texts[$id] ?? '', $ids));
                foreach ($accepted as $a) {
                    if ($a === $parts || $text($a) === $text($parts)) {
                        return $right;
                    }
                }

                return ['correct' => false, 'partial' => $this->inPlace($answer, $parts)];

            case 'number_line':
                $position = $response['position'] ?? null;
                if (! is_numeric($position)) {
                    return $wrong();
                }
                $tolerance = isset($body['tolerance']) ? (float) $body['tolerance'] : (float) ($body['step'] ?? 0) / 2;

                return $this->maths->equal((float) $position, (float) ($body['answer'] ?? 0), $tolerance) ? $right : $wrong($m['number_line'] ?? null);

            case 'fraction_bars':
                $shaded = $response['shaded'] ?? null;
                $den = (int) ($body['denominator'] ?? 0);
                $aNum = (int) ($body['answer']['numerator'] ?? 0);
                $aDen = (int) ($body['answer']['denominator'] ?? 0);
                if (! is_numeric($shaded) || $den <= 0 || $aDen <= 0) {
                    return $wrong();
                }
                $want = $aNum / $aDen;
                $got = (float) $shaded / $den;
                if ($this->maths->equal($got, $want, 1e-9)) {
                    return $right;
                }

                return $wrong($this->maths->equal($got, 1 - $want, 1e-9) ? ($m['complement'] ?? null) : ($m['fraction'] ?? null));
        }

        return $wrong();
    }

    /**
     * The question as a learner receives it: no answers, solutions or
     * misconceptions; order and match items shuffled the same way every time.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function forLearner(array $body, string $seed): array
    {
        $out = array_diff_key($body, array_flip(self::HIDDEN));
        if (($body['interaction'] ?? null) === 'picture_choice') {
            $out['multiple'] = is_array($body['correct'] ?? null) && count($body['correct']) > 1;
        }
        if (($body['interaction'] ?? null) === 'drag_drop' && ($body['mode'] ?? null) === 'order' && is_array($body['items'] ?? null)) {
            $out['items'] = $this->shuffle($body['items'], $seed, $this->strings($body['correct_order'] ?? []));
        }
        if (($body['interaction'] ?? null) === 'match' && is_array($body['right'] ?? null)) {
            $out['right'] = $this->shuffle($body['right'], $seed, $this->strings($body['pairs'] ?? []));
        }
        if (($body['interaction'] ?? null) === 'build' && is_array($body['parts'] ?? null)) {
            $out['parts'] = $this->shuffle($body['parts'], $seed, $this->strings($body['answer'] ?? []));
        }

        return $out;
    }

    /**
     * @param  array<mixed>  $items
     * @param  list<string>  $answerOrder
     * @return list<mixed>
     */
    private function shuffle(array $items, string $seed, array $answerOrder): array
    {
        $items = array_values($items);
        if (count($items) < 2) {
            return $items;
        }
        mt_srand(crc32($seed));
        for ($attempt = 0; $attempt < 5; $attempt++) {
            shuffle($items);
            $ids = array_map(fn ($i): string => is_array($i) ? (string) ($i['id'] ?? '') : '', $items);
            // Never show the answer already in place.
            if (array_slice($ids, 0, count($answerOrder)) !== $answerOrder) {
                break;
            }
        }
        mt_srand();

        return $items;
    }

    /**
     * @param  array<mixed>  $want
     * @param  array<mixed>  $got
     * @return array{correct: bool, partial: float}
     */
    private function pairs(array $want, array $got): array
    {
        $right = 0;
        foreach ($want as $k => $v) {
            if (isset($got[$k]) && (string) $got[$k] === (string) $v) {
                $right++;
            }
        }

        return $right === count($want) && $want !== [] ? ['correct' => true, 'partial' => 1.0] : ['correct' => false, 'partial' => $want === [] ? 0.0 : $right / count($want)];
    }

    /**
     * @param  list<string>  $want
     * @param  list<string>  $got
     */
    private function inPlace(array $want, array $got): float
    {
        $n = 0;
        foreach ($want as $i => $id) {
            if (($got[$i] ?? null) === $id) {
                $n++;
            }
        }

        return $want === [] ? 0.0 : $n / count($want);
    }

    /**
     * @return list<string>
     */
    private function strings(mixed $list): array
    {
        return is_array($list) ? array_values(array_map(fn ($v): string => is_scalar($v) ? (string) $v : '', $list)) : [];
    }
}
