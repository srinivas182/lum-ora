<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Consent\ConsentLedger;
use App\Domain\Learners\DataExportPdf;
use App\Domain\Strengths\StrengthMap;
use App\Models\Consent;
use App\Models\DataExportRequest;
use App\Models\LearnerProfile;
use App\Models\Payment;
use App\Models\Subscription;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Throwable;

/**
 * Builds the data export for one learner: profile, consent history and the
 * activity recorded about the profile. Grows as later sprints add data
 * (progress, Strength Map, portfolio). Stored on the private disk.
 */
final class BuildDataExport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly string $exportId) {}

    public function handle(ConsentLedger $consents): void
    {
        $export = DataExportRequest::query()->find($this->exportId);
        $learner = $export !== null ? LearnerProfile::withTrashed()->with('grade')->find($export->learner_profile_id) : null;
        if ($export === null || $learner === null) {
            return;
        }

        try {
            $data = [
                'generated_at' => now()->toIso8601String(),
                'about' => 'Personal information Lumora holds about this learner, exported at the request of their parent or guardian (POPIA section 23).',
                'profile' => [
                    'first_name' => $learner->first_name,
                    'display_name' => $learner->display_name,
                    'date_of_birth' => $learner->date_of_birth->toDateString(),
                    'age_world' => $learner->world()->toArray(),
                    'grade' => $learner->grade?->only(['code', 'name']),
                    'home_language' => $learner->home_language,
                    'province' => $learner->province,
                    'avatar' => $learner->avatar,
                    'has_own_login' => $learner->user_id !== null,
                    'created_at' => $learner->created_at?->toIso8601String(),
                ],
                'consent_current' => $consents->current($learner),
                'consent_history' => $consents->history($learner)->map(fn (Consent $c): array => [
                    'purpose' => $c->purpose->value,
                    'granted' => $c->granted,
                    'policy_version' => $c->policy_version,
                    'recorded_at' => $c->recorded_at->toIso8601String(),
                    'channel' => $c->channel,
                ])->all(),
                'avatar_items' => DB::table('learner_avatar_items')
                    ->join('avatar_items', 'avatar_items.id', '=', 'learner_avatar_items.avatar_item_id')
                    ->where('learner_profile_id', $learner->id)->orderBy('earned_at')
                    ->get(['avatar_items.name', 'learner_avatar_items.source', 'learner_avatar_items.earned_at'])
                    ->map(fn ($r): array => ['name' => $r->name, 'source' => $r->source, 'earned_at' => (string) $r->earned_at])->all(),
                'subscriptions' => Subscription::query()->with(['plan', 'payments'])->where('learner_profile_id', $learner->id)->orderBy('id')->get()
                    ->map(fn (Subscription $s): array => [
                        'plan' => $s->plan->name,
                        'source' => $s->source->value,
                        'status' => $s->status->value,
                        'period_end' => $s->current_period_end?->toIso8601String(),
                        'payments' => $s->payments->map(fn (Payment $p): array => [
                            'receipt_number' => $p->receipt_number,
                            'paid_at' => $p->paid_at?->toIso8601String(),
                            'amount' => 'R'.number_format($p->amount_cents / 100, 2),
                            'refunded' => 'R'.number_format($p->refunded_cents / 100, 2),
                        ])->all(),
                    ])->all(),
                // Sprint 7A: the Strength Map and every piece of evidence behind it.
                'strength_map' => [
                    'evidence' => DB::table('strength_evidence')->join('strength_areas', 'strength_areas.id', '=', 'strength_evidence.strength_area_id')
                        ->where('strength_evidence.learner_profile_id', $learner->id)->orderBy('strength_evidence.observed_at')
                        ->get(['strength_areas.key as area', 'strength_evidence.kind', 'strength_evidence.value', 'strength_evidence.source', 'strength_evidence.note', 'strength_evidence.observed_at'])
                        ->map(fn ($r): array => (array) $r)->all(),
                    'snapshots' => app(StrengthMap::class)->history($learner),
                ],
                // Sprints 3–5: what the learner chose, did and achieved.
                'learning' => [
                    'goals' => DB::table('learner_goals')->where('learner_profile_id', $learner->id)->orderBy('id')->get(['goal_key', 'text'])->map(fn ($r): array => (array) $r)->all(),
                    'subjects' => DB::table('learner_subjects')->join('subjects', 'subjects.id', '=', 'learner_subjects.subject_id')->where('learner_subjects.learner_profile_id', $learner->id)->pluck('subjects.name')->all(),
                    'daily_target' => $learner->daily_target,
                    'weekly_goal' => $learner->weekly_goal,
                    'topic_mastery' => DB::table('topic_mastery')->join('topics', 'topics.id', '=', 'topic_mastery.topic_id')->where('topic_mastery.learner_profile_id', $learner->id)
                        ->orderBy('topics.title')->get(['topics.title', 'topic_mastery.level', 'topic_mastery.updated_at'])->map(fn ($r): array => ['topic' => $r->title, 'level' => $r->level, 'updated_at' => (string) $r->updated_at])->all(),
                    'mastery_history' => DB::table('mastery_events')->join('topics', 'topics.id', '=', 'mastery_events.topic_id')->where('mastery_events.learner_profile_id', $learner->id)
                        ->orderBy('mastery_events.id')->get(['topics.title', 'mastery_events.from', 'mastery_events.to', 'mastery_events.reason', 'mastery_events.created_at'])->map(fn ($r): array => (array) $r)->all(),
                    'badges' => DB::table('learner_badges')->join('badges', 'badges.id', '=', 'learner_badges.badge_id')->where('learner_badges.learner_profile_id', $learner->id)->get(['badges.name', 'learner_badges.earned_at'])->map(fn ($r): array => (array) $r)->all(),
                    'coaching_sessions' => DB::table('coach_sessions')->join('topics', 'topics.id', '=', 'coach_sessions.topic_id')->where('coach_sessions.learner_profile_id', $learner->id)
                        ->orderBy('coach_sessions.id')->get(['topics.title', 'coach_sessions.status', 'coach_sessions.started_at', 'coach_sessions.finished_at', 'coach_sessions.summary'])
                        ->map(fn ($r): array => ['topic' => $r->title, 'status' => $r->status, 'started_at' => (string) $r->started_at, 'finished_at' => $r->finished_at, 'summary' => json_decode((string) $r->summary, true)])->all(),
                    'checks_and_tests' => DB::table('assessment_attempts')->join('topics', 'topics.id', '=', 'assessment_attempts.topic_id')->where('assessment_attempts.learner_profile_id', $learner->id)
                        ->orderBy('assessment_attempts.id')->get(['topics.title', 'assessment_attempts.kind', 'assessment_attempts.score', 'assessment_attempts.finished_at'])->map(fn ($r): array => (array) $r)->all(),
                    'answers' => DB::table('assessment_responses')->join('topics', 'topics.id', '=', 'assessment_responses.topic_id')->where('assessment_responses.learner_profile_id', $learner->id)
                        ->orderBy('assessment_responses.id')->get(['topics.title', 'assessment_responses.response', 'assessment_responses.correct', 'assessment_responses.answered_at'])
                        ->map(fn ($r): array => ['topic' => $r->title, 'response' => json_decode((string) $r->response, true), 'correct' => (bool) $r->correct, 'answered_at' => (string) $r->answered_at])->all(),
                    'lum_ai_conversations' => DB::table('ai_conversations')->where('learner_profile_id', $learner->id)->orderBy('id')->get(['id', 'context_type', 'saved', 'created_at'])
                        ->map(fn ($c): array => ['started_at' => (string) $c->created_at, 'about' => $c->context_type, 'saved' => (bool) $c->saved,
                            'messages' => DB::table('ai_messages')->where('ai_conversation_id', $c->id)->orderBy('id')->get(['role', 'text', 'input', 'created_at'])->map(fn ($m): array => (array) $m)->all()])->all(),
                    'learning_days' => DB::table('learning_days')->where('learner_profile_id', $learner->id)->orderBy('date')->get(['date', 'items', 'seconds'])->map(fn ($r): array => (array) $r)->all(),
                ],
                'activity' => Activity::query()
                    ->where('subject_type', $learner->getMorphClass())
                    ->where('subject_id', $learner->id)
                    ->orderBy('created_at')
                    ->get(['log_name', 'event', 'description', 'created_at'])
                    ->map(fn (Activity $a): array => ['area' => $a->log_name, 'event' => $a->event, 'what' => $a->description, 'when' => $a->created_at?->toIso8601String()])
                    ->all(),
            ];

            $path = "exports/{$export->id}.json";
            Storage::disk('local')->put($path, (string) json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            // A readable copy for parents (same name, .pdf).
            Storage::disk('local')->put("exports/{$export->id}.pdf", app(DataExportPdf::class)->render($data));

            $export->forceFill(['status' => 'ready', 'file_path' => $path, 'ready_at' => now(), 'expires_at' => now()->addDays(DataExportRequest::KEEP_DAYS)])->save();
        } catch (Throwable $e) {
            $export->forceFill(['status' => 'failed'])->save();
            report($e);
        }
    }
}
