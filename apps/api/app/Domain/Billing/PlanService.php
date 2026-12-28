<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Platform\PlatformSettings;
use App\Models\LearnerProfile;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * HQ → Plans: names, descriptions, prices and the feature matrix, plus HQ
 * grants. A new price applies to new subscriptions straight away and to
 * existing subscribers only after the notice period (default 30 days).
 */
final class PlanService
{
    public function __construct(private readonly PlatformSettings $settings) {}

    /**
     * @param  array{name: string, description: string, price_cents: int, active: bool, entitlements: array<string, mixed>, apple_product_id?: string|null, google_product_id?: string|null, family_prices?: array<int|string, int>|null}  $data
     */
    public function update(Plan $plan, array $data, User $by): Plan
    {
        if ($plan->is_free && $data['price_cents'] !== 0) {
            throw ValidationException::withMessages(['price_cents' => 'The Standard plan is always free.']);
        }
        if ($plan->key === Plan::STANDARD && ! $data['active']) {
            throw ValidationException::withMessages(['active' => 'Standard must stay available: every learner falls back to it.']);
        }

        $before = $plan->only(['name', 'description', 'price_cents', 'active', 'entitlements', 'family_prices']);
        $priceChanged = $data['price_cents'] !== $plan->price_cents;
        $noticeDays = $this->settings->int('price_change_notice_days');

        DB::transaction(function () use ($plan, $data, $priceChanged, $noticeDays): void {
            $plan->fill([
                'name' => $data['name'],
                'description' => $data['description'],
                'price_cents' => $data['price_cents'],
                'active' => $data['active'],
                'entitlements' => EntitlementCatalog::normalise($data['entitlements']),
                'apple_product_id' => $data['apple_product_id'] ?? $plan->apple_product_id,
                'google_product_id' => $data['google_product_id'] ?? $plan->google_product_id,
            ]);
            if (array_key_exists('family_prices', $data)) {
                // Sprint 23B (S23-10): applies to new family plans; existing ones keep their price.
                $plan->family_prices = $data['family_prices'] === [] ? null : $data['family_prices'];
            }
            if ($priceChanged) {
                // Existing subscribers keep their price until the notice period ends (renewals read this).
                $plan->pending_price_cents = $data['price_cents'];
                $plan->pending_price_effective_at = now()->addDays($noticeDays);
            }
            $plan->save();
        });

        // Features changed: every learner on this plan must see it at once.
        Subscription::query()->where('plan_id', $plan->id)->get()->each(fn (Subscription $s) => EntitlementService::forgetSubscription($s));

        activity('billing')->performedOn($plan)->causedBy($by)
            ->withProperties(['before' => $before, 'after' => $plan->only(['name', 'description', 'price_cents', 'active', 'entitlements', 'family_prices']), 'existing_subscribers_from' => $priceChanged ? $plan->pending_price_effective_at?->toDateString() : null])
            ->event('plan_updated')->log("Plan updated: {$plan->name}");

        return $plan;
    }

    /** What an existing subscriber pays at their next renewal. */
    public function renewalPrice(Subscription $subscription): int
    {
        $plan = $subscription->plan;
        if ($subscription->family_seats !== null) {
            return $subscription->price_cents; // S23-10: family plans renew at the price they were bought at.
        }

        return $plan->pending_price_effective_at !== null && $plan->pending_price_effective_at->isPast() && $plan->pending_price_cents !== null
            ? $plan->pending_price_cents
            : $subscription->price_cents;
    }

    /** HQ gives a learner a plan for a number of days (pilots, goodwill). */
    public function grant(LearnerProfile $learner, Plan $plan, int $days, string $reason, User $by): Subscription
    {
        if ($plan->is_free) {
            throw ValidationException::withMessages(['plan' => 'Choose a paid plan to grant.']);
        }

        $subscription = Subscription::create([
            'learner_profile_id' => $learner->id,
            'plan_id' => $plan->id,
            'source' => SubscriptionSource::HqGrant,
            'status' => SubscriptionStatus::Active,
            'price_cents' => 0,
            'current_period_start' => now(),
            'current_period_end' => now()->addDays($days),
            'cancel_at_period_end' => true,
            'grant_reason' => $reason,
            'granted_by_user_id' => $by->id,
        ]);

        activity('billing')->performedOn($learner)->causedBy($by)
            ->withProperties(['plan' => $plan->key, 'days' => $days, 'reason' => $reason])
            ->event('plan_granted')->log("{$plan->name} granted for {$days} days");

        return $subscription;
    }

    public function revokeGrant(Subscription $subscription, User $by): void
    {
        if ($subscription->source !== SubscriptionSource::HqGrant) {
            throw ValidationException::withMessages(['subscription' => 'Only HQ grants can be revoked here.']);
        }

        $subscription->forceFill(['status' => SubscriptionStatus::Expired, 'current_period_end' => now(), 'cancelled_at' => now()])->save();
        activity('billing')->performedOn($subscription->learner)->causedBy($by)->event('grant_revoked')->log('HQ grant revoked');
    }
}
