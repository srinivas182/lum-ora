<?php

declare(strict_types=1);

namespace App\Domain\Assessment;

use App\Domain\Billing\EntitlementService;
use App\Domain\Content\Interactions;
use App\Domain\Curriculum\CurriculumAccess;
use App\Domain\Progress\LearningDays;
use App\Models\AssessmentAttempt;
use App\Models\ContentItem;
use App\Models\ExamAttempt;
use App\Models\LearnerProfile;
use App\Models\Topic;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Topic checks and tests (Sprint 4C, spec §5.2).
 *
 * - Standard: a 5-question topic check. Premium and Platinum: a topic test
 *   from the blueprint (default 12 questions). Blueprints: HQ default, with
 *   per-topic overrides.
 * - Questions are drawn fresh per attempt, spread over skills, never repeated
 *   within the learner's last 3 attempts on the topic.
 * - No feedback and no hints during the attempt; while one is open the
 *   learner has "a test in progress" (Lum AI stays off, Sprint 5).
 * - Marked on the server with partial credit; results give a score per skill,
 *   the solution to every question and what to do next.
 */
final class AssessmentEngine
{
    private const BANDS = ['easy' => [1, 2], 'medium' => [3, 3], 'hard' => [4, 5]];

    public function __construct(
        private readonly Interactions $interactions,
        private readonly CurriculumAccess $access,
        private readonly EntitlementService $entitlements,
    ) {}

    /** The kind this learner may take: a full test with tests.full, otherwise a check. */
    public function kindFor(LearnerProfile $learner): string
    {
        return $this->entitlements->allows($learner, 'tests.full') ? 'test' : 'check';
    }

    /** @return object{id: int, kind: string, bands: string, minutes: int, calculator: bool, pass_percent: int} */
    public function blueprint(Topic $topic, string $kind): object
    {
        $row = DB::table('test_blueprints')->where('kind', $kind)->where(fn ($q) => $q->where('topic_id', $topic->id)->orWhereNull('topic_id'))
            ->orderByRaw('topic_id IS NULL')->first();

        return $row ?? throw ValidationException::withMessages(['kind' => 'No blueprint for this kind of test.']);
    }

    public function inProgress(LearnerProfile $learner): bool
    {
        return AssessmentAttempt::query()->where('learner_profile_id', $learner->id)->where('status', 'in_progress')->where('started_at', '>', now()->subHours(3))->exists()
            // Sprint 18B: an open exam turns Lum AI off too.
            || ExamAttempt::query()->where('learner_profile_id', $learner->id)->where('status', 'in_progress')->where('deadline_at', '>', now())->exists();
    }

    public function start(LearnerProfile $learner, Topic $topic, string $kind): AssessmentAttempt
    {
        abort_unless($this->access->canRead($learner, $topic), 404);
        if ($kind === 'test' && ! $this->entitlements->allows($learner, 'tests.full')) {
            throw ValidationException::withMessages(['kind' => 'Topic tests are part of Premium and Platinum.']);
        }
        $open = AssessmentAttempt::query()->where('learner_profile_id', $learner->id)->where('topic_id', $topic->id)->where('kind', $kind)->where('status', 'in_progress')->first();
        if ($open !== null) {
            return $open;
        }

        $blueprint = $this->blueprint($topic, $kind);
        $language = $learner->home_language !== 'en' && ContentItem::query()->where('topic_id', $topic->id)->where('type', 'practice_item')->where('status', 'published')->where('language', $learner->home_language)->exists() ? $learner->home_language : 'en';
        $items = $this->choose($learner, $topic, $language, (array) json_decode($blueprint->bands, true));
        if (count($items) < 3) {
            throw ValidationException::withMessages(['topic' => 'This test isn’t ready yet. Practise with the coach for now.']);
        }

        return AssessmentAttempt::query()->create([
            'learner_profile_id' => $learner->id, 'topic_id' => $topic->id, 'test_blueprint_id' => $blueprint->id, 'kind' => $kind,
            'language' => $language, 'status' => 'in_progress', 'items' => $items, 'position' => 0, 'started_at' => now(),
        ]);
    }

    /** @return array<string, mixed>|null */
    public function current(AssessmentAttempt $attempt): ?array
    {
        if ($attempt->status !== 'in_progress' || $attempt->position >= count($attempt->items)) {
            return null;
        }
        $item = ContentItem::query()->with('publishedVersion')->find($attempt->items[$attempt->position]);
        if ($item === null || $item->publishedVersion === null) {
            // A question withdrawn mid-test is skipped.
            $attempt->increment('position');

            return $this->current($attempt->refresh());
        }
        $body = $item->publishedVersion->body;

        return ['uuid' => $item->uuid, 'read_aloud' => $body['read_aloud'] ?? $body['stem'] ?? '']
            + $this->interactions->forLearner($body, $item->uuid.$attempt->uuid)
            + ['progress' => ['answered' => $attempt->position, 'total' => count($attempt->items)]];
    }

    /**
     * Records an answer (no feedback during a test) and returns the next question.
     *
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>|null
     */
    public function answer(AssessmentAttempt $attempt, string $itemUuid, array $response, ?int $ms): ?array
    {
        abort_unless($attempt->status === 'in_progress', 409, 'This test is finished.');
        $item = ContentItem::query()->with('publishedVersion')->where('uuid', $itemUuid)->first();
        if ($item === null || $item->id !== ($attempt->items[$attempt->position] ?? null) || $item->publishedVersion === null) {
            throw ValidationException::withMessages(['item' => 'That question has changed. Here is the next one.']);
        }
        $body = $item->publishedVersion->body;
        $mark = $this->interactions->mark($body, $response);
        DB::table('assessment_responses')->insert([
            'learner_profile_id' => $attempt->learner_profile_id, 'assessment_attempt_id' => $attempt->id, 'topic_id' => $attempt->topic_id,
            'content_item_id' => $item->id, 'content_version_id' => (int) $item->published_version_id, 'difficulty' => (int) $item->difficulty,
            'response' => json_encode($response), 'correct' => $mark['correct'], 'partial' => round($mark['partial'], 3),
            'misconception' => isset($mark['misconception']) ? mb_substr($mark['misconception'], 0, 300) : null,
            'skills' => json_encode(array_values(array_filter((array) ($body['skills'] ?? []), 'is_string'))),
            'ms' => $ms !== null ? min($ms, 3_600_000) : null, 'answered_at' => now(),
        ]);
        app(LearningDays::class)->answered($attempt->learner_profile_id, now(), $ms);
        $attempt->increment('position');

        return $this->current($attempt->refresh());
    }

    /**
     * Marks the attempt and writes the result. Unanswered questions count as wrong.
     *
     * @return array<string, mixed>
     */
    public function finish(AssessmentAttempt $attempt): array
    {
        if ($attempt->status === 'done') {
            return $attempt->result ?? [];
        }
        $responses = DB::table('assessment_responses')->where('assessment_attempt_id', $attempt->id)->get()->keyBy('content_item_id');
        $items = ContentItem::query()->with('publishedVersion')->whereIn('id', $attempt->items)->get()->keyBy('id');
        $blueprint = $attempt->test_blueprint_id !== null ? DB::table('test_blueprints')->find($attempt->test_blueprint_id) : null;

        $review = [];
        $skills = [];
        $total = 0.0;
        foreach ($attempt->items as $id) {
            $item = $items->get($id);
            if ($item === null || $item->publishedVersion === null) {
                continue;
            }
            $body = $item->publishedVersion->body;
            $r = $responses->get($id);
            $partial = $r !== null ? (float) $r->partial : 0.0;
            $correct = $r !== null && (bool) $r->correct;
            $total += $correct ? 1.0 : $partial;
            foreach ((array) ($body['skills'] ?? ['this topic']) as $skill) {
                if (is_string($skill)) {
                    $skills[$skill] ??= ['n' => 0, 'points' => 0.0];
                    $skills[$skill]['n']++;
                    $skills[$skill]['points'] += $correct ? 1.0 : $partial;
                }
            }
            $review[] = [
                'stem' => $body['stem'] ?? '',
                'answered' => $r !== null,
                'correct' => $correct,
                'partial' => round($partial, 2),
                'solution' => array_values(array_filter((array) ($body['solution'] ?? []), 'is_string')),
                'tip' => $r?->misconception,
            ];
        }
        $count = max(1, count($review));
        $score = round($total / $count * 100, 2);
        $bySkill = collect($skills)->map(fn (array $s, string $skill): array => ['skill' => $skill, 'percent' => (int) round($s['points'] / $s['n'] * 100)])->sortBy('percent')->values();
        $topic = Topic::query()->findOrFail($attempt->topic_id);

        $result = [
            'kind' => $attempt->kind,
            'score' => $score,
            'right' => $review === [] ? 0 : count(array_filter($review, fn (array $x): bool => $x['correct'])),
            'total' => count($review),
            'passed' => $score >= (int) ($blueprint->pass_percent ?? 70),
            'skills' => $bySkill->all(),
            'review' => $review,
            // "What to do next": practise each skill below 70% with the coach on this topic.
            'next' => $bySkill->filter(fn (array $s): bool => $s['percent'] < 70)->map(fn (array $s): array => [
                'skill' => $s['skill'], 'topic' => $topic->uuid, 'action' => 'coach', 'label' => "Practise “{$s['skill']}” with your coach",
            ])->values()->all(),
        ];
        $attempt->update(['status' => 'done', 'finished_at' => now(), 'score' => $score, 'result' => $result]);
        event(new AssessmentFinished($attempt->id));

        return $result;
    }

    /**
     * Fresh questions per band, spreading skills, avoiding the last 3 attempts.
     *
     * @param  array<string, mixed>  $bands
     * @return list<int>
     */
    private function choose(LearnerProfile $learner, Topic $topic, string $language, array $bands): array
    {
        $recentAttempts = AssessmentAttempt::query()->where('learner_profile_id', $learner->id)->where('topic_id', $topic->id)->latest('id')->limit(3)->pluck('items');
        $recent = $recentAttempts->flatten()->map(fn ($id): int => (int) $id)->all();

        $chosen = [];
        foreach (self::BANDS as $band => [$from, $to]) {
            $want = (int) ($bands[$band] ?? 0);
            if ($want <= 0) {
                continue;
            }
            $pool = ContentItem::query()->where('topic_id', $topic->id)->where('type', 'practice_item')->where('status', 'published')
                ->where('language', $language)->whereBetween('difficulty', [$from, $to])->whereNotIn('id', $chosen)->inRandomOrder()->get(['id', 'skills']);
            $fresh = $pool->reject(fn (ContentItem $i): bool => in_array($i->id, $recent, true));
            // Not enough fresh questions: fall back to older ones rather than a short test.
            $chosen = [...$chosen, ...$this->spread($fresh->count() >= $want ? $fresh : $fresh->concat($pool->diff($fresh)), $want)];
        }

        return $chosen;
    }

    /**
     * Picks $n items, one skill at a time in turn, so every skill is tested.
     *
     * @param  Collection<int, ContentItem>  $items
     * @return list<int>
     */
    private function spread(Collection $items, int $n): array
    {
        $bySkill = $items->groupBy(fn (ContentItem $i): string => (string) ($i->skills[0] ?? ''));
        $picked = [];
        while (count($picked) < $n && $bySkill->isNotEmpty()) {
            foreach ($bySkill->keys() as $skill) {
                $group = $bySkill->get($skill);
                $next = $group?->shift();
                if ($next !== null) {
                    $picked[] = $next->id;
                }
                if ($group === null || $group->isEmpty()) {
                    $bySkill->forget($skill);
                }
                if (count($picked) >= $n) {
                    break;
                }
            }
        }

        return $picked;
    }
}
