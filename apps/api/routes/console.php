<?php

use App\Domain\Access\Role;
use App\Domain\Assessment\ExamEngine;
use App\Domain\Billing\BillingService;
use App\Domain\Bursaries\Bursaries;
use App\Domain\Content\ContentCoverage;
use App\Domain\Identity\TokenIssuer;
use App\Domain\Lessons\HelpNow;
use App\Domain\Lessons\LessonBooking;
use App\Domain\Lessons\LessonMoney;
use App\Domain\Mastery\MasteryService;
use App\Domain\Notifications\Notifier;
use App\Domain\Plan\PlanGenerator;
use App\Domain\Safety\SafetyQueue;
use App\Domain\Talks\CareerTalks;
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
// Sprint 6E: Peach renewals are charged by Lumora, before the sweep looks for missed renewals.
Schedule::call(fn () => app(BillingService::class)->chargeRenewals())
    ->name('billing-charge-renewals')->dailyAt('06:45')->withoutOverlapping();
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

// Personal plans (Sprint 3D): move every plan on when a new school term starts.
Artisan::command('plans:refresh', function (PlanGenerator $plans): void {
    $n = 0;
    LearnerProfile::query()->whereNotNull('onboarded_at')->whereHas('plans', fn ($q) => $q->where('status', 'active'))
        ->chunkById(200, function ($learners) use ($plans, &$n): void {
            foreach ($learners as $learner) {
                $n += $plans->refreshIfTermChanged($learner) ? 1 : 0;
            }
        });
    $this->info("Moved {$n} plans to the new term.");
})->purpose('Regenerate plans when the school term or grade changes');
Schedule::command('plans:refresh')->dailyAt('00:40')->withoutOverlapping();

// Mastery (Sprint 4D): mastered topics not practised for a while ask for a quick review.
Schedule::call(fn () => app(MasteryService::class)->flagReviews())->name('mastery-reviews')->dailyAt('02:40');

Schedule::command('lum:prune')->hourly()->name('lum-prune')->withoutOverlapping();
Schedule::command('strengths:snapshot')->monthlyOn(1, '02:50')->name('strength-snapshots')->withoutOverlapping();
Schedule::command('spark-cards:top-up')->weeklyOn(1, '03:50')->name('spark-cards-top-up')->withoutOverlapping();
Schedule::command('discovery:top-up')->weeklyOn(1, '03:30')->name('discovery-top-up')->withoutOverlapping();
Schedule::command('glossary:build')->weeklyOn(0, '03:10')->name('glossary-build')->withoutOverlapping();
Schedule::call(fn () => app(Notifier::class)->releaseHeld())->name('notifications-release')->everyFiveMinutes();
Schedule::command('notifications:daily reminders')->dailyAt('16:00')->timezone('Africa/Johannesburg')->name('lesson-reminders')->withoutOverlapping();
Schedule::command('notifications:daily birthdays')->dailyAt('06:30')->timezone('Africa/Johannesburg')->name('turning-14')->withoutOverlapping();
Schedule::command('notifications:weekly-summary')->hourly()->sundays()->timezone('Africa/Johannesburg')->name('weekly-summary')->withoutOverlapping();
Schedule::call(fn () => app(LessonMoney::class)->sweep())->name('lesson-money')->hourly()->withoutOverlapping();
Schedule::call(fn () => app(LessonMoney::class)->buildPayouts())->name('teacher-payouts')->monthlyOn(1, '06:00')->timezone('Africa/Johannesburg');
Schedule::call(fn () => app(LessonBooking::class)->sweep())->name('lesson-requests-expire')->everyFifteenMinutes()->withoutOverlapping();
Schedule::call(fn () => app(Bursaries::class)->sendReminders())->name('bursary-reminders')->dailyAt('08:00')->timezone('Africa/Johannesburg')->withoutOverlapping();
Schedule::command('careers:top-up --limit=25')->dailyAt('04:10')->name('careers-top-up')->withoutOverlapping();
Schedule::command('careers:recheck --limit=25')->weeklyOn(2, '04:20')->name('careers-recheck')->withoutOverlapping();
Schedule::command('career-videos:run')->everyTenMinutes()->name('career-videos')->withoutOverlapping();

// Sprint 11D: new flags reach the Trust & Safety queue every 10 minutes (and when HQ opens it).
Schedule::call(fn () => app(SafetyQueue::class)->sync())
    ->name('safety-sync')->everyTenMinutes()->withoutOverlapping();

// Sprint 18A: lapse Help Now requests nobody took within 3 minutes (nothing is charged).
Schedule::call(fn () => app(HelpNow::class)->sweep())->everyMinute()->name('help-now-sweep')->withoutOverlapping();

// Sprint 18B: hand in exam papers whose time ran out.
Schedule::call(fn () => app(ExamEngine::class)->sweep())->everyFiveMinutes()->name('exam-sweep')->withoutOverlapping();

// Sprint 22A: Career Talk reminders (24 hours and 15 minutes before) and ending finished talks.
Schedule::call(fn () => app(CareerTalks::class)->tick())->name('career-talks-tick')->everyFiveMinutes()->withoutOverlapping();
