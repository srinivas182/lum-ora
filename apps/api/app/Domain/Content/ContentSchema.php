<?php

declare(strict_types=1);

namespace App\Domain\Content;

/**
 * Body schemas per content type (S3-9, check "schema"). Version 1.
 *
 * explanation:    {title, paragraphs[1–6], key_terms[{term, meaning}], read_aloud, diagram_svg?}
 * worked_example: {problem, steps[{text, read_aloud?}] (2–8), answer, check_expression?}
 * practice_item:  {stem, interaction: multiple_choice|numeric, options[{id, text}] (2–5) + correct,
 *                  or answer (+ tolerance), check_expression?, solution[] (1–6 steps),
 *                  misconceptions{optionId: tag}?, skills[]?, read_aloud?}
 */
final class ContentSchema
{
    /**
     * @param  array<mixed>  $body
     * @return list<string> problems; empty means valid
     */
    public function validate(string $type, array $body): array
    {
        $e = [];
        $str = fn (string $key, int $min, int $max) => $this->string($body[$key] ?? null, $min, $max) ? null : "“{$key}” must be text of {$min}–{$max} characters.";

        switch ($type) {
            case 'explanation':
                $e[] = $str('title', 3, 120);
                $e[] = $str('read_aloud', 10, 3000);
                $paras = $body['paragraphs'] ?? null;
                if (! is_array($paras) || count($paras) < 1 || count($paras) > 6 || ! $this->allStrings($paras, 5, 800)) {
                    $e[] = '“paragraphs” must be 1–6 short paragraphs.';
                }
                $terms = $body['key_terms'] ?? [];
                if (! is_array($terms) || count($terms) > 8) {
                    $e[] = '“key_terms” must be a list of up to 8 terms.';
                } else {
                    foreach ($terms as $t) {
                        if (! is_array($t) || ! $this->string($t['term'] ?? null, 1, 60) || ! $this->string($t['meaning'] ?? null, 3, 300)) {
                            $e[] = 'Each key term needs a term and a meaning.';
                            break;
                        }
                    }
                }
                if (isset($body['diagram_svg'])) {
                    $e[] = $this->svgProblem($body['diagram_svg']);
                }
                break;

            case 'worked_example':
                $e[] = $str('problem', 5, 600);
                $e[] = $this->string($body['answer'] ?? null, 1, 200) || is_numeric($body['answer'] ?? null) ? null : '“answer” is required.';
                $steps = $body['steps'] ?? null;
                if (! is_array($steps) || count($steps) < 2 || count($steps) > 8) {
                    $e[] = '“steps” must have 2–8 steps.';
                } else {
                    foreach ($steps as $s) {
                        if (! is_array($s) || ! $this->string($s['text'] ?? null, 2, 500)) {
                            $e[] = 'Each step needs its text.';
                            break;
                        }
                    }
                }
                break;

            case 'practice_item':
                $e[] = $str('stem', 5, 600);
                $e = [...$e, ...$this->interaction($body)];
                $solution = $body['solution'] ?? null;
                if (! is_array($solution) || count($solution) < 1 || count($solution) > 6 || ! $this->allStrings($solution, 2, 500)) {
                    $e[] = '“solution” must be 1–6 short steps.';
                }
                break;

            default:
                $e[] = "Unknown content type “{$type}”.";
        }

        foreach (['check_expression', 'read_aloud'] as $optional) {
            if (isset($body[$optional]) && ! $this->string($body[$optional], 1, $optional === 'read_aloud' ? 3000 : 200)) {
                $e[] = "“{$optional}” must be text.";
            }
        }

        return array_values(array_filter($e));
    }

    /**
     * The question format's own fields (Sprint 4B; mirrors packages/core/src/interactions.ts).
     *
     * @param  array<mixed>  $body
     * @return list<string>
     */
    private function interaction(array $body): array
    {
        $e = [];
        $type = $body['interaction'] ?? null;

        switch ($type) {
            case 'multiple_choice':
                $options = $this->optionIds($body['options'] ?? null, 'options', 2, 5, $e);
                if (! in_array($body['correct'] ?? null, $options, true)) {
                    $e[] = '“correct” must be one of the option ids.';
                }
                break;
            case 'picture_choice':
                $options = $this->optionIds($body['options'] ?? null, 'options', 2, 6, $e);
                $correct = is_array($body['correct'] ?? null) ? $body['correct'] : [$body['correct'] ?? null];
                if ($correct === [] || array_diff($correct, $options) !== []) {
                    $e[] = '“correct” must be option ids.';
                }
                foreach ((array) ($body['options'] ?? []) as $o) {
                    if (is_array($o) && isset($o['image_svg']) && ($problem = $this->svgProblem($o['image_svg'])) !== null) {
                        $e[] = $problem;
                        break;
                    }
                }
                break;
            case 'numeric':
                $answer = $body['answer'] ?? null;
                if (! is_numeric($answer) && ! $this->string($answer, 1, 40)) {
                    $e[] = 'A numeric question needs an “answer”.';
                }
                if (isset($body['tolerance']) && (! is_numeric($body['tolerance']) || $body['tolerance'] < 0)) {
                    $e[] = '“tolerance” must be zero or more.';
                }
                break;
            case 'drag_drop':
                $items = $this->optionIds($body['items'] ?? null, 'items', 2, 8, $e);
                if (($body['mode'] ?? null) === 'order') {
                    $order = is_array($body['correct_order'] ?? null) ? $body['correct_order'] : [];
                    $sortedOrder = $order;
                    $sortedItems = $items;
                    sort($sortedOrder);
                    sort($sortedItems);
                    if ($sortedOrder !== $sortedItems) {
                        $e[] = '“correct_order” must list every item once.';
                    }
                } elseif (($body['mode'] ?? null) === 'sort') {
                    $buckets = $this->optionIds($body['buckets'] ?? null, 'buckets', 2, 4, $e, 'label');
                    $correct = is_array($body['correct'] ?? null) ? $body['correct'] : [];
                    $keys = array_keys($correct);
                    sort($keys);
                    $sortedItems = $items;
                    sort($sortedItems);
                    if ($keys !== $sortedItems || array_diff(array_values($correct), $buckets) !== []) {
                        $e[] = '“correct” must put every item in a bucket.';
                    }
                } else {
                    $e[] = '“mode” must be order or sort.';
                }
                break;
            case 'match':
                $left = $this->optionIds($body['left'] ?? null, 'left', 2, 6, $e);
                $right = $this->optionIds($body['right'] ?? null, 'right', 2, 6, $e);
                $pairs = is_array($body['pairs'] ?? null) ? $body['pairs'] : [];
                $keys = array_keys($pairs);
                sort($keys);
                sort($left);
                if ($keys !== $left || array_diff(array_values($pairs), $right) !== [] || count(array_unique(array_values($pairs))) !== count($pairs)) {
                    $e[] = '“pairs” must match every left item to a different right item.';
                }
                break;
            case 'build':
                $parts = $this->optionIds($body['parts'] ?? null, 'parts', 2, 12, $e);
                $answer = is_array($body['answer'] ?? null) ? $body['answer'] : [];
                if ($answer === [] || array_diff($answer, $parts) !== [] || count(array_unique($answer)) !== count($answer)) {
                    $e[] = '“answer” must be a list of different part ids.';
                }
                break;
            case 'number_line':
                foreach (['min', 'max', 'step', 'answer'] as $k) {
                    if (! is_numeric($body[$k] ?? null)) {
                        $e[] = "“{$k}” must be a number.";
                    }
                }
                if ($e === [] && ((float) $body['min'] >= (float) $body['max'] || (float) $body['step'] <= 0 || (float) $body['answer'] < (float) $body['min'] || (float) $body['answer'] > (float) $body['max'] || ((float) $body['max'] - (float) $body['min']) / (float) $body['step'] > 40)) {
                    $e[] = 'The number line needs min < max, a positive step (at most 40 marks) and the answer on the line.';
                }
                break;
            case 'fraction_bars':
                $den = $body['denominator'] ?? null;
                $num = $body['answer']['numerator'] ?? null;
                $aDen = $body['answer']['denominator'] ?? null;
                if (! is_int($den) || $den < 2 || $den > 24 || ! is_int($num) || ! is_int($aDen) || $aDen < 1 || $num < 0 || $num > $aDen) {
                    $e[] = 'Fraction bars need a whole denominator (2–24) and an answer fraction no bigger than 1.';
                } elseif (abs($num * $den / $aDen - round($num * $den / $aDen)) > 1e-9) {
                    $e[] = 'The answer cannot be shaded on a bar with that many parts.';
                }
                break;
            default:
                $e[] = '“interaction” must be one of: '.implode(', ', Interactions::TYPES).'.';
        }

        return $e;
    }

    /**
     * Checks a list of {id, text} (or {id, label}) and returns the ids.
     *
     * @param  list<string>  $errors
     * @return list<string>
     */
    private function optionIds(mixed $list, string $name, int $min, int $max, array &$errors, string $textKey = 'text'): array
    {
        if (! is_array($list) || count($list) < $min || count($list) > $max) {
            $errors[] = "“{$name}” needs {$min}–{$max} entries.";

            return [];
        }
        $ids = [];
        $texts = [];
        foreach ($list as $o) {
            if (! is_array($o) || ! $this->string($o['id'] ?? null, 1, 8) || ! $this->string($o[$textKey] ?? null, 1, 200)) {
                $errors[] = "Each of “{$name}” needs an id and {$textKey}.";

                return [];
            }
            $ids[] = (string) $o['id'];
            $texts[] = mb_strtolower(trim((string) $o[$textKey]));
        }
        if (count(array_unique($ids)) !== count($ids)) {
            $errors[] = "Ids in “{$name}” must be different.";
        }
        if (in_array($name, ['options', 'left', 'right', 'items', 'buckets'], true) && count(array_unique($texts)) !== count($texts)) {
            $errors[] = 'Two options say the same thing.';
        }

        return $ids;
    }

    /** An SVG drawn by the AI is shown as an image only; it may not carry scripts, events or links. */
    private function svgProblem(mixed $svg): ?string
    {
        if (! is_string($svg) || strlen($svg) > 20000 || ! str_starts_with(ltrim($svg), '<svg')) {
            return '“diagram_svg” must be an SVG of up to 20 KB.';
        }
        if (preg_match('/<script|<foreignObject|\son[a-z]+\s*=|javascript:|(?:xlink:)?href\s*=\s*["\'](?!#)|<image|<use\b[^>]*href\s*=\s*["\']http/i', $svg) === 1) {
            return 'The diagram contains scripts, events or links.';
        }

        return null;
    }

    private function string(mixed $v, int $min, int $max): bool
    {
        return is_string($v) && mb_strlen(trim($v)) >= $min && mb_strlen($v) <= $max;
    }

    /** @param array<mixed> $list */
    private function allStrings(array $list, int $min, int $max): bool
    {
        foreach ($list as $v) {
            if (! $this->string($v, $min, $max)) {
                return false;
            }
        }

        return true;
    }
}
