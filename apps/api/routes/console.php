<?php

use App\Domain\Access\Role;
use App\Domain\Billing\BillingService;
use App\Domain\Content\ContentCoverage;
use App\Domain\Identity\TokenIssuer;
use App\Models\LearnerProfile;
use App\Models\MessageLog;
use App\Models\OtpChallenge;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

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

// Billing: missed renewals, payment reminders, end of grace, price-change notices.
Schedule::call(fn () => app(BillingService::class)->sweep())
    ->name('billing-sweep')->dailyAt('07:15')->withoutOverlapping();

/*
| First HQ admin. Run on the server only: php artisan lumora:hq-admin you@lumora.co.za
| Prints a one-time password; the admin enrols two-factor sign-in at first login.
*/
Artisan::command('lumora:hq-admin {email} {--name=Lumora HQ}', function (string $email): int {
    $email = mb_strtolower(trim($email));
    if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $this->error('Enter a valid email address.');

        return 1;
    }

    $password = Str::password(20);
    $user = User::query()->firstOrNew(['email' => $email]);
    $user->fill(['name' => $user->exists ? $user->name : (string) $this->option('name'), 'password' => $password, 'status' => 'active'])->save();
    $user->forceFill(['email_verified_at' => now(), 'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
    $user->syncRoles([Role::HqAdmin->value]);
    activity('staff')->performedOn($user)->event('admin_created')->withProperties(['via' => 'console'])->log('HQ admin created from the server console');

    $this->info("HQ admin ready: {$email}");
    $this->line("One-time password: {$password}");
    $this->line('Sign in at /hq/sign-in, enrol two-factor sign-in, then change this password.');

    return 0;
})->purpose('Create or reset the first Lumora HQ admin');

// Content engine (Sprint 3B): top up topics below the target question count,
// priority subjects first, within the monthly AI budget.
Artisan::command('content:top-up {--limit=25} {--language=en}', function (ContentCoverage $coverage): void {
    $this->info('Queued '.$coverage->topUp((int) $this->option('limit'), (string) $this->option('language')).' topics.');
})->purpose('Queue content generation for topics below target');
Schedule::command('content:top-up')->dailyAt('01:30')->withoutOverlapping();
