<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Models\FamilyPlanMember;
use App\Models\LearnerProfile;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Support\Facades\Cache;

/**
 * What a learner may use right now. The server enforces it (middleware
 * `entitled:{key}`); the website and app read the same answer from the API,
 * so a feature is locked the same way everywhere. Cached per learner and
 * cleared on every billing change (Subscription model events).
 */
final class EntitlementService
{
    private const TTL_SECONDS = 600;

    /**
     * @return array{plan: string, plan_name: string, source: string, features: array<string, bool|int|null>, renews_at: string|null, ends_at: string|null}
     */
    public function for(LearnerProfile $learner): array
    {
        /** @var array{plan: string, plan_name: string, source: string, features: array<string, bool|int|null>, renews_at: string|null, ends_at: string|null} */
        return Cache::remember(self::key($learner->id), self::TTL_SECONDS, function () use ($learner): array {
            $subscription = $this->current($learner);
            $plan = $subscription !== null ? $subscription->plan : Plan::standard();

            return [
                'plan' => $plan->key,
                'plan_name' => $plan->name,
                'source' => $subscription !== null ? $subscription->source->value : 'free',
                'features' => EntitlementCatalog::normalise($plan->entitlements),
                'renews_at' => $subscription !== null && $subscription->status === SubscriptionStatus::Active && ! $subscription->cancel_at_period_end
                    ? $subscription->current_period_end?->toIso8601String() : null,
                'ends_at' => $subscription !== null && ($subscription->cancel_at_period_end || $subscription->status !== SubscriptionStatus::Active)
                    ? ($subscription->status === SubscriptionStatus::PastDue ? $subscription->grace_until : $subscription->current_period_end)?->toIso8601String() : null,
            ];
        });
    }

    /** The subscription giving access now (best plan wins if there are several, e.g. a grant and a paid plan). */
    public function current(LearnerProfile $learner): ?Subscription
    {
        // Sprint 23B: a learner's own plans, plus a family plan they are on (a family plan's
        // first child is only covered while still a member).
        $family = FamilyPlanMember::query()->where('learner_profile_id', $learner->id)->whereNull('removed_at')->select('subscription_id');

        return Subscription::query()->with('plan')->current()
            ->where(fn ($q) => $q->where(fn ($own) => $own->where('learner_profile_id', $learner->id)->whereNull('family_seats'))->orWhereIn('id', $family))
            ->get()
            ->filter(fn (Subscription $s): bool => $s->givesAccess())
            ->sortByDesc(fn (Subscription $s): int => $s->plan->sort)
            ->first();
    }

    /** Is a feature on (bool) or allowed at all (limit > 0 or unlimited)? */
    public function allows(LearnerProfile $learner, string $feature): bool
    {
        $features = $this->for($learner)['features'];
        if (! array_key_exists($feature, $features)) {
            return false;
        }
        $value = $features[$feature];

        return $value === null || $value === true || (is_int($value) && $value > 0);
    }

    /** A numeric limit; null means unlimited, 0 means not included. */
    public function limit(LearnerProfile $learner, string $feature): ?int
    {
        $features = $this->for($learner)['features'];
        if (! array_key_exists($feature, $features)) {
            return 0;
        }

        return $features[$feature] === null ? null : (int) $features[$feature];
    }

    /** Every learner a subscription covers (a family plan's members too). */
    public static function forgetSubscription(Subscription $subscription): void
    {
        self::forget($subscription->learner_profile_id);
        if ($subscription->family_seats !== null) {
            FamilyPlanMember::query()->where('subscription_id', $subscription->id)->pluck('learner_profile_id')->each(fn ($id) => self::forget((int) $id));
        }
    }

    public static function forget(int $learnerId): void
    {
        Cache::forget(self::key($learnerId));
    }

    private static function key(int $learnerId): string
    {
        return "entitlements:{$learnerId}";
    }
}
