<?php

declare(strict_types=1);

namespace App\Domain\Coach;

use App\Domain\Billing\EntitlementService;
use App\Domain\Content\ContentCoverage;
use App\Domain\Content\Interactions;
use App\Domain\Curriculum\CurriculumAccess;
use App\Domain\Learners\AgeWorld;
use App\Domain\Progress\LearningDays;
use App\Models\CoachSession;
use App\Models\ContentItem;
use App\Models\ContentVersion;
use App\Models\LearnerProfile;
use App\Models\PlacementSession;
use App\Models\Topic;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The coach (Sprint 4A, S4-5): an adaptive quiz on one topic.
 *
 * - Starts at the learner's level for the topic (last session, else the
 *   placement, else difficulty 2).
 * - Two right in a row → one step harder (max 5); one wrong → same level with
 *   feedback; two wrong in a row → one step easier and an offer of the
 *   explanation or a worked example.
 * - Sessions are 6 questions for Little Builders, 10 for Rising, 12 for The
 *   Studio, or fewer when the learner stops.
 * - Questions never repeat within the learner's last three sessions on the
 *   topic; a thin difficulty band asks the content engine for more.
 * - The summary names strengths and "let's work on" by skill, in words.
 */
final class CoachEngine
{
    public const LENGTH = ['little' => 6, 'rising' => 10, 'future' => 12];

    /** A band with fewer unseen questions than this asks the engine for more. */
    private const LOW_BAND = 3;

    public function __construct(
        private readonly Interactions $interactions,
        private readonly CurriculumAccess $access,
        private readonly ContentCoverage $coverage,
        private readonly EntitlementService $entitlements,
    ) {}

    /** Coaching sessions started this week (from Monday 00:00 Africa/Johannesburg). */
    public function usedThisWeek(LearnerProfile $learner): int
    {
        $monday = now('Africa/Johannesburg')->startOfWeek()->utc();

        return CoachSession::query()->where('learner_profile_id', $learner->id)->where('source', 'online')->where('started_at', '>=', $monday)->count();
    }

    /** Starts a session for a topic, or resumes the open one. */
    /**
     * @param  string|null  $focus  a skill to practise first (Sprint 5A: "weak topics" open the exact skill)
     */
    public function start(LearnerProfile $learner, Topic $topic, ?string $focus = null): CoachSession
    {
        abort_unless($this->access->canRead($learner, $topic), 404);
        $open = CoachSession::query()->where('learner_profile_id', $learner->id)->where('topic_id', $topic->id)->where('status', 'in_progress')->latest('id')->first();
        if ($open !== null) {
            if ($focus !== null && ($open->state['focus'] ?? null) !== $focus) {
                $open->update(['state' => ['focus' => $focus] + $open->state]);
            }

            return $open;
        }
        // S4-3: Standard has a weekly number of coaching sessions (Monday 00:00 Johannesburg).
        $limit = $this->entitlements->limit($learner, 'lessons.weekly_limit');
        if ($limit !== null && $this->usedThisWeek($learner) >= $limit) {
            throw ValidationException::withMessages(['limit' => "You’ve done {$limit} coaching sessions this week. Great work! More on Monday."]);
        }
        $language = $this->language($learner, $topic);
        if (! ContentItem::query()->where('topic_id', $topic->id)->where('type', 'practice_item')->where('status', 'published')->where('language', $language)->exists()) {
            throw ValidationException::withMessages(['topic' => 'Practice for this topic is still being written. Check back soon!']);
        }
        $level = $this->startLevel($learner, $topic);

        return CoachSession::query()->create([
            'learner_profile_id' => $learner->id,
            'topic_id' => $topic->id,
            'language' => $language,
            'status' => 'in_progress',
            'level_start' => $level,
            'level_end' => $level,
            'explanation_seen' => CoachSession::query()->where('learner_profile_id', $learner->id)->where('topic_id', $topic->id)->where('explanation_seen', true)->exists(),
            'state' => ['difficulty' => $level, 'right' => 0, 'wrong' => 0, 'current' => null, 'asked' => [], 'length' => self::LENGTH[$learner->world()->value], 'focus' => $focus],
            'started_at' => now(),
        ]);
    }

    /** @return array<string, mixed>|null the question to show, or null when the session is over */
    public function current(CoachSession $session): ?array
    {
        if ($session->status !== 'in_progress') {
            return null;
        }
        $state = $session->state;
        $item = isset($state['current']) ? ContentItem::query()->with('publishedVersion')->find($state['current']) : null;
        if ($item === null || $item->status !== 'published') {
            $item = $this->pick($session);
            if ($item === null) {
                $this->finish($session);

                return null;
            }
            $state['current'] = $item->id;
            $session->update(['state' => $state]);
        }

        return $this->present($item, $session);
    }

    /**
     * Marks an answer, moves the ladder and returns feedback plus what comes next.
     *
     * @param  array<string, mixed>  $response
     * @return array<string, mixed>
     */
    public function answer(CoachSession $session, string $itemUuid, array $response, ?int $ms, ?\DateTimeInterface $answeredAt = null, ?ContentVersion $version = null): array
    {
        abort_unless($session->status === 'in_progress', 409, 'This session is finished.');
        $state = $session->state;
        $item = ContentItem::query()->with('publishedVersion')->where('uuid', $itemUuid)->first();
        if ($item === null || $item->id !== ($state['current'] ?? null) || $item->publishedVersion === null) {
            throw ValidationException::withMessages(['item' => 'That question has changed. Here is the next one.']);
        }

        // Offline answers are marked against the version the learner saw.
        $version = $version !== null && $version->content_item_id === $item->id ? $version : $item->publishedVersion;
        $body = $version->body;
        $mark = $this->interactions->mark($body, $response);
        $this->record($session, $item, $version, $response, $mark, $ms, $answeredAt);

        // The difficulty ladder.
        $difficulty = (int) $state['difficulty'];
        $offerHelp = false;
        if ($mark['correct']) {
            $state['right'] = (int) $state['right'] + 1;
            $state['wrong'] = 0;
            if ($state['right'] >= 2) {
                $difficulty = min(5, $difficulty + 1);
                $state['right'] = 0;
            }
        } else {
            $state['wrong'] = (int) $state['wrong'] + 1;
            $state['right'] = 0;
            if ($state['wrong'] >= 2) {
                $difficulty = max(1, $difficulty - 1);
                $state['wrong'] = 0;
                $offerHelp = true;
            }
        }
        $state['difficulty'] = $difficulty;
        $state['asked'][] = $item->id;
        $state['current'] = null;
        $session->update(['state' => $state, 'level_end' => $difficulty]);

        $done = count($state['asked']) >= (int) $state['length'];
        if ($done) {
            $this->finish($session);
        }
        $session->refresh();

        return [
            'correct' => $mark['correct'],
            'partial' => $mark['partial'],
            'feedback' => $mark['correct'] ? null : [
                'message' => $mark['misconception'] ?? null,
                'solution' => array_values(array_filter((array) ($body['solution'] ?? []), 'is_string')),
            ],
            'offer_help' => $offerHelp,
            'done' => $session->status === 'done',
            'question' => $session->status === 'done' ? null : $this->current($session),
            'summary' => $session->status === 'done' ? $session->summary : null,
            'progress' => ['answered' => count($state['asked']), 'length' => (int) $state['length']],
        ];
    }

    /** Ends the session ("That's enough for now" or the last question) and writes the summary. */
    public function finish(CoachSession $session): void
    {
        if ($session->status === 'done') {
            return;
        }
        $session->update(['status' => 'done', 'finished_at' => now(), 'summary' => $this->summary($session)]);
        event(new CoachSessionFinished($session->id));
    }

    /**
     * Strengths and "let's work on" by skill, from this session (S4-5).
     *
     * @return array{answered: int, strong: list<string>, work_on: list<string>, tips: list<string>}
     */
    public function summary(CoachSession $session): array
    {
        $answers = DB::table('assessment_responses')->where('coach_session_id', $session->id)->get(['correct', 'skills', 'misconception']);
        $bySkill = [];
        foreach ($answers as $a) {
            foreach (json_decode((string) $a->skills, true) ?: ['this topic'] as $skill) {
                if (! is_string($skill)) {
                    continue;
                }
                $bySkill[$skill] ??= [0, 0];
                $bySkill[$skill][0]++;
                $bySkill[$skill][1] += $a->correct ? 1 : 0;
            }
        }
        $strong = [];
        $workOn = [];
        foreach ($bySkill as $skill => [$n, $right]) {
            if ($n >= 2 && $right / $n >= 0.75) {
                $strong[] = $skill;
            } elseif ($right / $n < 0.6) {
                $workOn[] = $skill;
            }
        }
        $tips = $answers->pluck('misconception')->filter()->unique()->take(2)->values()->all();

        return ['answered' => $answers->count(), 'strong' => array_slice($strong, 0, 3), 'work_on' => array_slice($workOn, 0, 3), 'tips' => array_map('strval', $tips)];
    }

    /**
     * The learner's level for a topic: the last session's end, else placement, else 2.
     */
    public function startLevel(LearnerProfile $learner, Topic $topic): int
    {
        $last = CoachSession::query()->where('learner_profile_id', $learner->id)->where('topic_id', $topic->id)->where('status', 'done')->latest('id')->value('level_end');
        if ($last !== null) {
            return max(1, min(5, (int) $last));
        }
        $placement = PlacementSession::query()->where('learner_profile_id', $learner->id)->where('status', 'done')->where('subject_id', $topic->subject_id)->latest('id')->first();
        if ($placement !== null) {
            if (collect($placement->gaps ?? [])->contains('topic_id', $topic->id)) {
                return 1;
            }
            if ($placement->secure_topic_id === $topic->id) {
                return 3;
            }
        }

        return $learner->world() === AgeWorld::Little ? 1 : 2;
    }

    /**
     * Questions this learner saw in their last three sessions on the topic (never repeated).
     *
     * @return list<int>
     */
    private function recent(CoachSession $session): array
    {
        $sessions = CoachSession::query()->where('learner_profile_id', $session->learner_profile_id)->where('topic_id', $session->topic_id)
            ->whereKeyNot($session->id)->latest('id')->limit(3)->pluck('id');

        return DB::table('assessment_responses')->whereIn('coach_session_id', $sessions)->pluck('content_item_id')->map(fn ($id): int => (int) $id)->all();
    }

    private function pick(CoachSession $session): ?ContentItem
    {
        $state = $session->state;
        $asked = array_map('intval', (array) ($state['asked'] ?? []));
        $exclude = array_values(array_unique([...$asked, ...$this->recent($session)]));
        $base = fn () => ContentItem::query()->with('publishedVersion')->where('topic_id', $session->topic_id)->where('type', 'practice_item')
            ->where('status', 'published')->where('language', $session->language);

        $target = (int) $state['difficulty'];
        $unseenAtTarget = $base()->where('difficulty', $target)->whereNotIn('id', $exclude)->count();
        if ($unseenAtTarget < self::LOW_BAND) {
            // Ask the content engine for more (no-op when a fill is already queued or AI is off).
            rescue(fn () => $this->coverage->queue(Topic::query()->findOrFail($session->topic_id), $session->language, null), report: false);
        }

        // A focused session asks about its skill in the first half (when the bank has it).
        $focus = $state['focus'] ?? null;
        if (is_string($focus) && $focus !== '' && count($asked) < intdiv((int) ($state['length'] ?? 10), 2) + 1) {
            $focused = $base()->whereJsonContains('skills', $focus)->whereNotIn('id', $asked)->orderByRaw('ABS(difficulty - ?)', [$target])->inRandomOrder()->first();
            if ($focused !== null) {
                return $focused;
            }
        }

        return $base()->whereNotIn('id', $exclude)->orderByRaw('ABS(difficulty - ?)', [$target])->inRandomOrder()->first()
            // Everything seen recently: allow repeats from older sessions rather than stopping.
            ?? $base()->whereNotIn('id', $asked)->orderByRaw('ABS(difficulty - ?)', [$target])->inRandomOrder()->first();
    }

    /**
     * @param  array<string, mixed>  $response
     * @param  array{correct: bool, partial: float, misconception?: string}  $mark
     */
    private function record(CoachSession $session, ContentItem $item, ContentVersion $version, array $response, array $mark, ?int $ms, ?\DateTimeInterface $answeredAt): void
    {
        $body = $version->body;
        DB::table('assessment_responses')->insert([
            'learner_profile_id' => $session->learner_profile_id,
            'coach_session_id' => $session->id,
            'topic_id' => $session->topic_id,
            'content_item_id' => $item->id,
            'content_version_id' => $version->id,
            'difficulty' => (int) $item->difficulty,
            'response' => json_encode($response),
            'correct' => $mark['correct'],
            'partial' => round($mark['partial'], 3),
            'misconception' => isset($mark['misconception']) ? mb_substr($mark['misconception'], 0, 300) : null,
            'skills' => json_encode(array_values(array_filter((array) ($body['skills'] ?? []), 'is_string'))),
            'ms' => $ms !== null ? min($ms, 3_600_000) : null,
            'answered_at' => $answeredAt ?? now(),
        ]);
        app(LearningDays::class)->answered($session->learner_profile_id, $answeredAt, $ms);
    }

    /** @return array<string, mixed> */
    private function present(ContentItem $item, CoachSession $session): array
    {
        $body = $item->publishedVersion !== null ? $item->publishedVersion->body : [];
        $state = $session->state;

        return ['uuid' => $item->uuid, 'read_aloud' => $body['read_aloud'] ?? $body['stem'] ?? '']
            + $this->interactions->forLearner($body, $item->uuid.$session->uuid)
            + ['progress' => ['answered' => count($state['asked']), 'length' => (int) $state['length']]];
    }

    private function language(LearnerProfile $learner, Topic $topic): string
    {
        $home = $learner->home_language;

        return $home !== 'en' && ContentItem::query()->where('topic_id', $topic->id)->where('type', 'practice_item')->where('status', 'published')->where('language', $home)->exists() ? $home : 'en';
    }
}
