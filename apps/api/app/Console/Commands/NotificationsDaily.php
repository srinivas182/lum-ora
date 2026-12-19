<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Learners\AgeWorld;
use App\Domain\Notifications\Notifier;
use App\Domain\Progress\LearningDays;
use App\Models\LearnerProfile;
use Illuminate\Console\Command;

/**
 * Daily learner messages (Sprint 6C):
 * - "reminders" (16:00 SAST): a gentle nudge for learners with a plan who
 *   haven't learned yet today and learned in the last two weeks. Never a streak.
 * - "birthdays" (06:30 SAST): on turning 14, Lum AI chats become private; the
 *   learner and their parent are told.
 */
final class NotificationsDaily extends Command
{
    protected $signature = 'notifications:daily {what : reminders or birthdays}';

    protected $description = 'Send the daily learning reminders or the turning-14 privacy notices';

    public function handle(Notifier $notifier): int
    {
        $today = now(LearningDays::ZONE)->toDateString();
        $count = 0;
        if ($this->argument('what') === 'reminders') {
            LearnerProfile::query()->whereNotNull('onboarded_at')
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('learner_plans')->whereColumn('learner_plans.learner_profile_id', 'learner_profiles.id')->where('status', 'active'))
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('learning_days')->whereColumn('learning_days.learner_profile_id', 'learner_profiles.id')->where('date', '>=', now(LearningDays::ZONE)->subDays(14)->toDateString()))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('learning_days')->whereColumn('learning_days.learner_profile_id', 'learner_profiles.id')->where('date', $today))
                ->chunkById(200, function ($learners) use ($notifier, &$count): void {
                    foreach ($learners as $learner) {
                        $little = $learner->world() === AgeWorld::Little;
                        $notifier->send($learner, 'lesson_reminder', [
                            'title' => $little ? 'Lumi wants to play!' : 'A few minutes with Lumi?',
                            'body' => $little ? 'Come and learn something fun with Lumi.' : 'Your next topic is ready when you are.',
                            'title_zu' => $little ? 'ULumi ufuna ukudlala!' : 'Imizuzu embalwa noLumi?',
                            'body_zu' => $little ? 'Woza ufunde okuthile okumnandi noLumi.' : 'Isihloko sakho esilandelayo silindile.',
                            'url' => '/learn/home',
                        ]);
                        $count++;
                    }
                });
        } else {
            $birthday = now(LearningDays::ZONE)->subYears(14);
            LearnerProfile::query()->whereMonth('date_of_birth', $birthday->month)->whereDay('date_of_birth', $birthday->day)->whereYear('date_of_birth', $birthday->year)
                ->each(function (LearnerProfile $learner) use ($notifier, &$count): void {
                    $notifier->send($learner, 'chats_private', ['title' => 'Your Lumi chats are now private', 'body' => 'Happy birthday! From today, only you can read your chats with Lumi. If something you write suggests you need support, your grown-up is still told, without your words.', 'url' => '/learn/me']);
                    if ($learner->guardian !== null) {
                        $notifier->send($learner->guardian, 'chats_private_parent', ['title' => "{$learner->first_name}’s Lumi chats are now private", 'body' => "{$learner->first_name} turned 14 today. Their chats with Lumi are now private. You still see how much they use Lumi, and you are alerted if anything suggests they need support.", 'url' => "/parent/children/{$learner->uuid}"]);
                    }
                    activity('privacy')->performedOn($learner)->event('chats_private')->log('Learner turned 14: Lum AI chats private');
                    $count++;
                });
        }
        $this->info("Sent {$count}.");

        return self::SUCCESS;
    }
}
