<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Billing\Contracts\PaymentGateway;
use App\Models\FamilyPlanMember;
use App\Models\LearnerProfile;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Family plans (Sprint 23B, S23-7..10): one subscription for 2 or 3 of a
 * parent's children. Each child on the plan gets the tier's features through
 * EntitlementService; progress, badges, portfolio and wallet belong to the
 * child, so joining or leaving never touches them. Children keep their own
 * plan until the family payment succeeds; then their own website plans end
 * with unused days refunded (BillingService::paid).
 */
final class FamilyPlans
{
    public const SEATS = [2, 3];

    public function __construct(private readonly Gateways $gateways, private readonly EntitlementService $entitlements) {}

    /** @return Collection<int, Plan> Paid plans with at least one family price. */
    public function offers(): Collection
    {
        return Plan::query()->where('active', true)->where('is_free', false)->orderBy('sort')->get()
            ->filter(fn (Plan $p): bool => $p->familyPrice(2) !== null || $p->familyPrice(3) !== null)->values();
    }

    /** The parent's family plan that is running (or waiting for its first payment), newest first. */
    public function current(User $payer): ?Subscription
    {
        return Subscription::query()->with('plan')->where('payer_user_id', $payer->id)->whereNotNull('family_seats')->current()->latest('id')->get()
            ->first(fn (Subscription $s): bool => $s->givesAccess());
    }

    /** @return Collection<int, LearnerProfile> */
    public function children(User $payer): Collection
    {
        return LearnerProfile::query()->where('guardian_user_id', $payer->id)->orderBy('first_name')->get()
            ->filter(fn (LearnerProfile $l): bool => Gate::forUser($payer)->allows('manage', $l))->values();
    }

    /** @return list<int> */
    public function memberIds(Subscription $family): array
    {
        return FamilyPlanMember::query()->where('subscription_id', $family->id)->whereNull('removed_at')->orderBy('id')->pluck('learner_profile_id')->map(fn ($v): int => (int) $v)->all();
    }

    public function memberNames(Subscription $family): string
    {
        $ids = $this->memberIds($family) ?: array_map('intval', (array) data_get($family->gateway_meta, 'members', []));

        return LearnerProfile::query()->whereIn('id', $ids)->orderBy('first_name')->pluck('first_name')->implode(', ');
    }

    /** Why a child can't join a family plan now, or null. */
    public function blocked(LearnerProfile $learner, ?Subscription $family = null): ?string
    {
        $current = $this->entitlements->current($learner);
        if ($current === null || ($family !== null && $current->id === $family->id)) {
            return null;
        }

        return match (true) {
            in_array($current->source, [SubscriptionSource::Apple, SubscriptionSource::Google], true) => "{$learner->first_name}'s plan was bought in an app store. Cancel it there first, then add them when it ends.",
            $current->isFamily() => "{$learner->first_name} is already on a family plan.",
            default => null,
        };
    }

    /**
     * Starts a family checkout on the website (S23-8).
     *
     * @param  list<LearnerProfile>  $learners
     */
    public function startCheckout(User $payer, Plan $plan, array $learners, string $gateway, int $months = 1): CheckoutRedirect
    {
        $count = count($learners);
        if (! in_array($count, self::SEATS, true)) {
            throw new BillingException('Choose 2 or 3 children for a family plan.', 'family_size');
        }
        $price = $plan->familyPrice($count);
        if ($plan->is_free || ! $plan->active || $price === null) {
            throw new BillingException("There is no {$plan->name} family plan for {$count} children yet.", 'no_family_price');
        }
        if (! in_array($gateway, $this->gateways->available(), true)) {
            throw new BillingException('That payment method is not available right now.', 'gateway_unavailable');
        }
        $existing = $this->current($payer);
        if ($existing !== null && $existing->status === SubscriptionStatus::Active && ! $existing->cancel_at_period_end) {
            throw new BillingException('You already have a family plan. Change who is on it instead.', 'family_exists');
        }
        $prepaid = $this->gateways->get($gateway)->billing() === PaymentGateway::PREPAID;
        if (! $prepaid) {
            $months = 1;
        } elseif (! in_array($months, Gateways::PREPAID_MONTHS, true)) {
            throw new BillingException('Choose 1, 3 or 12 months.', 'invalid_months');
        }
        $replaces = [];
        foreach ($learners as $l) {
            if ($l->guardian_user_id !== $payer->id || ! Gate::forUser($payer)->allows('manage', $l)) {
                throw new BillingException('A family plan can only include your own children.', 'not_your_child', 403);
            }
            if (($why = $this->blocked($l)) !== null) {
                throw new BillingException($why, 'family_blocked');
            }
            $own = $this->entitlements->current($l);
            if ($own !== null && $own->source === SubscriptionSource::Web) {
                $replaces[] = $own->id;
            }
        }

        // Family checkouts that were never finished.
        Subscription::query()->where('payer_user_id', $payer->id)->whereNotNull('family_seats')->where('status', SubscriptionStatus::Pending->value)
            ->update(['status' => SubscriptionStatus::Expired->value]);

        $first = $learners[0];
        $subscription = Subscription::create([
            'learner_profile_id' => $first->id, 'payer_user_id' => $payer->id, 'plan_id' => $plan->id, 'source' => SubscriptionSource::Web, 'gateway' => $gateway,
            'status' => SubscriptionStatus::Pending, 'price_cents' => $price, 'family_seats' => $count,
            'gateway_meta' => ['family' => true, 'members' => array_map(fn (LearnerProfile $l): int => $l->id, $learners), 'replaces_many' => $replaces] + ($prepaid ? ['months' => $months] : []),
        ]);
        $back = url("/parent?tab=family&checkout={$subscription->id}");
        $label = "Lumora {$plan->name} family plan ({$count} children)";
        $redirect = $this->gateways->get($gateway)->checkout(new CheckoutRequest($subscription, $plan, $payer, $first, $price * $months, $back, $back.'&cancelled=1', url("/api/v1/webhooks/{$gateway}"), $months, $label));

        activity('billing')->performedOn($first)->causedBy($payer)->withProperties(['plan' => $plan->key, 'seats' => $count, 'gateway' => $gateway, 'subscription' => $subscription->id, 'replaces' => $replaces])
            ->event('family_checkout_started')->log("Family checkout started: {$label}");

        return $redirect;
    }

    /** First payment: the children go onto the plan (called inside the payment transaction). */
    public function activate(Subscription $family): void
    {
        if (FamilyPlanMember::query()->where('subscription_id', $family->id)->exists()) {
            return;
        }
        $ids = array_slice(array_map('intval', (array) data_get($family->gateway_meta, 'members', [])), 0, (int) $family->family_seats);
        foreach (LearnerProfile::query()->whereIn('id', $ids)->get() as $l) {
            if ($this->blocked($l, $family) !== null) {
                continue; // e.g. an app-store plan started meanwhile: that child stays on it.
            }
            FamilyPlanMember::query()->create(['subscription_id' => $family->id, 'learner_profile_id' => $l->id, 'added_at' => now()]);
            EntitlementService::forget($l->id);
        }
        activity('billing')->performedOn($family->learner)->withProperties(['subscription' => $family->id, 'members' => $ids])->event('family_plan_started')->log('Family plan started');
    }

    /**
     * Who is on the plan, within the seats paid for (S23-9). A child taken off
     * goes back to Standard straight away; a child put on whose own website plan
     * is running has it ended with unused days refunded.
     *
     * @param  list<string>  $uuids
     */
    public function setMembers(Subscription $family, User $by, array $uuids): void
    {
        if ($family->payer_user_id !== $by->id || ! $family->isFamily() || ! $family->givesAccess()) {
            throw new BillingException('This family plan can’t be changed.', 'not_your_family_plan', 403);
        }
        $uuids = array_values(array_unique($uuids));
        if (count($uuids) < 1 || count($uuids) > (int) $family->family_seats) {
            throw new BillingException("Choose 1 to {$family->family_seats} children for this plan.", 'family_size');
        }
        $learners = LearnerProfile::query()->whereIn('uuid', $uuids)->get();
        if ($learners->count() !== count($uuids)) {
            throw new BillingException('A family plan can only include your own children.', 'not_your_child', 403);
        }
        foreach ($learners as $l) {
            if ($l->guardian_user_id !== $by->id || ! Gate::forUser($by)->allows('manage', $l)) {
                throw new BillingException('A family plan can only include your own children.', 'not_your_child', 403);
            }
            if (($why = $this->blocked($l, $family)) !== null) {
                throw new BillingException($why, 'family_blocked');
            }
        }
        $before = $this->memberIds($family);
        $after = $learners->pluck('id')->map(fn ($v): int => (int) $v)->all();
        $replace = [];
        DB::transaction(function () use ($family, $before, $after, $learners, &$replace): void {
            foreach (array_diff($before, $after) as $id) {
                FamilyPlanMember::query()->where('subscription_id', $family->id)->where('learner_profile_id', $id)->whereNull('removed_at')->update(['removed_at' => now()]);
                EntitlementService::forget($id);
            }
            foreach (array_diff($after, $before) as $id) {
                $own = $this->entitlements->current($learners->firstWhere('id', $id));
                if ($own !== null && $own->source === SubscriptionSource::Web && ! $own->isFamily()) {
                    $replace[] = $own;
                }
                FamilyPlanMember::query()->create(['subscription_id' => $family->id, 'learner_profile_id' => $id, 'added_at' => now()]);
                EntitlementService::forget($id);
            }
        });
        foreach ($replace as $own) {
            app(BillingService::class)->endWithCredit($own, 'Unused days after moving to a family plan');
        }
        activity('billing')->performedOn($family->learner)->causedBy($by)->withProperties(['subscription' => $family->id, 'before' => $before, 'after' => $after])
            ->event('family_members_changed')->log('Family plan members changed');
    }

    /**
     * What the parent sees: the plan, who is on it, their other children and
     * the family offers (prices only on the website).
     *
     * @return array<string, mixed>
     */
    public function view(User $payer, bool $withPrices): array
    {
        $family = $this->current($payer);
        $members = $family !== null ? $this->memberIds($family) : [];

        return [
            'plan' => $family === null ? null : [
                'id' => $family->id, 'plan' => $family->plan->key, 'plan_name' => $family->plan->name, 'seats' => (int) $family->family_seats,
                'status' => $family->status->value, 'renews' => $family->status === SubscriptionStatus::Active && ! $family->cancel_at_period_end,
                'period_end' => $family->current_period_end?->toIso8601String(), 'gateway' => $family->gateway,
                'price_display' => $withPrices ? 'R'.number_format($family->price_cents / 100, 2, '.', ' ') : null,
            ],
            'children' => $this->children($payer)->map(fn (LearnerProfile $l): array => [
                'uuid' => $l->uuid, 'first_name' => $l->first_name, 'on_plan' => in_array($l->id, $members, true),
                'blocked' => $this->blocked($l, $family), 'own_plan' => ($c = $this->entitlements->current($l)) !== null && ! in_array($l->id, $members, true) ? $c->plan->name : null,
            ])->values()->all(),
            'offers' => $this->offers()->map(fn (Plan $p): array => ['plan' => $p->key, 'name' => $p->name, 'description' => $p->description,
                'prices' => $withPrices ? array_filter(['2' => $p->familyPrice(2), '3' => $p->familyPrice(3)], fn ($v): bool => $v !== null) : null])->values()->all(),
        ];
    }
}
