<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Consent\ConsentLedger;
use App\Models\Consent;
use App\Models\DataExportRequest;
use App\Models\LearnerProfile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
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

            $export->forceFill(['status' => 'ready', 'file_path' => $path, 'ready_at' => now(), 'expires_at' => now()->addDays(DataExportRequest::KEEP_DAYS)])->save();
        } catch (Throwable $e) {
            $export->forceFill(['status' => 'failed'])->save();
            report($e);
        }
    }
}
