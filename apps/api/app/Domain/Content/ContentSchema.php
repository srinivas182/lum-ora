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
    public const INTERACTIONS = ['multiple_choice', 'numeric'];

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
                $interaction = $body['interaction'] ?? null;
                if (! in_array($interaction, self::INTERACTIONS, true)) {
                    $e[] = '“interaction” must be multiple_choice or numeric.';
                }
                if ($interaction === 'multiple_choice') {
                    $options = $body['options'] ?? null;
                    $ids = [];
                    if (! is_array($options) || count($options) < 2 || count($options) > 5) {
                        $e[] = 'A multiple-choice question needs 2–5 options.';
                    } else {
                        foreach ($options as $o) {
                            if (! is_array($o) || ! $this->string($o['id'] ?? null, 1, 4) || ! $this->string($o['text'] ?? null, 1, 200)) {
                                $e[] = 'Each option needs an id and text.';
                                break;
                            }
                            $ids[] = $o['id'];
                        }
                        if (count(array_unique($ids)) !== count($ids)) {
                            $e[] = 'Option ids must be different.';
                        }
                        $texts = array_map(fn ($o): string => is_array($o) ? mb_strtolower(trim((string) ($o['text'] ?? ''))) : '', $options);
                        if (count(array_unique($texts)) !== count($texts)) {
                            $e[] = 'Two options say the same thing.';
                        }
                    }
                    if (! in_array($body['correct'] ?? null, $ids, true)) {
                        $e[] = '“correct” must be one of the option ids.';
                    }
                }
                if ($interaction === 'numeric') {
                    $answer = $body['answer'] ?? null;
                    if (! is_numeric($answer) && ! $this->string($answer, 1, 40)) {
                        $e[] = 'A numeric question needs an “answer”.';
                    }
                    if (isset($body['tolerance']) && (! is_numeric($body['tolerance']) || $body['tolerance'] < 0)) {
                        $e[] = '“tolerance” must be zero or more.';
                    }
                }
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
