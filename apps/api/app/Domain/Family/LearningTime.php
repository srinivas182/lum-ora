<?php

declare(strict_types=1);

namespace App\Domain\Family;

use App\Domain\Progress\LearningDays;
use App\Models\LearnerProfile;
use Illuminate\Support\Facades\DB;

/**
 * Parent time controls (Sprint 6D), checked on the server so they hold on
 * the website and both apps: a daily learning-time limit and a bedtime
 * (learning rests from bedtime until 05:00 SAST).
 */
final class LearningTime
{
    public const MORNING = '05:00';

    /** @return array{resting: bool, reason: string|null, message: string|null, minutes_today: int, limit: int|null, bedtime: string|null} */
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
        ];
    }
}
