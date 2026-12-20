<?php

declare(strict_types=1);

namespace App\Domain\Games;

use App\Domain\Badges\Badges;
use App\Domain\Progress\LearningDays;
use App\Domain\Strengths\StrengthMap;
use App\Models\LearnerProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Early learning games for ages 1–7 (Sprint 11A). Rounds are made on the
 * device by `@lumora/core` games.ts; the server keeps the plays, decides the
 * level with the same rule (shared fixtures), counts learning time and adds
 * Strength Map evidence. Nothing here is ever shown to a child as a score.
 */
final class EarlyGames
{
    /** Mirrors MAX_LEVEL in games.ts. */
    public const MAX_LEVEL = ['sounds' => 5, 'counting' => 5, 'shapes' => 4, 'songs' => 3];

    /** Mirrors GAME_AREA in games.ts. */
    public const AREA = ['sounds' => 'thinking', 'counting' => 'thinking', 'shapes' => 'making', 'songs' => 'creating'];

    public function __construct(private readonly LearningDays $days, private readonly StrengthMap $map, private readonly Badges $badges) {}

    /**
     * The level for each game, from the learner's recent plays.
     *
     * @return array<string, array{level: int, max: int, plays: int}>
     */
    public function levels(LearnerProfile $learner): array
    {
        $out = [];
        foreach (self::MAX_LEVEL as $game => $max) {
            $recent = $this->recent($learner, $game);
            $out[$game] = ['level' => self::levelAfter($game, $recent), 'max' => $max, 'plays' => (int) DB::table('game_plays')->where('learner_profile_id', $learner->id)->where('game', $game)->count()];
        }

        return $out;
    }

    /**
     * Records a round and returns the next level.
     *
     * @return array{level: int, previous: int, celebrate: list<array<string, mixed>>}
     */
    public function play(LearnerProfile $learner, string $game, int $level, int $correct, int $total, int $seconds, string $language): array
    {
        if (! isset(self::MAX_LEVEL[$game])) {
            throw ValidationException::withMessages(['game' => 'Unknown game.']);
        }
        $previous = self::levelAfter($game, $this->recent($learner, $game));
        // A device can only play the level the server gave it (or one below while it catches up).
        if ($level < 1 || $level > self::MAX_LEVEL[$game] || $level > $previous) {
            throw ValidationException::withMessages(['level' => 'That level is not open yet.']);
        }
        if ($correct > $total || $total > 10 || $total < 1) {
            throw ValidationException::withMessages(['correct' => 'Check the round.']);
        }
        DB::table('game_plays')->insert(['learner_profile_id' => $learner->id, 'game' => $game, 'level' => $level, 'correct' => $correct, 'total' => $total,
            'seconds' => min(max($seconds, 0), 3600), 'language' => $language === 'zu' ? 'zu' : 'en', 'played_at' => now()]);
        $this->days->played($learner->id, $total, $seconds);
        // Evidence follows how the round went; a hard round still shows interest.
        $this->map->record($learner, self::AREA[$game], 'interest', 1.0, 'game', 'game:'.$game, 'Played '.$game, 1.0);
        $this->map->record($learner, self::AREA[$game], 'ability', round(($correct / $total) * 2 - 1, 3), 'game', 'game:'.$game.':ability', 'Played '.$game.' level '.$level, 1.0);

        $celebrate = $this->badges->check($learner, ['games_played' => (int) DB::table('game_plays')->where('learner_profile_id', $learner->id)->count()]);

        return ['level' => self::levelAfter($game, $this->recent($learner, $game)), 'previous' => $previous, 'celebrate' => $celebrate];
    }

    /**
     * Same rule as levelAfter() in games.ts (shared fixtures).
     *
     * @param  list<array{level: int, correct: int, total: int}>  $recent  newest first
     */
    public static function levelAfter(string $game, array $recent): int
    {
        $max = self::MAX_LEVEL[$game] ?? 1;
        $last = $recent[0] ?? null;
        if ($last === null) {
            return 1;
        }
        $current = $last['level'];
        if ($last['total'] - $last['correct'] >= 3) {
            return max(1, $current - 1);
        }
        $atLevel = array_slice(array_values(array_filter($recent, fn (array $p): bool => $p['level'] === $current)), 0, 2);
        if (count($atLevel) === 2 && array_reduce($atLevel, fn (bool $ok, array $p): bool => $ok && $p['total'] > 0 && $p['total'] - $p['correct'] <= 1, true)) {
            return min($max, $current + 1);
        }

        return $current;
    }

    /** @return list<array{level: int, correct: int, total: int}> */
    private function recent(LearnerProfile $learner, string $game): array
    {
        return DB::table('game_plays')->where('learner_profile_id', $learner->id)->where('game', $game)->orderByDesc('played_at')->orderByDesc('id')->limit(6)
            ->get(['level', 'correct', 'total'])->map(fn (object $p): array => ['level' => (int) $p->level, 'correct' => (int) $p->correct, 'total' => (int) $p->total])->values()->all();
    }
}
