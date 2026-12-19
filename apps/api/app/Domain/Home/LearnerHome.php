<?php

declare(strict_types=1);

namespace App\Domain\Home;

use App\Domain\Assessment\AssessmentEngine;
use App\Domain\Discovery\DiscoveryPlayer;
use App\Domain\Family\LearningTime;
use App\Domain\Learners\AgeWorld;
use App\Domain\Mastery\MasteryService;
use App\Domain\Progress\LearningDays;
use App\Models\AssessmentAttempt;
use App\Models\CoachSession;
use App\Models\LearnerProfile;
use App\Models\Topic;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Everything the Learn home needs in one small response (Sprint 5A, §4.1):
 * today's topics, where to continue, topics to strengthen (each pointing at
 * the exact skill), topics due a review and this term's trail.
 */
final class LearnerHome
{
    /** Default number of topics offered for today, per world. */
    public const DAILY_DEFAULT = ['little' => 2, 'rising' => 3, 'future' => 4];

    /** A skill counts as weak below this accuracy over its recent answers. */
    private const WEAK_PERCENT = 60;

    public function __construct(private readonly MasteryService $mastery, private readonly AssessmentEngine $assessments, private readonly LearningDays $days) {}

    public function dailyTarget(LearnerProfile $learner): int
    {
        return $learner->daily_target ?? self::DAILY_DEFAULT[$learner->world()->value];
    }

    /** @return array<string, mixed> */
    public function build(LearnerProfile $learner): array
    {
        $plan = DB::table('learner_plans')->where('learner_profile_id', $learner->id)->where('status', 'active')->first();
        $items = $plan === null ? collect() : DB::table('plan_items')->where('learner_plan_id', $plan->id)->orderBy('subject_id')->orderBy('position')->get();
        $levels = $this->mastery->forLearner($learner);
        $topicIds = $items->pluck('topic_id')->merge($items->pluck('needed_for_topic_id'))->merge(array_keys($levels))->filter()->unique();
        $topics = Topic::query()->with('subject:id,name,code')->whereIn('id', $topicIds)->get(['id', 'uuid', 'title', 'term', 'subject_id'])->keyBy('id');
        $ready = DB::table('content_items')->whereIn('topic_id', $topicIds)->where('status', 'published')->where('type', 'practice_item')->distinct()->pluck('topic_id')->flip();

        $brief = function (int $topicId) use ($topics, $levels, $ready): ?array {
            $t = $topics->get($topicId);

            return $t === null ? null : [
                'topic' => $t->uuid,
                'title' => $t->title,
                'subject' => $t->subject->name,
                'mastery' => $levels[$topicId]['level'] ?? 'not_started',
                'ready' => $ready->has($topicId),
            ];
        };

        return [
            'available' => $plan !== null,
            'term' => $plan !== null ? (int) $plan->term : null,
            'daily_target' => $this->dailyTarget($learner),
            'today' => $this->today($learner, $items, $brief, $topics),
            'continue' => $this->continue($learner),
            'weak' => $this->weak($learner, $levels, $topics),
            'review' => collect($levels)->filter(fn (array $l): bool => $l['review_due'])->keys()->map(fn (int $id) => $brief($id))->filter()->take(3)->values()->all(),
            'trail' => $learner->world() === AgeWorld::Little ? [] : $items->where('kind', '!=', 'catch_up')->take(30)->map(fn (object $i): ?array => ($b = $brief((int) $i->topic_id)) === null ? null : $b + ['done' => $i->status === 'done'])->filter()->values()->all(),
            'week' => $this->week($items, $topics),
            'learning_week' => $this->days->week($learner),
            'rest' => app(LearningTime::class)->status($learner),
            // Sprint 7C: this week's discovery activity (never forced).
            'discovery' => app(DiscoveryPlayer::class)->listFor($learner, $learner->home_language === 'zu' ? 'zu' : 'en')['suggested'],
        ];
    }

    /**
     * Next unfinished items, catch-up first, one per subject in turn, up to the daily target.
     *
     * @param  Collection<int, object>  $items
     * @param  \Illuminate\Database\Eloquent\Collection<int, Topic>  $topics
     * @return list<array<string, mixed>>
     */
    private function today(LearnerProfile $learner, Collection $items, callable $brief, $topics): array
    {
        $queues = $items->where('status', 'todo')->groupBy('subject_id')->map(fn (Collection $l) => $l->sortBy(fn ($i) => [$i->kind === 'catch_up' ? 0 : 1, $i->position])->values());
        $target = $this->dailyTarget($learner);
        $out = [];
        for ($round = 0; count($out) < $target && $round < 6; $round++) {
            foreach ($queues as $queue) {
                $i = $queue->get($round);
                if ($i === null || count($out) >= $target) {
                    continue;
                }
                $b = $brief((int) $i->topic_id);
                if ($b === null) {
                    continue;
                }
                $out[] = $b + [
                    'kind' => $i->kind,
                    // "Getting ready for …" on catch-up stops.
                    'ready_for' => $i->kind === 'catch_up' && $i->needed_for_topic_id ? $topics->get((int) $i->needed_for_topic_id)?->title : null,
                ];
            }
        }

        return $out;
    }

    /** @return array<string, mixed>|null the unfinished test or coaching session to go back to */
    private function continue(LearnerProfile $learner): ?array
    {
        $test = $this->assessments->inProgress($learner)
            ? AssessmentAttempt::query()->where('learner_profile_id', $learner->id)->where('status', 'in_progress')->latest('id')->first()
            : null;
        if ($test !== null) {
            $topic = Topic::query()->find($test->topic_id, ['uuid', 'title']);

            return $topic ? ['kind' => $test->kind, 'uuid' => $test->uuid, 'topic' => $topic->uuid, 'title' => $topic->title] : null;
        }
        $session = CoachSession::query()->where('learner_profile_id', $learner->id)->where('status', 'in_progress')->where('started_at', '>', now()->subDays(14))->latest('updated_at')->first();
        if ($session === null) {
            return null;
        }
        $topic = Topic::query()->find($session->topic_id, ['uuid', 'title']);
        $asked = count((array) ($session->state['asked'] ?? []));

        return $topic ? ['kind' => 'coach', 'uuid' => $session->uuid, 'topic' => $topic->uuid, 'title' => $topic->title, 'answered' => $asked, 'length' => (int) ($session->state['length'] ?? 10)] : null;
    }

    /**
     * Skills answered below 60% recently (last 30 days, at least 3 answers), in
     * topics not yet mastered; each opens the coach focused on that skill.
     *
     * @param  array<int, array{level: string, review_due: bool}>  $levels
     * @param  \Illuminate\Database\Eloquent\Collection<int, Topic>  $topics
     * @return list<array<string, mixed>>
     */
    public function weak(LearnerProfile $learner, array $levels, $topics): array
    {
        $rows = DB::table('assessment_responses')->where('learner_profile_id', $learner->id)->where('answered_at', '>', now()->subDays(30))
            ->orderByDesc('answered_at')->limit(400)->get(['topic_id', 'skills', 'correct', 'partial']);
        $stats = [];
        foreach ($rows as $r) {
            $topicId = (int) $r->topic_id;
            if (($levels[$topicId]['level'] ?? null) === 'mastered') {
                continue;
            }
            foreach ((array) json_decode((string) $r->skills, true) as $skill) {
                if (! is_string($skill) || $skill === '') {
                    continue;
                }
                $key = $topicId.'|'.$skill;
                $stats[$key] ??= ['topic' => $topicId, 'skill' => $skill, 'n' => 0, 'score' => 0.0];
                if ($stats[$key]['n'] >= 10) {
                    continue; // the latest ten answers per skill
                }
                $stats[$key]['n']++;
                $stats[$key]['score'] += $r->correct ? 1.0 : (float) $r->partial;
            }
        }
        $missing = collect($stats)->pluck('topic')->unique()->diff($topics->keys());
        if ($missing->isNotEmpty()) {
            $topics = $topics->merge(Topic::query()->with('subject:id,name,code')->whereIn('id', $missing)->get(['id', 'uuid', 'title', 'term', 'subject_id'])->keyBy('id'));
        }

        return collect($stats)
            ->filter(fn (array $s): bool => $s['n'] >= 3 && $s['score'] / $s['n'] * 100 < self::WEAK_PERCENT)
            ->sortBy(fn (array $s): float => $s['score'] / $s['n'])
            ->unique('topic')
            ->take(3)
            ->map(function (array $s) use ($topics): ?array {
                $t = $topics->get($s['topic']);

                return $t === null ? null : ['topic' => $t->uuid, 'title' => $t->title, 'subject' => $t->subject->name, 'skill' => $s['skill']];
            })
            ->filter()->values()->all();
    }

    /**
     * The Studio's "this week": per subject, what is done and what is next.
     *
     * @param  Collection<int, object>  $items
     * @param  \Illuminate\Database\Eloquent\Collection<int, Topic>  $topics
     * @return list<array<string, mixed>>
     */
    private function week(Collection $items, $topics): array
    {
        return $items->groupBy('subject_id')->map(function (Collection $list) use ($topics): ?array {
            $first = $topics->get((int) $list->first()->topic_id);
            $next = $list->firstWhere('status', 'todo');

            return $first === null ? null : [
                'subject' => $first->subject->name,
                'done' => $list->where('status', 'done')->count(),
                'total' => $list->count(),
                'next' => $next ? $topics->get((int) $next->topic_id)?->title : null,
            ];
        })->filter()->values()->all();
    }
}
