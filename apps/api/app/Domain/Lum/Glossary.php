<?php

declare(strict_types=1);

namespace App\Domain\Lum;

use App\Domain\Ai\AiException;
use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiRequest;
use App\Models\Subject;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The home-language glossary (Sprint 6B, S6-5), with no human review:
 * one model proposes terms and translations from the subject's published
 * lessons, a second model (a different provider when one is set up) checks
 * each, and only terms both agree on are used. Terms in reported wording are
 * re-checked and replaced automatically.
 */
final class Glossary
{
    public const LANGUAGES = ['zu' => 'isiZulu', 'xh' => 'isiXhosa', 'af' => 'Afrikaans', 'st' => 'Sesotho'];

    /** Reports on a term before it is regenerated. */
    public const REPORTS_TO_REPLACE = 3;

    public function __construct(private readonly AiGateway $ai) {}

    /** @return Collection<int, \stdClass> rows with term and translation */
    public function terms(int $subjectId, string $language): Collection
    {
        return DB::table('glossary_terms')->where('subject_id', $subjectId)->where('language', $language)->where('status', 'active')
            ->orderBy('term')->get(['term', 'translation']);
    }

    /** @return array{added: int, rejected: int} */
    public function build(Subject $subject, string $language, int $limit = 60): array
    {
        abort_unless(isset(self::LANGUAGES[$language]), 422);
        $sources = $this->sourceText($subject->id);
        if ($sources === '') {
            return ['added' => 0, 'rejected' => 0];
        }
        $name = self::LANGUAGES[$language];
        try {
            $proposed = $this->ai->complete(AiRequest::single('content_glossary',
                "You build school glossaries for South African CAPS subjects. From the lesson text, list up to {$limit} important {$subject->name} terms a learner must know, each with a short, accurate {$name} explanation (a translation or a 2–6 word description) as used in South African schools. "
                .'Reply with JSON: {"terms": [{"term": "English term", "translation": "'.$name.'"}]}.',
                $sources, true, 4000))->json();
        } catch (AiException) {
            return ['added' => 0, 'rejected' => 0];
        }
        $pairs = collect((array) ($proposed['terms'] ?? []))
            ->map(fn ($t): array => ['term' => trim(mb_strtolower((string) ($t['term'] ?? ''))), 'translation' => trim((string) ($t['translation'] ?? ''))])
            ->filter(fn (array $t): bool => $t['term'] !== '' && $t['translation'] !== '' && mb_strlen($t['term']) <= 80 && mb_strlen($t['translation']) <= 160)
            ->unique('term')
            // Only new terms: a rebuild never undoes an HQ withdrawal or resets report counts.
            ->reject(fn (array $t): bool => DB::table('glossary_terms')->where('subject_id', $subject->id)->where('language', $language)->where('term', $t['term'])->exists())
            ->take($limit)->values();

        return $this->confirmAndSave($subject->id, $language, $pairs->all(), 'ai');
    }

    /**
     * A reported reply mentioned these terms: count the report, and replace any term reported often enough.
     *
     * @param  list<string>  $terms
     */
    public function report(int $subjectId, string $language, array $terms): void
    {
        foreach ($terms as $term) {
            DB::table('glossary_terms')->where('subject_id', $subjectId)->where('language', $language)->where('term', $term)->increment('reports');
        }
        $due = DB::table('glossary_terms')->where('subject_id', $subjectId)->where('language', $language)->where('status', 'active')
            ->where('reports', '>=', self::REPORTS_TO_REPLACE)->get(['id', 'term', 'translation']);
        foreach ($due as $row) {
            $this->replace($subjectId, $language, (string) $row->term, (string) $row->translation);
        }
    }

    /**
     * Terms from the glossary that appear in a text (by the English word).
     *
     * @param  Collection<int, \stdClass>  $terms
     * @return list<\stdClass>
     */
    public function used(string $text, Collection $terms): array
    {
        $lower = mb_strtolower($text);

        return $terms->filter(fn (object $t): bool => preg_match('/\b'.preg_quote((string) $t->term, '/').'s?\b/u', $lower) === 1)->values()->all();
    }

    private function replace(int $subjectId, string $language, string $term, string $old): void
    {
        $name = self::LANGUAGES[$language];
        try {
            $r = $this->ai->complete(AiRequest::single('content_glossary', "You fix school glossary entries. Learners reported that the {$name} explanation of a subject term was unclear. Give a better, accurate {$name} explanation as used in South African schools. Reply with JSON: {\"translation\": \"...\"}.", "Term: {$term}\nReported {$name}: {$old}", true, 300))->json();
        } catch (AiException) {
            return;
        }
        $new = trim((string) ($r['translation'] ?? ''));
        DB::table('glossary_terms')->where('subject_id', $subjectId)->where('language', $language)->where('term', $term)->update(['status' => 'withdrawn', 'updated_at' => now()]);
        if ($new !== '' && $new !== $old) {
            DB::table('glossary_terms')->where('subject_id', $subjectId)->where('language', $language)->where('term', $term)->delete();
            $this->confirmAndSave($subjectId, $language, [['term' => $term, 'translation' => $new]], 'regenerated');
        }
    }

    /**
     * @param  list<array{term: string, translation: string}>  $pairs
     * @return array{added: int, rejected: int}
     */
    private function confirmAndSave(int $subjectId, string $language, array $pairs, string $source): array
    {
        if ($pairs === []) {
            return ['added' => 0, 'rejected' => 0];
        }
        $name = self::LANGUAGES[$language];
        $providers = $this->ai->providers();
        $second = $providers[1] ?? null; // a different provider when one is set up
        $list = implode("\n", array_map(fn (array $p, int $i): string => ($i + 1).". {$p['term']} = {$p['translation']}", $pairs, array_keys($pairs)));
        try {
            $check = $this->ai->complete(new AiRequest('content_review',
                "You check {$name} school glossary entries for South African learners. For each numbered line, say if the {$name} is an accurate, child-appropriate explanation of the English term. Reply with JSON: {\"ok\": [numbers that are correct]}.",
                [['role' => 'user', 'content' => $list]], maxTokens: 800, json: true, preferProvider: $second))->json();
        } catch (AiException) {
            return ['added' => 0, 'rejected' => count($pairs)];
        }
        $ok = array_map('intval', (array) ($check['ok'] ?? []));
        $added = 0;
        foreach ($pairs as $i => $p) {
            if (! in_array($i + 1, $ok, true)) {
                continue;
            }
            DB::table('glossary_terms')->updateOrInsert(
                ['subject_id' => $subjectId, 'term' => $p['term'], 'language' => $language],
                ['translation' => $p['translation'], 'source' => $source, 'status' => 'active', 'reports' => 0, 'checks' => json_encode(['confirmed_by' => $second ?? ($providers[0] ?? null)]), 'created_at' => now(), 'updated_at' => now()],
            );
            $added++;
        }

        return ['added' => $added, 'rejected' => count($pairs) - $added];
    }

    private function sourceText(int $subjectId): string
    {
        $text = DB::table('content_chunks')->join('topics', 'topics.id', '=', 'content_chunks.topic_id')->where('topics.subject_id', $subjectId)
            ->where('content_chunks.kind', 'explanation')->where('content_chunks.language', 'en')->orderBy('content_chunks.id')->limit(80)->pluck('content_chunks.text')->implode("\n");

        return mb_substr($text, 0, 24000);
    }
}
