<?php

declare(strict_types=1);

namespace App\Domain\Family;

use App\Domain\Home\LearnerHome;
use App\Domain\Learners\AgeWorld;
use App\Domain\Mastery\MasteryService;
use App\Domain\Progress\LearningDays;
use App\Domain\Wallet\FamilyWallet;
use App\Models\LearnerProfile;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The parent dashboard (Sprint 6D, §5.2): a family overview and, per child,
 * this week, mastery changes, mastery by subject, weak topics with a tip to
 * help at home, Lum AI use (chats only under 14) and the controls.
 * Numbers are for the parent; children never see percentages.
 */
final class ParentDashboard
{
    public function __construct(
        private readonly LearningDays $days,
        private readonly MasteryService $mastery,
        private readonly LearnerHome $home,
        private readonly HomeTips $tips,
        private readonly LearningTime $time,
        private readonly Approvals $approvals,
    ) {}

    /** @return array<string, mixed> */
    public function family(User $parent): array
    {
        $children = LearnerProfile::query()->where('guardian_user_id', $parent->id)->orderBy('date_of_birth')->get();

        return [
            'children' => $children->map(fn (LearnerProfile $c): array => ['uuid' => $c->uuid, 'first_name' => $c->first_name, 'world' => $c->world()->value] + $this->week($c)
                + ['alerts' => DB::table('ai_conversations')->where('learner_profile_id', $c->id)->where('flagged', true)->whereNull('reviewed_at')->where('created_at', '>=', now()->subDays(7))->count()])->all(),
            'approvals' => $this->approvals->pendingFor($parent),
            // Sprint 17A: the family lesson wallet.
            'wallet_cents' => app(FamilyWallet::class)->balance($parent),
        ];
    }

    /** @return array<string, mixed> */
    public function child(LearnerProfile $learner): array
    {
        $monday = now(LearningDays::ZONE)->startOfWeek();
        $levels = $this->mastery->forLearner($learner);
        $ids = array_keys($levels);
        $topics = Topic::query()->with('subject:id,name,code')->whereIn('id', $ids)->get(['id', 'uuid', 'title', 'term', 'subject_id'])->keyBy('id');
        $bySubject = collect($levels)
            ->map(fn (array $l, int $id): array => ['subject' => $topics->get($id)?->subject->name ?? 'Other', 'level' => $l['level']])
            ->groupBy('subject')
            ->map(fn ($rows, string $subject): array => ['subject' => $subject, 'practising' => $rows->where('level', 'practising')->count(), 'confident' => $rows->where('level', 'confident')->count(), 'mastered' => $rows->where('level', 'mastered')->count()])
            ->values()->all();
        $language = $learner->guardian?->locale === 'zu' ? 'zu' : 'en';
        $weak = array_map(function (array $w) use ($learner, $language): array {
            $topic = Topic::query()->where('uuid', $w['topic'])->first(['id', 'title']);

            return $w + ['tip' => $topic ? $this->tips->for($topic->id, $topic->title, $learner->first_name, $language) : null];
        }, $this->home->weak($learner, $levels, $topics));
        $private = $learner->world() === AgeWorld::Future;

        return [
            'learner' => ['uuid' => $learner->uuid, 'first_name' => $learner->first_name, 'world' => $learner->world()->value],
            'week' => $this->week($learner),
            'mastery_changes' => DB::table('mastery_events')->join('topics', 'topics.id', '=', 'mastery_events.topic_id')
                ->where('mastery_events.learner_profile_id', $learner->id)->where('mastery_events.created_at', '>=', $monday->utc())->whereColumn('mastery_events.from', '!=', 'mastery_events.to')
                ->orderByDesc('mastery_events.id')->limit(12)->get(['topics.title', 'mastery_events.from', 'mastery_events.to', 'mastery_events.reason'])->map(fn (object $e): array => (array) $e)->all(),
            'by_subject' => $bySubject,
            'weak' => $weak,
            'lum' => [
                'enabled' => $learner->lum_enabled,
                'messages_this_week' => DB::table('ai_messages')->where('learner_profile_id', $learner->id)->where('role', 'learner')->where('created_at', '>=', $monday->utc())->count(),
                'topics' => $private ? [] : DB::table('ai_conversations')->join('topics', 'topics.id', '=', 'ai_conversations.topic_id')->where('ai_conversations.learner_profile_id', $learner->id)
                    ->where('ai_conversations.created_at', '>=', $monday->utc())->distinct()->limit(8)->pluck('topics.title')->all(),
                'safety_alerts' => DB::table('ai_conversations')->where('learner_profile_id', $learner->id)->where('flagged', true)->where('created_at', '>=', now()->subDays(30))->count(),
                'private' => $private,
            ],
            'controls' => ['daily_minutes' => $learner->daily_minutes, 'bedtime' => $learner->bedtime, 'lum_enabled' => $learner->lum_enabled,
                'break_minutes' => $learner->break_minutes, 'break_default' => $this->time->worldBreak($learner)] + ['now' => $this->time->status($learner)],
            'approvals' => $this->childApprovals($learner),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function childApprovals(LearnerProfile $learner): array
    {
        $guardian = $learner->guardian;
        if ($guardian === null) {
            return [];
        }

        return array_values(array_filter($this->approvals->pendingFor($guardian), fn (array $a): bool => $a['learner'] === $learner->uuid));
    }

    /** @return array{days: int, goal: int, minutes: int, sessions: int, mastered: int} */
    private function week(LearnerProfile $learner): array
    {
        $monday = now(LearningDays::ZONE)->startOfWeek();
        $week = $this->days->week($learner);

        return [
            'days' => count($week['days']),
            'goal' => $week['goal'],
            'minutes' => (int) ceil((int) DB::table('learning_days')->where('learner_profile_id', $learner->id)->where('date', '>=', $monday->toDateString())->sum('seconds') / 60),
            'sessions' => DB::table('coach_sessions')->where('learner_profile_id', $learner->id)->where('status', 'done')->where('finished_at', '>=', $monday->utc())->count()
                + DB::table('assessment_attempts')->where('learner_profile_id', $learner->id)->where('status', 'done')->where('finished_at', '>=', $monday->utc())->count(),
            'mastered' => count($week['mastered']),
        ];
    }
}
