<?php

declare(strict_types=1);

namespace App\Domain\Mastery;

use App\Domain\Avatar\AvatarService;
use App\Domain\Notifications\Notifier;
use App\Domain\Platform\PlatformSettings;
use App\Domain\Strengths\StrengthMap;
use App\Models\AssessmentAttempt;
use App\Models\LearnerProfile;
use App\Models\Topic;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Topic mastery (Sprint 4D, spec §5.3; S4-1, S4-2). Four calm levels, no
 * numbers shown to children:
 *
 * - Not started: no evidence.
 * - Practising: any coaching or test evidence.
 * - Confident: the practice mark (80%) on the last 10 practice questions, with
 *   practice on at least 2 different days, or the check mark (70%) on a topic check.
 * - Mastered: the test mark (85%) on a topic test, or confident plus a later
 *   check (at least 7 days after) at the practice mark or more.
 *
 * A mastered topic not practised for 8 weeks shows "Time for a quick
 * review"; it steps back to confident only if that review is below the check
 * mark. Levels never fall otherwise. All marks are HQ settings.
 */
final class MasteryService
{
    public const LEVELS = ['not_started', 'practising', 'confident', 'mastered'];

    public function __construct(private readonly PlatformSettings $settings, private readonly AvatarService $avatars) {}

    public function level(LearnerProfile $learner, Topic $topic): string
    {
        return (string) (DB::table('topic_mastery')->where('learner_profile_id', $learner->id)->where('topic_id', $topic->id)->value('level') ?? 'not_started');
    }

    /** After a coaching session: practice evidence. */
    public function afterCoaching(LearnerProfile $learner, Topic $topic): void
    {
        $row = $this->row($learner, $topic);
        $current = $row !== null ? (string) $row->level : 'not_started';
        $recent = DB::table('assessment_responses')->where('learner_profile_id', $learner->id)->where('topic_id', $topic->id)
            ->whereNotNull('coach_session_id')->latest('answered_at')->limit(10)->get(['correct', 'partial', 'answered_at']);
        // Practice on at least 2 different days (sessions are 10 questions, so the last 10 are often one day).
        $days = (int) DB::table('assessment_responses')->where('learner_profile_id', $learner->id)->where('topic_id', $topic->id)->whereNotNull('coach_session_id')
            ->selectRaw('COUNT(DISTINCT DATE(answered_at)) AS d')->value('d');
        $percent = $recent->isEmpty() ? 0 : $recent->sum(fn ($r): float => $r->correct ? 1.0 : (float) $r->partial) / $recent->count() * 100;

        $to = $current === 'not_started' ? 'practising' : $current;
        $reason = 'Practised with the coach';
        if ($recent->count() >= 10 && $days >= 2 && $percent >= $this->settings->int('mastery_confident_percent') && $current === 'practising') {
            $to = 'confident';
            $reason = sprintf('%d%% on the last 10 practice questions, practised on %d days', (int) round($percent), $days);
        }
        // A quick review done through coaching.
        if ($row !== null && $row->review_due && $current === 'mastered') {
            $sessionPercent = $this->lastSessionPercent($learner, $topic);
            $this->clearReview($learner, $topic, $sessionPercent >= $this->settings->int('mastery_check_percent'));
            if ($sessionPercent < $this->settings->int('mastery_check_percent')) {
                $to = 'confident';
                $reason = 'The quick review showed it needs a little more practice';
            }
        }
        $this->move($learner, $topic, $current, $to, $reason, ['practice_percent' => (int) round($percent), 'days' => $days]);
    }

    /** After a topic check or test. */
    public function afterAssessment(AssessmentAttempt $attempt): void
    {
        $learner = LearnerProfile::query()->findOrFail($attempt->learner_profile_id);
        $topic = Topic::query()->findOrFail($attempt->topic_id);
        $row = $this->row($learner, $topic);
        $current = $row !== null ? (string) $row->level : 'not_started';
        $score = (float) $attempt->score;
        $to = $current === 'not_started' ? 'practising' : $current;
        $reason = $attempt->kind === 'test' ? 'Took the topic test' : 'Took the topic check';

        if ($attempt->kind === 'test' && $score >= $this->settings->int('mastery_test_percent')) {
            $to = 'mastered';
            $reason = sprintf('%d%% on the topic test', (int) round($score));
        } elseif ($current === 'confident' && $row?->confident_at !== null
            && Carbon::parse($row->confident_at)->addDays($this->settings->int('mastery_spaced_days'))->lte($attempt->finished_at ?? now())
            && $score >= $this->settings->int('mastery_confident_percent')) {
            $to = 'mastered';
            $reason = sprintf('%d%% on a check %d days after becoming confident', (int) round($score), (int) Carbon::parse($row->confident_at)->diffInDays($attempt->finished_at ?? now()));
        } elseif (in_array($current, ['not_started', 'practising'], true) && $score >= $this->settings->int('mastery_check_percent')) {
            $to = 'confident';
            $reason = sprintf('%d%% on the topic %s', (int) round($score), $attempt->kind);
        }

        if ($row !== null && $row->review_due && $current === 'mastered') {
            $passed = $score >= $this->settings->int('mastery_check_percent');
            $this->clearReview($learner, $topic, $passed);
            if (! $passed) {
                $to = 'confident';
                $reason = 'The quick review showed it needs a little more practice';
            }
        }
        $this->move($learner, $topic, $current, $to, $reason, ['score' => (int) round($score), 'kind' => $attempt->kind]);
    }

    /** Marks mastered topics not practised for the review period (daily). */
    public function flagReviews(): int
    {
        return DB::table('topic_mastery')->where('level', 'mastered')->where('review_due', false)
            ->where('last_practised_at', '<', now()->subWeeks($this->settings->int('mastery_review_weeks')))
            ->update(['review_due' => true, 'updated_at' => now()]);
    }

    /**
     * Every topic in the learner's grade and subjects with its level (for the
     * learner, the parent and, from Sprint 7, the Strength Map).
     *
     * @return array<int, array{level: string, review_due: bool, updated_at: string|null}>
     */
    public function forLearner(LearnerProfile $learner): array
    {
        return DB::table('topic_mastery')->where('learner_profile_id', $learner->id)->get()
            ->mapWithKeys(fn ($r): array => [(int) $r->topic_id => ['level' => (string) $r->level, 'review_due' => (bool) $r->review_due, 'updated_at' => $r->updated_at]])->all();
    }

    private function row(LearnerProfile $learner, Topic $topic): ?object
    {
        return DB::table('topic_mastery')->where('learner_profile_id', $learner->id)->where('topic_id', $topic->id)->first();
    }

    /** @param  array<string, mixed>  $evidence */
    private function move(LearnerProfile $learner, Topic $topic, string $from, string $to, string $reason, array $evidence): void
    {
        $now = now();
        $fields = ['level' => $to, 'evidence' => json_encode($evidence + ['reason' => $reason]), 'last_practised_at' => $now, 'updated_at' => $now];
        if ($to === 'confident' && $from !== 'confident') {
            $fields['confident_at'] = $now;
        }
        if ($to === 'mastered' && $from !== 'mastered') {
            $fields['mastered_at'] = $now;
        }
        DB::table('topic_mastery')->updateOrInsert(['learner_profile_id' => $learner->id, 'topic_id' => $topic->id], $fields + ['created_at' => $now]);
        if ($from === $to) {
            return;
        }
        DB::table('mastery_events')->insert(['learner_profile_id' => $learner->id, 'topic_id' => $topic->id, 'from' => $from === 'not_started' ? null : $from, 'to' => $to, 'reason' => mb_substr($reason, 0, 120), 'created_at' => $now]);
        $this->tickPlan($learner, $topic, $to);
        app(StrengthMap::class)->fromMastery($learner, $topic, $to); // Sprint 7A
        if ($to === 'mastered') {
            $this->rewards($learner, $topic);
        }
    }

    /** Plan: mastered topics are ticked; catch-up items close at confident (§5.3). */
    private function tickPlan(LearnerProfile $learner, Topic $topic, string $level): void
    {
        $plan = DB::table('learner_plans')->where('learner_profile_id', $learner->id)->where('status', 'active')->value('id');
        if ($plan === null) {
            return;
        }
        $kinds = $level === 'mastered' ? ['grade', 'catch_up'] : ($level === 'confident' ? ['catch_up'] : []);
        if ($kinds !== []) {
            DB::table('plan_items')->where('learner_plan_id', $plan)->where('topic_id', $topic->id)->whereIn('kind', $kinds)->where('status', 'todo')
                ->update(['status' => 'done', 'done_at' => now(), 'updated_at' => now()]);
        }
    }

    private function rewards(LearnerProfile $learner, Topic $topic): void
    {
        $mastered = DB::table('topic_mastery')->where('learner_profile_id', $learner->id)->where('level', 'mastered')->count();
        $this->badge($learner, 'first_mastered', ['topic' => $topic->title]);
        $this->avatars->awardMilestone($learner, 'topic_mastered');
        if ($mastered >= 5) {
            $this->badge($learner, 'five_mastered', ['count' => $mastered]);
        }
        // Every topic of this subject in this term mastered.
        $termTopics = Topic::query()->active()->where('grade_id', $topic->grade_id)->where('subject_id', $topic->subject_id)->where('term', $topic->term)->pluck('id');
        $done = DB::table('topic_mastery')->where('learner_profile_id', $learner->id)->whereIn('topic_id', $termTopics)->where('level', 'mastered')->count();
        if ($termTopics->count() > 0 && $done === $termTopics->count()) {
            $this->badge($learner, 'term_complete', ['term' => $topic->term]);
        }
    }

    /** @param  array<string, mixed>  $context */
    public function badge(LearnerProfile $learner, string $key, array $context = []): bool
    {
        $badge = DB::table('badges')->where('key', $key)->where('active', true)->first();
        if ($badge === null) {
            return false;
        }

        $new = DB::table('learner_badges')->insertOrIgnore(['learner_profile_id' => $learner->id, 'badge_id' => $badge->id, 'context' => json_encode($context), 'earned_at' => now()]) === 1;
        if ($new) {
            app(Notifier::class)->send($learner, 'new_badge', ['title' => "New badge: {$badge->name}", 'body' => (string) $badge->description, 'url' => '/learn/me']);
        }

        return $new;
    }

    private function clearReview(LearnerProfile $learner, Topic $topic, bool $passed): void
    {
        DB::table('topic_mastery')->where('learner_profile_id', $learner->id)->where('topic_id', $topic->id)->update(['review_due' => false, 'updated_at' => now()]);
        if ($passed) {
            DB::table('mastery_events')->insert(['learner_profile_id' => $learner->id, 'topic_id' => $topic->id, 'from' => 'mastered', 'to' => 'mastered', 'reason' => 'Quick review done: still mastered', 'created_at' => now()]);
        }
    }

    private function lastSessionPercent(LearnerProfile $learner, Topic $topic): float
    {
        $session = DB::table('coach_sessions')->where('learner_profile_id', $learner->id)->where('topic_id', $topic->id)->where('status', 'done')->latest('id')->value('id');
        $answers = DB::table('assessment_responses')->where('coach_session_id', $session)->get(['correct', 'partial']);

        return $answers->isEmpty() ? 0.0 : $answers->sum(fn ($r): float => $r->correct ? 1.0 : (float) $r->partial) / $answers->count() * 100;
    }
}
