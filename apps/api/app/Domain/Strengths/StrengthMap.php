<?php

declare(strict_types=1);

namespace App\Domain\Strengths;

use App\Domain\Learners\AgeWorld;
use App\Domain\Platform\PlatformSettings;
use App\Models\LearnerProfile;
use App\Models\Topic;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The Strength Map (Sprint 7A, spec §4.1; S7-2, S7-3).
 *
 * Each area has an interest and an ability score: the weighted, time-faded
 * mean of its evidence (values −1…+1; weight × 0.5^(age / half-life)).
 * Confidence grows with independent evidence: low under 3 pieces, medium
 * 3–7, high from 8 pieces across 2 or more sources. Evidence from a single
 * activity is never more than low (S7-2).
 *
 * Learners under 14 never receive numbers (S7-3): only a "glow" of 0–3 and
 * encouraging words. "Why this?" is the plain list of the evidence itself.
 */
final class StrengthMap
{
    public const KINDS = ['interest', 'ability'];

    public const SOURCES = ['activity', 'mastery', 'spark_card', 'lum_ai_topic', 'challenge', 'game'];

    public function __construct(private readonly PlatformSettings $settings) {}

    /**
     * Record one piece of evidence. Repeating the same source_ref for the same
     * area and kind replaces it (answering a card again changes the answer).
     */
    public function record(LearnerProfile $learner, string $areaKey, string $kind, float $value, string $source, ?string $ref, string $note, float $weightFactor = 1.0, ?Carbon $at = null): void
    {
        if (! in_array($kind, self::KINDS, true) || ! in_array($source, self::SOURCES, true)) {
            throw new InvalidArgumentException("Unknown evidence [{$kind}/{$source}].");
        }
        $area = DB::table('strength_areas')->where('key', $areaKey)->where('active', true)->value('id');
        if ($area === null) {
            return;
        }
        $now = now();
        DB::table('strength_evidence')->upsert([[
            'learner_profile_id' => $learner->id, 'strength_area_id' => $area, 'kind' => $kind,
            'value' => max(-1, min(1, round($value, 3))), 'weight' => round(max(0, $this->sourceWeight($source) * $weightFactor), 3),
            'source' => $source, 'source_ref' => $ref ?? '', 'note' => mb_substr($note, 0, 200),
            'observed_at' => $at ?? $now, 'created_at' => $now, 'updated_at' => $now,
        ]], ['learner_profile_id', 'strength_area_id', 'kind', 'source', 'source_ref'], ['value', 'weight', 'note', 'observed_at', 'updated_at']);
    }

    /** Mastery adds ability evidence to the areas of the topic's subject (§4.1). */
    public function fromMastery(LearnerProfile $learner, Topic $topic, string $level): void
    {
        $value = match ($level) {
            'mastered' => 1.0,
            'confident' => 0.6,
            default => null,
        };
        if ($value === null) {
            return;
        }
        $areas = DB::table('subject_strength_areas')->join('strength_areas', 'strength_areas.id', '=', 'subject_strength_areas.strength_area_id')
            ->where('subject_strength_areas.subject_id', $topic->subject_id)->get(['strength_areas.key', 'subject_strength_areas.weight']);
        $verb = $level === 'mastered' ? 'You mastered' : 'You are confident with';
        foreach ($areas as $area) {
            $this->record($learner, (string) $area->key, 'ability', $value, 'mastery', 'topic:'.$topic->id, "{$verb} {$topic->title}", (float) $area->weight);
        }
    }

    /**
     * The map for one learner.
     *
     * @return array{areas: list<array<string, mixed>>, numbers: bool, evidence_count: int, updated_at: string|null}
     */
    public function forLearner(LearnerProfile $learner, string $language = 'en', ?Carbon $at = null): array
    {
        $at ??= now();
        $numbers = $learner->world($at) === AgeWorld::Future;
        // Newest first; the id breaks ties within the same second, so "Why this?" is stable.
        $evidence = DB::table('strength_evidence')->where('learner_profile_id', $learner->id)->where('observed_at', '<=', $at)
            ->orderByDesc('observed_at')->orderByDesc('id')->get();
        $byArea = $evidence->groupBy('strength_area_id');

        $areas = [];
        foreach (DB::table('strength_areas')->where('active', true)->orderBy('sort')->get() as $area) {
            /** @var Collection<int, object> $items */
            $items = $byArea->get($area->id, collect());
            $interest = $this->score($items->where('kind', 'interest'), $at);
            $ability = $this->score($items->where('kind', 'ability'), $at);
            $confidence = $this->confidence($items);
            $best = max($interest ?? -1, $ability ?? -1);
            $glow = $items->isEmpty() ? 0 : ($best >= 0.5 ? 3 : ($best >= 0.15 ? 2 : 1));
            $name = $this->text($area->name, $language);
            $why = [];
            foreach ($items as $e) {
                if ((float) $e->value > 0 && count($why) < 5) {
                    $why[] = ['note' => (string) $e->note, 'source' => (string) $e->source, 'kind' => (string) $e->kind, 'at' => Carbon::parse((string) $e->observed_at)->toIso8601String()];
                }
            }
            $areas[] = [
                'key' => (string) $area->key,
                'name' => $name,
                'description' => $this->text($area->description, $language),
                'explore' => $this->text($area->explore, $language),
                'icon' => (string) $area->icon,
                'colour' => (string) $area->colour,
                'glow' => $glow,
                'confidence' => $confidence,
                'interest' => $numbers && $interest !== null ? round($interest, 2) : null,
                'ability' => $numbers && $ability !== null ? round($ability, 2) : null,
                'says' => $this->says($glow, $confidence, $name, $language),
                'why' => $why,
            ];
        }

        $latest = $evidence->first();

        return ['areas' => $areas, 'numbers' => $numbers, 'evidence_count' => $evidence->count(), 'updated_at' => $latest === null ? null : Carbon::parse((string) $latest->observed_at)->toIso8601String()];
    }

    /**
     * Raw scores per area for matching careers (Sprint 8C). Unlike
     * `forLearner`, the numbers are always returned: they are used on the
     * server and never shown to under-14s.
     *
     * @return array<string, array{interest: ?float, ability: ?float, glow: int, confidence: string, notes: list<string>}>
     */
    public function scores(LearnerProfile $learner, ?Carbon $at = null): array
    {
        $map = $this->forLearner($learner, 'en', $at);
        $at ??= now();
        $byArea = DB::table('strength_evidence')->join('strength_areas', 'strength_areas.id', '=', 'strength_evidence.strength_area_id')
            ->where('learner_profile_id', $learner->id)->where('observed_at', '<=', $at)->orderByDesc('observed_at')->orderByDesc('strength_evidence.id')
            ->get(['strength_areas.key', 'strength_evidence.kind', 'strength_evidence.value', 'strength_evidence.weight', 'strength_evidence.observed_at', 'strength_evidence.note'])->groupBy('key');
        $out = [];
        foreach ($map['areas'] as $a) {
            $key = (string) $a['key'];
            /** @var Collection<int, object> $items */
            $items = $byArea->get($key, collect());
            $notes = [];
            foreach ($items as $e) {
                if ((float) $e->value > 0 && $e->note !== '' && ! in_array((string) $e->note, $notes, true)) {
                    $notes[] = (string) $e->note;
                }
            }
            $out[$key] = ['interest' => $this->score($items->where('kind', 'interest'), $at), 'ability' => $this->score($items->where('kind', 'ability'), $at),
                'glow' => (int) $a['glow'], 'confidence' => (string) $a['confidence'], 'notes' => array_slice($notes, 0, 3)];
        }

        return $out;
    }

    /** Monthly snapshot for "how my map changed" (§4.1). */
    public function snapshot(LearnerProfile $learner, ?Carbon $month = null): void
    {
        $month = ($month ?? now())->copy()->startOfMonth();
        $map = $this->forLearner($learner, 'en', $month->copy()->endOfMonth());
        if ($map['evidence_count'] === 0) {
            return;
        }
        $areas = [];
        foreach ($map['areas'] as $a) {
            $areas[(string) $a['key']] = ['glow' => $a['glow'], 'confidence' => $a['confidence']];
        }
        DB::table('strength_snapshots')->updateOrInsert(['learner_profile_id' => $learner->id, 'month' => $month->toDateString()], ['areas' => json_encode($areas), 'updated_at' => now(), 'created_at' => now()]);
    }

    /** @return list<array{month: string, areas: array<string, mixed>}> */
    public function history(LearnerProfile $learner): array
    {
        return DB::table('strength_snapshots')->where('learner_profile_id', $learner->id)->orderBy('month')->get(['month', 'areas'])
            ->map(fn (object $s): array => ['month' => substr((string) $s->month, 0, 7), 'areas' => (array) json_decode((string) $s->areas, true)])->values()->all();
    }

    /** The parent's reset (§4.1): all evidence and snapshots go. */
    public function reset(LearnerProfile $learner): void
    {
        DB::table('strength_evidence')->where('learner_profile_id', $learner->id)->delete();
        DB::table('strength_snapshots')->where('learner_profile_id', $learner->id)->delete();
    }

    /** @param  Collection<int, object>  $items */
    private function score(Collection $items, Carbon $at): ?float
    {
        $halfLife = max(1, $this->settings->int('strength_half_life_months'));
        $sum = 0.0;
        $weights = 0.0;
        foreach ($items as $e) {
            $months = max(0, Carbon::parse((string) $e->observed_at)->diffInDays($at) / 30.44);
            $w = (float) $e->weight * 0.5 ** ($months / $halfLife);
            $sum += $w * (float) $e->value;
            $weights += $w;
        }

        return $weights > 0 ? $sum / $weights : null;
    }

    /** @param  Collection<int, object>  $items */
    private function confidence(Collection $items): string
    {
        $pieces = $items->count();
        $sources = $items->pluck('source')->unique()->count();
        // One activity on its own is never more than "low" (S7-2).
        $refs = $items->map(fn (object $e): string => $e->source.':'.explode('#', (string) $e->source_ref)[0])->unique()->count();
        if ($pieces < 3 || $refs < 2) {
            return 'low';
        }

        return $pieces >= 8 && $sources >= 2 ? 'high' : 'medium';
    }

    private function says(int $glow, string $confidence, string $name, string $language): string
    {
        $zu = $language === 'zu';
        if ($glow === 0) {
            return $zu ? 'Ake sithole kabanzi.' : 'Let’s find out more.';
        }
        if ($confidence === 'low') {
            return $zu ? 'Kukhona okuqalayo lapha. Ake sithole kabanzi.' : 'Something is starting here. Let’s find out more.';
        }

        return match ($glow) {
            3 => $zu ? "Uyakuthanda lokhu: {$name}!" : "You really shine at {$name}!",
            2 => $zu ? "Ungase ukujabulele ukwenza okwengeziwe: {$name}." : "You might enjoy more {$name}.",
            default => $zu ? 'Kusekhona okuningi ongakuzama lapha.' : 'There is lots more to try here.',
        };
    }

    private function text(mixed $json, string $language): string
    {
        $all = is_string($json) ? (array) json_decode($json, true) : (array) $json;

        return (string) ($all[$language] ?? $all['en'] ?? '');
    }

    private function sourceWeight(string $source): float
    {
        return match ($source) {
            'activity' => $this->settings->int('strength_weight_activity') / 100,
            'mastery' => $this->settings->int('strength_weight_mastery') / 100,
            'spark_card' => $this->settings->int('strength_weight_spark') / 100,
            'challenge' => $this->settings->int('strength_weight_challenge') / 100,
            'game' => $this->settings->int('strength_weight_game') / 100,
            default => 0.3,
        };
    }
}
