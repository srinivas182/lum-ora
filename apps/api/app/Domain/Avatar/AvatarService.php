<?php

declare(strict_types=1);

namespace App\Domain\Avatar;

use App\Domain\Learners\AgeWorld;
use App\Models\AvatarItem;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Avatars (Sprint 2C): one stored choice per learner, drawn per world by
 *
 * @lumora/avatar on web and app.
 *
 * - Starter items belong to everyone; milestone and HQ items are recorded in
 *   learner_avatar_items when earned or given. Nothing is ever bought.
 * - Career items can only be worn from the world they are meant for.
 * - The same rules as @lumora/avatar problems() are applied before saving.
 */
final class AvatarService
{
    private const WORLD_ORDER = ['little' => 0, 'rising' => 1, 'future' => 2];

    /** @var Collection<int, AvatarItem>|null */
    private ?Collection $items = null;

    /** @return Collection<int, AvatarItem> */
    public function items(): Collection
    {
        return $this->items ??= AvatarItem::query()->where('active', true)->orderBy('sort')->get();
    }

    /** @return list<string> keys of items this learner earned or was given */
    public function earned(LearnerProfile $learner): array
    {
        /** @var list<string> */
        return DB::table('learner_avatar_items')
            ->join('avatar_items', 'avatar_items.id', '=', 'learner_avatar_items.avatar_item_id')
            ->where('learner_profile_id', $learner->id)
            ->pluck('avatar_items.key')->all();
    }

    /**
     * Keys the learner can wear in their current world.
     *
     * @return list<string>
     */
    public function wearable(LearnerProfile $learner): array
    {
        $world = $learner->world()->value;
        $earned = $this->earned($learner);

        return $this->items()
            ->filter(fn (AvatarItem $i): bool => ($i->unlock_rule === 'starter' || in_array($i->key, $earned, true)) && $this->suits($i, $world))
            ->pluck('key')->values()->all();
    }

    /**
     * The stored choice with anything no longer valid replaced by the default
     * (an item withdrawn, or a career item before The Studio).
     *
     * @return array<string, mixed>
     */
    public function choice(LearnerProfile $learner): array
    {
        $stored = is_array($learner->avatar) ? $learner->avatar : [];
        $choice = array_intersect_key($stored + AvatarCatalogue::DEFAULT_CHOICE, AvatarCatalogue::DEFAULT_CHOICE);
        foreach (array_keys($this->problems($choice, $this->wearable($learner))) as $field) {
            $choice[$field] = AvatarCatalogue::DEFAULT_CHOICE[$field];
        }

        return $choice;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function save(LearnerProfile $learner, array $input, User $by): array
    {
        $choice = array_intersect_key($input, AvatarCatalogue::DEFAULT_CHOICE);
        $choice += ['pose' => 'stand'];
        foreach (array_keys(AvatarCatalogue::DEFAULT_CHOICE) as $field) {
            if (! array_key_exists($field, $choice)) {
                throw ValidationException::withMessages(["choice.{$field}" => 'Missing.']);
            }
        }
        $problems = $this->problems($choice, $this->wearable($learner));
        if ($problems !== []) {
            throw ValidationException::withMessages(collect($problems)->mapWithKeys(fn (string $m, string $f): array => ["choice.{$f}" => $m])->all());
        }

        $first = $learner->avatar === null;
        $learner->forceFill(['avatar' => $choice, 'avatar_world' => $learner->world()->value, 'avatar_updated_at' => now()])->save();

        if ($first) {
            activity('learning')->performedOn($learner)->causedBy($by)->event('avatar_created')->log('Avatar created');
        }

        return $choice;
    }

    /**
     * "Your avatar grew up too": set when the learner moved world since the
     * avatar was last shown. Cleared by seen().
     *
     * @return array{from: string, to: string}|null
     */
    public function grewUp(LearnerProfile $learner): ?array
    {
        $now = $learner->world()->value;
        $before = $learner->avatar_world;

        return $before !== null && $learner->avatar !== null && self::WORLD_ORDER[$now] > (self::WORLD_ORDER[$before] ?? 0)
            ? ['from' => $before, 'to' => $now] : null;
    }

    public function seen(LearnerProfile $learner): void
    {
        $learner->forceFill(['avatar_world' => $learner->world()->value])->save();
    }

    /** Gives an item (HQ award). Returns false when the learner already had it. */
    public function grant(LearnerProfile $learner, AvatarItem $item, ?User $by, string $reason, string $source = 'hq_grant'): bool
    {
        $created = DB::table('learner_avatar_items')->insertOrIgnore([
            'learner_profile_id' => $learner->id,
            'avatar_item_id' => $item->id,
            'source' => $source,
            'granted_by_user_id' => $by?->id,
            'reason' => mb_substr($reason, 0, 160),
            'earned_at' => now(),
        ]) > 0;

        if ($created) {
            activity('learning')->performedOn($learner)->causedBy($by)->withProperties(['item' => $item->key, 'source' => $source, 'reason' => $reason])
                ->event('avatar_item_earned')->log("Avatar item: {$item->name}");
        }

        return $created;
    }

    /**
     * Awards the items tied to a milestone (topic mastered from Sprint 4,
     * challenges from Sprint 10, careers from Sprint 14).
     *
     * @return list<string> keys newly earned
     */
    public function awardMilestone(LearnerProfile $learner, string $milestone): array
    {
        $new = [];
        foreach (AvatarItem::query()->where('milestone', $milestone)->where('unlock_rule', 'milestone')->where('active', true)->orderBy('sort')->get() as $item) {
            if ($this->grant($learner, $item, null, "Milestone: {$milestone}", 'milestone')) {
                $new[] = $item->key;
            }
        }

        return $new;
    }

    /**
     * Same rules as @lumora/avatar problems().
     *
     * @param  array<string, mixed>  $choice
     * @param  list<string>  $wearable
     * @return array<string, string> field => message
     */
    public function problems(array $choice, array $wearable): array
    {
        $data = AvatarCatalogue::data();
        $byKey = collect($data['items'])->keyBy('key');
        $out = [];

        $skin = $choice['skin'] ?? null;
        if (! is_int($skin) || $skin < 0 || $skin >= $data['skinTones']) {
            $out['skin'] = 'Unknown skin tone.';
        }
        if (! in_array($choice['hairColour'] ?? null, $data['hairColours'], true)) {
            $out['hairColour'] = 'Unknown hair colour.';
        }
        if (! in_array($choice['pose'] ?? 'stand', $data['poses'], true)) {
            $out['pose'] = 'Unknown pose.';
        }
        foreach (AvatarCatalogue::CLOTHING_COLOUR_FIELDS as $field) {
            if (! in_array($choice[$field] ?? null, $data['clothingColours'], true)) {
                $out[$field] = 'Unknown colour.';
            }
        }
        foreach (AvatarCatalogue::SLOTS as $slot) {
            $key = $choice[$slot] ?? null;
            if ($key === null) {
                if (! in_array($slot, AvatarCatalogue::OPTIONAL_SLOTS, true)) {
                    $out[$slot] = 'Choose one.';
                }

                continue;
            }
            $item = is_string($key) ? $byKey->get($key) : null;
            if ($item === null || $item['slot'] !== $slot) {
                $out[$slot] = 'Unknown item.';
            } elseif (! in_array($key, $wearable, true)) {
                $out[$slot] = "{$item['name']} is not unlocked yet.";
            }
        }

        return $out;
    }

    private function suits(AvatarItem $item, string $world): bool
    {
        return $item->min_world === null || self::WORLD_ORDER[$world] >= (self::WORLD_ORDER[$item->min_world] ?? 0);
    }

    /**
     * For the API: every item with whether the learner has it and how to earn it.
     *
     * @return list<array<string, mixed>>
     */
    public function catalogueFor(LearnerProfile $learner): array
    {
        $world = $learner->world();
        $earned = $this->earned($learner);

        return $this->items()->map(fn (AvatarItem $i): array => [
            'key' => $i->key,
            'slot' => $i->slot,
            'name' => $i->name,
            'unlock' => $i->unlock_rule,
            'owned' => $i->unlock_rule === 'starter' || in_array($i->key, $earned, true),
            'wearable_now' => $this->suits($i, $world->value),
            'hint' => $this->suits($i, $world->value) ? ($i->unlock_rule === 'starter' ? null : $i->hint) : 'Unlocks in '.AgeWorld::from((string) $i->min_world)->worldName(),
        ])->values()->all();
    }
}
