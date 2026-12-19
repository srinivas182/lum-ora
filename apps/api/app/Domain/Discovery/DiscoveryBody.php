<?php

declare(strict_types=1);

namespace App\Domain\Discovery;

use App\Models\DiscoveryActivity;
use App\Models\DiscoveryItem;
use App\Models\DiscoveryOption;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * One format for a whole activity (Sprint 7B), used by the generator, the HQ
 * editor and version history:
 *
 * {world, kind, focus, setting, minutes, title{en,zu}, intro{en,zu},
 *  items: [{kind, prompt{en,zu}, difficulty?, options: [{label{en,zu}, icon?, correct?, signals: [{area, kind, value}]}]}]}
 *
 * Every option carries at least one strength signal; an ability item has
 * exactly one correct option.
 */
final class DiscoveryBody
{
    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function validate(array $body): array
    {
        $areas = DB::table('strength_areas')->pluck('key')->all();
        $text = fn (int $max): array => ['required', 'string', 'max:'.$max];
        $data = Validator::make($body, [
            'world' => ['required', Rule::in(DiscoveryActivity::WORLDS)],
            'kind' => ['required', Rule::in(DiscoveryActivity::KINDS)],
            'focus' => ['nullable', Rule::in($areas)],
            'setting' => ['nullable', Rule::in(DiscoveryActivity::SETTINGS)],
            'minutes' => ['required', 'integer', 'min:1', 'max:15'],
            'title' => ['required', 'array'], 'title.en' => $text(80), 'title.zu' => $text(100),
            'intro' => ['required', 'array'], 'intro.en' => $text(300), 'intro.zu' => $text(360),
            'items' => ['required', 'array', 'min:3', 'max:8'],
            'items.*.kind' => ['required', Rule::in(['choice', 'ability', 'sort', 'order'])],
            'items.*.groups' => ['nullable', 'array', 'min:2', 'max:3'], 'items.*.groups.*.en' => $text(40), 'items.*.groups.*.zu' => $text(50),
            'items.*.signals' => ['nullable', 'array', 'max:2'],
            'items.*.signals.*.area' => ['required', Rule::in($areas)],
            'items.*.signals.*.kind' => ['required', Rule::in(['interest', 'ability'])],
            'items.*.signals.*.value' => ['required', 'numeric', 'min:-1', 'max:1'],
            'items.*.options.*.group' => ['nullable', 'integer', 'min:0', 'max:2'],
            'items.*.prompt' => ['required', 'array'], 'items.*.prompt.en' => $text(240), 'items.*.prompt.zu' => $text(300),
            'items.*.difficulty' => ['nullable', 'integer', 'min:1', 'max:5'],
            'items.*.options' => ['required', 'array', 'min:2', 'max:6'],
            'items.*.options.*.label' => ['required', 'array'], 'items.*.options.*.label.en' => $text(80), 'items.*.options.*.label.zu' => $text(100),
            'items.*.options.*.icon' => ['nullable', 'string', 'max:16'],
            'items.*.options.*.correct' => ['nullable', 'boolean'],
            'items.*.options.*.signals' => ['nullable', 'array', 'max:3'],
            'items.*.options.*.signals.*.area' => ['required', Rule::in($areas)],
            'items.*.options.*.signals.*.kind' => ['required', Rule::in(['interest', 'ability'])],
            'items.*.options.*.signals.*.value' => ['required', 'numeric', 'min:-1', 'max:1'],
        ])->validate();

        foreach ($data['items'] as $i => $item) {
            $options = $item['options'];
            $correct = count(array_filter($options, fn (array $o): bool => (bool) ($o['correct'] ?? false)));
            $kind = $item['kind'];
            if (in_array($kind, ['choice', 'ability'], true)) {
                if (count($options) > 4) {
                    throw ValidationException::withMessages(["items.{$i}.options" => 'A question has 2 to 4 answers.']);
                }
                foreach ($options as $o) {
                    if (($o['signals'] ?? []) === []) {
                        throw ValidationException::withMessages(["items.{$i}.options" => 'Every answer needs at least one strength signal.']);
                    }
                }
            }
            if ($kind === 'ability' && $correct !== 1) {
                throw ValidationException::withMessages(["items.{$i}.options" => 'An ability question needs exactly one right answer.']);
            }
            if (in_array($kind, ['sort', 'order'], true)) {
                if (count($options) < 3) {
                    throw ValidationException::withMessages(["items.{$i}.options" => 'A play task needs at least 3 things.']);
                }
                if (($item['signals'] ?? []) === []) {
                    throw ValidationException::withMessages(["items.{$i}.signals" => 'Say which strength the task shows.']);
                }
            }
            if ($kind === 'sort') {
                $groups = count($item['groups'] ?? []);
                foreach ($options as $o) {
                    if (! isset($o['group']) || $o['group'] >= $groups) {
                        throw ValidationException::withMessages(["items.{$i}.options" => 'Put every thing in one of the groups.']);
                    }
                }
            }
        }

        return $data;
    }

    /**
     * Create or replace an activity from a body, keeping a version.
     *
     * @param  array<string, mixed>  $body
     */
    public function save(?DiscoveryActivity $activity, array $body, string $source, ?User $by = null, string $status = 'draft'): DiscoveryActivity
    {
        $data = $this->validate($body);

        return DB::transaction(function () use ($activity, $data, $source, $by, $status): DiscoveryActivity {
            $fields = ['world' => $data['world'], 'kind' => $data['kind'], 'focus' => $data['focus'] ?? null, 'setting' => $data['setting'] ?? null, 'minutes' => $data['minutes'], 'title' => $data['title'], 'intro' => $data['intro']];
            if ($activity === null) {
                $activity = DiscoveryActivity::create($fields + ['source' => $source, 'status' => $status, 'version' => 1, 'published_at' => $status === 'published' ? now() : null]);
            } else {
                $activity->update($fields + ['version' => $activity->version + 1]);
                $activity->items()->delete();
            }
            foreach (array_values($data['items']) as $p => $item) {
                $row = DiscoveryItem::create(['discovery_activity_id' => $activity->id, 'position' => $p + 1, 'kind' => $item['kind'], 'prompt' => $item['prompt'], 'difficulty' => $item['difficulty'] ?? null,
                    'groups' => $item['kind'] === 'sort' ? array_values($item['groups'] ?? []) : null,
                    'signals' => in_array($item['kind'], ['sort', 'order'], true) ? array_map(fn (array $s): array => ['area' => $s['area'], 'kind' => $s['kind'], 'value' => round((float) $s['value'], 2)], array_values($item['signals'] ?? [])) : null]);
                foreach (array_values($item['options']) as $q => $option) {
                    DiscoveryOption::create([
                        'discovery_item_id' => $row->id, 'position' => $q + 1, 'label' => $option['label'], 'icon' => $option['icon'] ?? null,
                        'correct' => (bool) ($option['correct'] ?? false), 'group' => $item['kind'] === 'sort' ? (int) $option['group'] : null,
                        'signals' => array_map(fn (array $s): array => ['area' => $s['area'], 'kind' => $s['kind'], 'value' => round((float) $s['value'], 2)], array_values($option['signals'] ?? [])),
                    ]);
                }
            }
            DB::table('discovery_activity_versions')->insert(['discovery_activity_id' => $activity->id, 'number' => $activity->version, 'body' => json_encode($this->of($activity->refresh()), JSON_UNESCAPED_UNICODE), 'created_by' => $by?->id, 'created_at' => now()]);

            return $activity;
        });
    }

    /** @return array<string, mixed> */
    public function of(DiscoveryActivity $activity): array
    {
        $activity->loadMissing('items.options');

        return [
            'world' => $activity->world, 'kind' => $activity->kind, 'focus' => $activity->focus, 'setting' => $activity->setting, 'minutes' => $activity->minutes,
            'title' => $activity->title, 'intro' => $activity->intro,
            'items' => $activity->items->map(fn (DiscoveryItem $i): array => [
                'kind' => $i->kind, 'prompt' => $i->prompt, 'difficulty' => $i->difficulty, 'groups' => $i->groups, 'signals' => $i->signals,
                'options' => $i->options->map(fn (DiscoveryOption $o): array => ['label' => $o->label, 'icon' => $o->icon, 'correct' => $o->correct, 'group' => $o->group, 'signals' => $o->signals])->values()->all(),
            ])->values()->all(),
        ];
    }

    /**
     * All the text of an activity, for moderation.
     *
     * @param  array<string, mixed>  $body
     */
    public function allText(array $body): string
    {
        $parts = [...array_values((array) $body['title']), ...array_values((array) $body['intro'])];
        foreach ((array) $body['items'] as $item) {
            array_push($parts, ...array_values((array) $item['prompt']));
            foreach ((array) $item['options'] as $o) {
                array_push($parts, ...array_values((array) $o['label']));
            }
        }

        return implode("\n", array_map('strval', $parts));
    }
}
