<?php

declare(strict_types=1);

namespace App\Domain\Curriculum;

/**
 * A topic list for one subject in one grade before it is saved:
 * terms → topics (title, weeks, CAPS reference, summary, outcomes).
 *
 * Built from the AI's reading of a DBE document or from a CSV, and checked
 * by the same rules either way.
 */
final class CurriculumDraft
{
    /** @var list<array{term: int, title: string, weeks: int|null, caps_reference: string|null, summary: string|null, outcomes: list<string>}> */
    public array $topics = [];

    /**
     * @param  array<mixed>  $json  {"terms":[{"term":1,"topics":[{"title":..,"weeks":..,"caps_reference":..,"summary":..,"outcomes":[..]}]}]}
     */
    public static function fromAiJson(array $json): self
    {
        $draft = new self;
        foreach ((array) ($json['terms'] ?? []) as $term) {
            if (! is_array($term)) {
                continue;
            }
            $number = (int) ($term['term'] ?? 0);
            foreach ((array) ($term['topics'] ?? []) as $t) {
                if (! is_array($t)) {
                    continue;
                }
                $draft->add($number, (string) ($t['title'] ?? ''), isset($t['weeks']) ? (int) $t['weeks'] : null, self::str($t['caps_reference'] ?? null), self::str($t['summary'] ?? null), array_values(array_filter(array_map(fn ($o): string => trim(is_scalar($o) ? (string) $o : ''), (array) ($t['outcomes'] ?? [])))));
            }
        }

        return $draft;
    }

    /** @param  list<string>  $outcomes */
    public function add(int $term, string $title, ?int $weeks, ?string $capsReference, ?string $summary, array $outcomes): void
    {
        $this->topics[] = [
            'term' => $term,
            'title' => mb_substr(trim($title), 0, 160),
            'weeks' => $weeks,
            'caps_reference' => $capsReference !== null ? mb_substr($capsReference, 0, 60) : null,
            'summary' => $summary !== null ? mb_substr($summary, 0, 1000) : null,
            'outcomes' => array_map(fn (string $o): string => mb_substr($o, 0, 500), array_slice($outcomes, 0, 20)),
        ];
    }

    /**
     * The automatic checks (S3-8). An empty `errors` list means the version may go live.
     *
     * @return array{errors: list<string>, warnings: list<string>, topics: int, terms: list<int>, weeks: int}
     */
    public function check(int $termsInGrade = 4): array
    {
        $errors = [];
        $warnings = [];
        $terms = array_values(array_unique(array_map(fn (array $t): int => $t['term'], $this->topics)));
        sort($terms);

        if ($this->topics === []) {
            $errors[] = 'No topics were found.';
        }
        foreach ($this->topics as $i => $t) {
            if ($t['term'] < 1 || $t['term'] > $termsInGrade) {
                $errors[] = 'Topic '.($i + 1)." is in term {$t['term']}, which this grade does not have.";
            }
            if (mb_strlen($t['title']) < 3) {
                $errors[] = 'Topic '.($i + 1).' has no title.';
            }
            if ($t['outcomes'] === []) {
                $warnings[] = "“{$t['title']}” has no learning outcomes.";
            }
        }
        for ($term = 1; $term <= $termsInGrade; $term++) {
            if ($this->topics !== [] && ! in_array($term, $terms, true)) {
                $errors[] = "Term {$term} has no topics.";
            }
        }
        $titles = array_map(fn (array $t): string => mb_strtolower($t['title']), $this->topics);
        foreach (array_unique(array_diff_assoc($titles, array_unique($titles))) as $dup) {
            $errors[] = "“{$dup}” appears more than once.";
        }

        $weeks = array_sum(array_map(fn (array $t): int => (int) $t['weeks'], $this->topics));
        // A CAPS school year has about 40 teaching weeks (10 per term); allow assessment weeks either side.
        $expected = $termsInGrade * 10;
        if ($weeks > 0 && ($weeks < $expected * 0.6 || $weeks > $expected * 1.2)) {
            $errors[] = "The topics add up to {$weeks} weeks; a year of {$termsInGrade} terms has about {$expected}.";
        }

        return ['errors' => $errors, 'warnings' => $warnings, 'topics' => count($this->topics), 'terms' => $terms, 'weeks' => $weeks];
    }

    private static function str(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? trim((string) $value) : null;
    }
}
