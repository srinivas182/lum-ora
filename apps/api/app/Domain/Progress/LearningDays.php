<?php

declare(strict_types=1);

namespace App\Domain\Progress;

use App\Models\LearnerProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The consistency calendar (Sprint 5B, S5-2): learning days against a weekly
 * goal. Nothing is lost for a missed day and there is no consecutive-day
 * counter anywhere.
 */
final class LearningDays
{
    public const ZONE = 'Africa/Johannesburg';

    /** Answers needed for a day to count when nothing was finished. */
    public const MIN_ITEMS = 3;

    /** One answered question (time capped at 5 minutes so a forgotten tab doesn't count). */
    public function answered(int $learnerId, ?\DateTimeInterface $at, ?int $ms): void
    {
        $this->bump($learnerId, $at, ['items' => 1, 'seconds' => intdiv(min(max($ms ?? 0, 0), 300_000), 1000)]);
    }

    /** A round of an early learning game (Sprint 11A): its answers and time (capped at 20 minutes), and it counts as finished. */
    public function played(int $learnerId, int $items, int $seconds, ?\DateTimeInterface $at = null): void
    {
        $this->bump($learnerId, $at, ['items' => max(0, $items), 'seconds' => min(max($seconds, 0), 1200)], true);
    }

    /** A coaching session, check or test was finished. */
    public function completed(int $learnerId, ?\DateTimeInterface $at = null): void
    {
        $this->bump($learnerId, $at, [], true);
    }

    /**
     * @return array<string, mixed>
     */
    public function month(LearnerProfile $learner, string $month): array
    {
        $start = CarbonImmutable::createFromFormat('!Y-m', $month, self::ZONE) ?: CarbonImmutable::now(self::ZONE)->startOfMonth();
        $days = DB::table('learning_days')->where('learner_profile_id', $learner->id)
            ->whereBetween('date', [$start->toDateString(), $start->endOfMonth()->toDateString()])->orderBy('date')->get();

        return [
            'month' => $start->format('Y-m'),
            'days' => $days->filter(fn (object $d): bool => $this->counts($d))
                ->map(fn (object $d): array => ['date' => (string) $d->date, 'minutes' => (int) ceil($d->seconds / 60), 'items' => (int) $d->items])->values()->all(),
            'week' => $this->week($learner),
        ];
    }

    /**
     * This week (Monday to Sunday, SAST): days learned against the goal, and topics mastered.
     *
     * @return array{goal: int, days: list<string>, met: bool, mastered: list<string>}
     */
    public function week(LearnerProfile $learner): array
    {
        $monday = CarbonImmutable::now(self::ZONE)->startOfWeek();
        $days = DB::table('learning_days')->where('learner_profile_id', $learner->id)
            ->whereBetween('date', [$monday->toDateString(), $monday->addDays(6)->toDateString()])->get()
            ->filter(fn (object $d): bool => $this->counts($d))->map(fn (object $d): string => (string) $d->date)->values()->all();
        $mastered = DB::table('mastery_events')->join('topics', 'topics.id', '=', 'mastery_events.topic_id')
            ->where('mastery_events.learner_profile_id', $learner->id)->where('mastery_events.to', 'mastered')
            ->where('mastery_events.created_at', '>=', $monday->utc())->orderBy('mastery_events.id')->pluck('topics.title')->unique()->values()->all();
        $goal = (int) $learner->weekly_goal;

        return ['goal' => $goal, 'days' => $days, 'met' => count($days) >= $goal, 'mastered' => array_map('strval', $mastered)];
    }

    private function counts(object $day): bool
    {
        return (bool) $day->completed || (int) $day->items >= self::MIN_ITEMS;
    }

    /** @param  array{items?: int, seconds?: int}  $add */
    private function bump(int $learnerId, ?\DateTimeInterface $at, array $add, bool $completed = false): void
    {
        $date = CarbonImmutable::instance($at ?? now())->setTimezone(self::ZONE)->toDateString();
        $now = now();
        DB::table('learning_days')->insertOrIgnore(['learner_profile_id' => $learnerId, 'date' => $date, 'created_at' => $now, 'updated_at' => $now]);
        $update = ['updated_at' => $now];
        if (($add['items'] ?? 0) > 0) {
            $update['items'] = DB::raw('items + '.(int) $add['items']);
        }
        if (($add['seconds'] ?? 0) > 0) {
            $update['seconds'] = DB::raw('seconds + '.(int) $add['seconds']);
        }
        if ($completed) {
            $update['completed'] = true;
        }
        DB::table('learning_days')->where('learner_profile_id', $learnerId)->where('date', $date)->update($update);
    }
}
