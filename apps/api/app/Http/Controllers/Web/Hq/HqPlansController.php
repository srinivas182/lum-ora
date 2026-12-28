<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Avatar\AvatarService;
use App\Domain\Billing\EntitlementCatalog;
use App\Domain\Billing\PlanService;
use App\Domain\Billing\SubscriptionSource;
use App\Domain\Billing\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\AvatarItem;
use App\Models\LearnerProfile;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** HQ → Plans (admins) and plan grants from Families (admins and support). */
final class HqPlansController extends Controller
{
    public function __construct(private readonly PlanService $plans) {}

    public function index(): Response
    {
        Gate::authorize('hq.plans');

        return Inertia::render('hq/Plans', [
            'plans' => Plan::query()->orderBy('sort')->get()->map(fn (Plan $p): array => [
                'id' => $p->id,
                'key' => $p->key,
                'name' => $p->name,
                'description' => $p->description,
                'price_cents' => $p->price_cents,
                'is_free' => $p->is_free,
                'active' => $p->active,
                'entitlements' => EntitlementCatalog::normalise($p->entitlements),
                'apple_product_id' => $p->apple_product_id,
                'google_product_id' => $p->google_product_id,
                'family' => ['2' => $p->familyPrice(2), '3' => $p->familyPrice(3)],
                'pending' => $p->pending_price_effective_at?->isFuture() ? ['price' => $p->priceDisplay($p->pending_price_cents), 'from' => $p->pending_price_effective_at->toDateString()] : null,
                'subscribers' => Subscription::query()->where('plan_id', $p->id)->where('status', SubscriptionStatus::Active->value)->count(),
            ]),
            'features' => collect(EntitlementCatalog::FEATURES)->map(fn (array $f, string $key): array => ['key' => $key] + $f)->values(),
        ]);
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        Gate::authorize('hq.plans');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'description' => ['required', 'string', 'max:240'],
            'price_rand' => ['required', 'numeric', 'min:0', 'max:5000'],
            'active' => ['required', 'boolean'],
            'entitlements' => ['required', 'array'],
            'apple_product_id' => ['nullable', 'string', 'max:120'],
            'google_product_id' => ['nullable', 'string', 'max:120'],
            // Sprint 23B: family prices (blank = no family plan).
            'family2_rand' => ['nullable', 'numeric', 'min:1', 'max:10000'],
            'family3_rand' => ['nullable', 'numeric', 'min:1', 'max:10000', 'gte:family2_rand'],
        ]);

        $this->plans->update($plan, [
            'name' => $data['name'],
            'description' => $data['description'],
            'price_cents' => (int) round(((float) $data['price_rand']) * 100),
            'active' => (bool) $data['active'],
            'entitlements' => (array) $data['entitlements'],
            'apple_product_id' => $data['apple_product_id'] ?? null,
            'google_product_id' => $data['google_product_id'] ?? null,
            'family_prices' => $plan->is_free ? null : array_filter(['2' => isset($data['family2_rand']) ? (int) round(((float) $data['family2_rand']) * 100) : null, '3' => isset($data['family3_rand']) ? (int) round(((float) $data['family3_rand']) * 100) : null], fn ($v): bool => $v !== null),
        ], $this->user($request));

        return back()->with('status', "{$plan->name} saved.");
    }

    public function grant(Request $request, LearnerProfile $learner): RedirectResponse
    {
        Gate::authorize('hq.grants');
        $data = $request->validate([
            'plan' => ['required', Rule::exists('plans', 'key')->where('is_free', false)],
            'days' => ['required', 'integer', 'min:1', 'max:365'],
            'reason' => ['required', 'string', 'min:5', 'max:240'],
        ]);

        $plan = Plan::query()->where('key', $data['plan'])->firstOrFail();
        $this->plans->grant($learner, $plan, (int) $data['days'], $data['reason'], $this->user($request));

        return back()->with('status', "{$learner->first_name} has {$plan->name} for {$data['days']} days.");
    }

    /** Award an avatar item (a prize, a pilot thank-you). Never sold. */
    public function awardItem(Request $request, LearnerProfile $learner, AvatarService $avatars): RedirectResponse
    {
        Gate::authorize('hq.grants');
        $data = $request->validate([
            'item' => ['required', Rule::exists('avatar_items', 'key')->where('active', true)->whereNot('unlock_rule', 'starter')],
            'reason' => ['required', 'string', 'min:5', 'max:160'],
        ]);
        $item = AvatarItem::query()->where('key', $data['item'])->firstOrFail();

        return $avatars->grant($learner, $item, $this->user($request), $data['reason'])
            ? back()->with('status', "{$learner->first_name} now has the {$item->name}.")
            : back()->with('status', "{$learner->first_name} already has the {$item->name}.");
    }

    public function revoke(Request $request, Subscription $subscription): RedirectResponse
    {
        Gate::authorize('hq.grants');
        abort_unless($subscription->source === SubscriptionSource::HqGrant, 404);
        $this->plans->revokeGrant($subscription, $this->user($request));

        return back()->with('status', 'Grant revoked.');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
