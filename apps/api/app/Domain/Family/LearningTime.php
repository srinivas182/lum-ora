<?php

declare(strict_types=1);

namespace App\Domain\Family;

use App\Domain\Platform\PlatformSettings;
use App\Domain\Progress\LearningDays;
use App\Models\LearnerProfile;
use Illuminate\Support\Facades\DB;

/**
 * Parent time controls (Sprint 6D), checked on the server so they hold on
 * the website and both apps: a daily learning-time limit and a bedtime
 * (learning rests from bedtime until 05:00 SAST). Sprint 11B adds gentle
 * break reminders (advice, never a lock-out).
 */
final class LearningTime
{
    public const MORNING = '05:00';

    public function __construct(private readonly PlatformSettings $settings) {}

    /** Sprint 11B (S11-4): minutes of learning before Lumi suggests a break; 0 = off. */
    public function breakEvery(LearnerProfile $learner): int
    {
        return $learner->break_minutes ?? $this->worldBreak($learner);
    }

    /** The world's default from HQ → Settings. */
    public function worldBreak(LearnerProfile $learner): int
    {
        return $this->settings->int('break_minutes_'.$learner->world()->value);
    }

    /** @return array{resting: bool, reason: string|null, message: string|null, minutes_today: int, limit: int|null, bedtime: string|null, break_every: int} */
    public function status(LearnerProfile $learner): array
    {
        $now = now(LearningDays::ZONE);
        $minutes = (int) ceil((int) DB::table('learning_days')->where('learner_profile_id', $learner->id)->where('date', $now->toDateString())->value('seconds') / 60);
        $reason = null;
        if ($learner->bedtime !== null) {
            $hm = $now->format('H:i');
            $afterBed = $learner->bedtime > self::MORNING ? ($hm >= $learner->bedtime || $hm < self::MORNING) : ($hm >= $learner->bedtime && $hm < self::MORNING);
            if ($afterBed) {
                $reason = 'bedtime';
            }
        }
        if ($reason === null && $learner->daily_minutes !== null && $minutes >= $learner->daily_minutes) {
            $reason = 'limit';
        }

        return [
            'resting' => $reason !== null,
            'reason' => $reason,
            'message' => $reason === null ? null : 'Time to rest. See you tomorrow!',
            'minutes_today' => $minutes,
            'limit' => $learner->daily_minutes,
            'bedtime' => $learner->bedtime,
            'break_every' => $this->breakEvery($learner),
        ];
    }
}
