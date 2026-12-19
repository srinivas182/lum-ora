<?php

declare(strict_types=1);

namespace App\Domain\Lum;

use App\Domain\Curriculum\LearnerSubjects;
use App\Models\LearnerProfile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Finds the learner's own lesson passages for a question (Sprint 5C, §5.1),
 * only within what they may read: their grade's subjects plus their plan's
 * catch-up topics (the same rule as CurriculumAccess). Postgres full-text
 * search ranks passages; the current topic is always preferred.
 */
final class Retriever
{
    public function __construct(private readonly LearnerSubjects $subjects) {}

    /** @return list<int> */
    public function topicScope(LearnerProfile $learner): array
    {
        $subjectIds = $this->subjects->current($learner)->pluck('id');
        $grade = DB::table('topics')->join('curriculum_versions', 'curriculum_versions.id', '=', 'topics.curriculum_version_id')
            ->where('curriculum_versions.status', 'active')->where('topics.grade_id', $learner->grade_id)->whereIn('topics.subject_id', $subjectIds)->pluck('topics.id');
        $plan = DB::table('plan_items')->join('learner_plans', 'learner_plans.id', '=', 'plan_items.learner_plan_id')
            ->where('learner_plans.learner_profile_id', $learner->id)->where('learner_plans.status', 'active')->pluck('plan_items.topic_id');

        return $grade->merge($plan)->map(fn ($id): int => (int) $id)->unique()->values()->all();
    }

    /**
     * @return Collection<int, object{id: int, topic_id: int, kind: string, text: string, title: string, topic_uuid: string}>
     */
    public function search(LearnerProfile $learner, string $question, ?int $topicId = null, string $language = 'en', int $limit = 5): Collection
    {
        $scope = $this->topicScope($learner);
        if ($topicId !== null && ! in_array($topicId, $scope, true)) {
            $topicId = null;
        }
        $base = fn () => DB::table('content_chunks')
            ->join('content_items', 'content_items.id', '=', 'content_chunks.content_item_id')
            ->join('topics', 'topics.id', '=', 'content_chunks.topic_id')
            ->where('content_items.status', 'published')
            ->whereColumn('content_items.published_version_id', 'content_chunks.content_version_id')
            ->whereIn('content_chunks.topic_id', $scope)
            ->whereIn('content_chunks.language', array_unique([$language, 'en']))
            ->select('content_chunks.id', 'content_chunks.topic_id', 'content_chunks.kind', 'content_chunks.text', 'topics.title', 'topics.uuid as topic_uuid');

        $terms = $this->terms($question);
        $found = collect();
        if ($terms !== '' && DB::getDriverName() === 'pgsql') {
            $found = $base()->selectRaw("ts_rank(content_chunks.search, to_tsquery('simple', ?)) + CASE WHEN content_chunks.topic_id = ? THEN 0.5 ELSE 0 END AS rank", [$terms, $topicId ?? 0])
                ->whereRaw("content_chunks.search @@ to_tsquery('simple', ?)", [$terms])
                ->orderByDesc('rank')->limit($limit)->get();
        }
        // Help on a question always includes its own topic's explanation.
        if ($topicId !== null && $found->where('topic_id', $topicId)->isEmpty()) {
            $found = $base()->where('content_chunks.topic_id', $topicId)->orderByRaw("CASE content_chunks.kind WHEN 'explanation' THEN 0 WHEN 'worked_example' THEN 1 ELSE 2 END")
                ->orderBy('content_chunks.id')->limit(3)->get()->concat($found)->take($limit);
        }

        return $found->values();
    }

    /** Words of three or more letters, OR-ed, for a forgiving full-text query. */
    private function terms(string $question): string
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question)) ?: [];
        $stop = ['the', 'and', 'what', 'how', 'why', 'who', 'does', 'can', 'you', 'please', 'help', 'with', 'this', 'that', 'for', 'are', 'is'];
        $words = array_values(array_unique(array_filter($words, fn (string $w): bool => mb_strlen($w) >= 3 && ! in_array($w, $stop, true))));

        return implode(' | ', array_map(fn (string $w): string => $w.':*', array_slice($words, 0, 12)));
    }
}
