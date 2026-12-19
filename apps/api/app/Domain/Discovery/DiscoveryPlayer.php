<?php

declare(strict_types=1);

namespace App\Domain\Discovery;

use App\Domain\Strengths\StrengthMap;
use App\Models\DiscoveryActivity;
use App\Models\DiscoveryAttempt;
use App\Models\DiscoveryItem;
use App\Models\DiscoveryOption;
use App\Models\LearnerProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Playing discovery activities (Sprint 7B, §4.2). One activity is suggested
 * each week (never forced); all of the learner's world's activities are
 * available from Explore. Every answer becomes Strength Map evidence:
 * choices add their signals; ability answers add ability evidence for the
 * right answer's areas (+0.8 when right, −0.3 when not; "Why this?" only ever
 * lists the positive ones).
 */
final class DiscoveryPlayer
{
    public function __construct(private readonly StrengthMap $map) {}

    /** @return array{suggested: array<string, mixed>|null, activities: list<array<string, mixed>>} */
    public function listFor(LearnerProfile $learner, string $language): array
    {
        $done = DB::table('discovery_attempts')->where('learner_profile_id', $learner->id)->whereNotNull('finished_at')->pluck('discovery_activity_id')->unique()->all();
        $activities = DiscoveryActivity::query()->where('world', $learner->world()->value)->where('status', 'published')->orderBy('published_at')->orderBy('id')->get();
        $list = $activities->map(fn (DiscoveryActivity $a): array => $this->summary($a, $language) + ['done' => in_array($a->id, $done, true)])->values()->all();

        // This week's suggestion: the oldest one not done yet, the same all week.
        $fresh = array_values(array_filter($list, fn (array $a): bool => ! $a['done']));
        $suggested = $fresh === [] ? null : $fresh[(int) now('Africa/Johannesburg')->format('W') % min(3, count($fresh))];

        return ['suggested' => $suggested, 'activities' => $list];
    }

    /** @return array<string, mixed> */
    public function summary(DiscoveryActivity $a, string $language): array
    {
        return ['uuid' => $a->uuid, 'kind' => $a->kind, 'title' => $a->text('title', $language), 'intro' => $a->text('intro', $language), 'minutes' => $a->minutes, 'focus' => $a->focus];
    }

    /**
     * The activity to play: no signals and no answer keys are sent.
     *
     * @return array<string, mixed>
     */
    public function show(DiscoveryActivity $activity, string $language): array
    {
        $activity->loadMissing('items.options.image', 'items.image');

        return $this->summary($activity, $language) + [
            'items' => $activity->items->map(fn (DiscoveryItem $i): array => [
                'id' => $i->id, 'kind' => $i->kind, 'prompt' => (string) ($i->prompt[$language] ?? $i->prompt['en']),
                'image' => $i->image?->status === 'active' ? $i->image->url() : null,
                'options' => $i->options->map(fn (DiscoveryOption $o): array => [
                    'id' => $o->id, 'label' => (string) ($o->label[$language] ?? $o->label['en']), 'icon' => $o->icon,
                    'image' => $o->image?->status === 'active' ? $o->image->url() : null,
                ])->values()->all(),
            ])->values()->all(),
        ];
    }

    public function start(LearnerProfile $learner, DiscoveryActivity $activity): DiscoveryAttempt
    {
        abort_unless($activity->status === 'published' && $activity->world === $learner->world()->value, 404);

        return DiscoveryAttempt::query()->where('learner_profile_id', $learner->id)->where('discovery_activity_id', $activity->id)->whereNull('finished_at')->first()
            ?? DiscoveryAttempt::create(['learner_profile_id' => $learner->id, 'discovery_activity_id' => $activity->id, 'started_at' => now()]);
    }

    /** @return array{correct: bool|null} */
    public function answer(LearnerProfile $learner, DiscoveryAttempt $attempt, int $itemId, int $optionId, string $language): array
    {
        $item = DiscoveryItem::query()->where('id', $itemId)->where('discovery_activity_id', $attempt->discovery_activity_id)->first();
        $option = $item === null ? null : DiscoveryOption::query()->where('id', $optionId)->where('discovery_item_id', $item->id)->first();
        if ($item === null || $option === null) {
            throw ValidationException::withMessages(['option' => 'That answer is not part of this activity.']);
        }
        if ($attempt->finished_at !== null) {
            throw ValidationException::withMessages(['attempt' => 'This activity is finished.']);
        }

        $correct = $item->kind === 'ability' ? $option->correct : null;
        DB::table('discovery_responses')->updateOrInsert(['discovery_attempt_id' => $attempt->id, 'discovery_item_id' => $item->id], ['discovery_option_id' => $option->id, 'correct' => $correct, 'created_at' => now()]);

        $ref = "act:{$attempt->discovery_activity_id}#{$item->id}";
        $label = (string) ($option->label[$language] ?? $option->label['en']);
        $zu = $language === 'zu';
        if ($item->kind === 'choice') {
            foreach ($option->signals as $s) {
                $this->map->record($learner, $s['area'], $s['kind'], (float) $s['value'], 'activity', $ref, $zu ? "Ukhethe “{$label}”" : "You chose “{$label}”");
            }
        } else {
            $right = $item->options->firstWhere('correct', true) ?? $option;
            $prompt = mb_strimwidth((string) ($item->prompt[$language] ?? $item->prompt['en']), 0, 80, '…');
            foreach ($right->signals as $s) {
                $this->map->record($learner, $s['area'], 'ability', $correct ? 0.8 : -0.3, 'activity', $ref, $correct ? ($zu ? "Uxazulule “{$prompt}”" : "You solved “{$prompt}”") : ($zu ? "Uzamile “{$prompt}”" : "You tried “{$prompt}”"));
            }
        }

        return ['correct' => $correct];
    }

    /**
     * Finish: what lit up this time, in encouraging words.
     *
     * @return array{areas: list<array<string, mixed>>}
     */
    public function finish(LearnerProfile $learner, DiscoveryAttempt $attempt, string $language): array
    {
        if ($attempt->finished_at === null) {
            $attempt->update(['finished_at' => now()]);
        }
        $lit = DB::table('strength_evidence')->join('strength_areas', 'strength_areas.id', '=', 'strength_evidence.strength_area_id')
            ->where('strength_evidence.learner_profile_id', $learner->id)->where('strength_evidence.source', 'activity')
            ->where('strength_evidence.source_ref', 'like', "act:{$attempt->discovery_activity_id}#%")->where('strength_evidence.value', '>', 0)
            ->groupBy('strength_areas.key')->selectRaw('strength_areas.key, count(*) as n')->orderByDesc('n')->pluck('n', 'key');
        $areas = [];
        foreach ($this->map->forLearner($learner, $language)['areas'] as $area) {
            if ($lit->has($area['key'])) {
                $areas[] = ['key' => $area['key'], 'name' => $area['name'], 'icon' => $area['icon'], 'colour' => $area['colour'], 'glow' => $area['glow'], 'says' => $area['says']];
            }
        }
        usort($areas, fn (array $a, array $b): int => $lit[$b['key']] <=> $lit[$a['key']]);

        return ['areas' => array_slice($areas, 0, 3)];
    }
}
