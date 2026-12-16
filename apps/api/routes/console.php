<?php

use App\Domain\Identity\TokenIssuer;
use App\Models\LearnerProfile;
use App\Models\MessageLog;
use App\Models\OtpChallenge;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

/*
| Housekeeping. The scheduler runs inside the queue worker container
| (php artisan schedule:work) on staging and production.
*/

// One-time codes after 30 days, delivery logs after 180 days.
Schedule::command('model:prune', ['--model' => [OtpChallenge::class, MessageLog::class]])->daily()->at('02:10');

// App tokens not used for 30 days.
Schedule::call(function (): void {
    DB::table('personal_access_tokens')
        ->whereRaw('COALESCE(last_used_at, created_at) < ?', [now()->subDays(TokenIssuer::UNUSED_DAYS)])
        ->delete();
})->name('prune-stale-tokens')->daily()->at('02:20');

// Child profiles closed more than 30 days ago are removed for good (POPIA).
Schedule::call(function (): void {
    LearnerProfile::onlyTrashed()
        ->where('deleted_at', '<', now()->subDays(LearnerProfile::RESTORE_DAYS))
        ->each(function (LearnerProfile $learner): void {
            activity('privacy')->withProperties(['learner' => $learner->uuid])->event('purged')->log('Closed learner profile permanently deleted');
            $learner->forceDelete();
        });
})->name('purge-closed-learners')->daily()->at('02:30');
