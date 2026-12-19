<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Family\ParentDashboard;
use App\Domain\Notifications\Notifier;
use App\Domain\Platform\PlatformSettings;
use App\Domain\Progress\LearningDays;
use App\Domain\Strengths\SparkCards;
use App\Models\LearnerProfile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\URL;

/**
 * The weekly summary for parents (Sprint 6D, §5.3): on Sunday evening, per
 * child, the learning days, one win and one topic to help with, with a link.
 * WhatsApp with an approved template, else SMS or e-mail; one tap to stop.
 * Runs hourly on Sundays and sends at the hour HQ chose (default 18:00 SAST).
 */
final class WeeklySummary extends Command
{
    protected $signature = 'notifications:weekly-summary {--now : send regardless of day and hour}';

    protected $description = 'Send each parent the weekly summary for each child';

    public function handle(Notifier $notifier, ParentDashboard $dashboard, PlatformSettings $settings, SparkCards $sparks): int
    {
        $local = now(LearningDays::ZONE);
        if (! $this->option('now') && ($local->dayOfWeek !== 0 || $local->hour !== $settings->int('weekly_summary_hour'))) {
            return self::SUCCESS;
        }
        $sent = 0;
        LearnerProfile::query()->whereNotNull('onboarded_at')->with('guardian')->chunkById(100, function ($learners) use ($notifier, $dashboard, $sparks, &$sent): void {
            foreach ($learners as $learner) {
                $parent = $learner->guardian;
                if ($parent === null) {
                    continue;
                }
                $d = $dashboard->child($learner);
                $name = $learner->first_name;
                $days = (int) $d['week']['days'];
                $win = isset($d['mastery_changes'][0]) && $d['mastery_changes'][0]['to'] === 'mastered' ? "mastered {$d['mastery_changes'][0]['title']}" : ($days > 0 ? 'kept learning' : 'can start fresh this week');
                $help = $d['weak'][0]['title'] ?? null;
                $link = url("/parent/children/{$learner->uuid}");
                $stop = URL::signedRoute('notifications.stop', ['user' => $parent->id, 'type' => 'weekly_summary']);
                $body = "{$name}'s week: {$days} of {$d['week']['goal']} learning days, and {$name} {$win}."
                    .($help !== null ? " One topic to help with: {$help}." : '')." See more: {$link}\nStop these summaries: {$stop}";
                $bodyZu = "Isonto lika-{$name}: izinsuku zokufunda ezingu-{$days} kwezingu-{$d['week']['goal']}."
                    .($help !== null ? " Isihloko sokusiza ngaso: {$help}." : '')." Bona okwengeziwe: {$link}\nMisa lezi zifinyezo: {$stop}";
                $notifier->send($parent, 'weekly_summary', [
                    'title' => "{$name}'s week in Lumora", 'body' => $body,
                    'title_zu' => "Isonto lika-{$name} ku-Lumora", 'body_zu' => $bodyZu,
                    'url' => "/parent/children/{$learner->uuid}",
                    // Template body parameters, in this order: {{1}} child, {{2}} days, {{3}} goal, {{4}} win, {{5}} topic to help with, {{6}} link.
                    'params' => [$name, (string) $days, (string) $d['week']['goal'], $win, $help ?? '-', $link],
                ]);
                $sent++;
                // Sprint 7D: for ages 1–7, one Spark Card question with Yes / Not this week buttons.
                if ($sparks->eligible($learner)) {
                    $sparks->sendQuestion($learner, $parent);
                }
            }
        });
        $this->info("Sent {$sent} summaries.");

        return self::SUCCESS;
    }
}
