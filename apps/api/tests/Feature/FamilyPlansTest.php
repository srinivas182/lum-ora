<?php

use App\Domain\Billing\EntitlementService;
use App\Domain\Billing\Gateways\PayFastGateway;
use App\Domain\Billing\PlanService;
use App\Domain\Billing\SubscriptionSource;
use App\Domain\Billing\SubscriptionStatus;
use App\Domain\Integrations\IntegrationManager;
use App\Models\FamilyPlanMember;
use App\Models\LearnerProfile;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\PortfolioItem;
use App\Models\Subscription;
use Database\Seeders\PlanSeeder;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;

const FP_PASS = 'jt7NOE43FZPn';

beforeEach(function () {
    seedRoles();
    $this->seed(PlanSeeder::class);
    $this->parent = parentUser(['email' => 'nomsa@example.co.za', 'name' => 'Nomsa Dlamini']);
    $mk = fn (string $name, int $age) => LearnerProfile::factory()->create(['guardian_user_id' => $this->parent->id, 'first_name' => $name, 'date_of_birth' => now()->subYears($age)->toDateString()]);
    [$this->thabo, $this->lerato, $this->sizwe] = [$mk('Thabo', 10), $mk('Lerato', 13), $mk('Sizwe', 7)];
    $this->web = ['Referer' => config('app.url')];
    Plan::where('key', 'premium')->update(['family_prices' => json_encode(['2' => 7999, '3' => 9999])]);
    app(IntegrationManager::class)->save('payfast', ['merchant_id' => '10000100', 'merchant_key' => '46f0cd694581a', 'passphrase' => FP_PASS], true);
    Http::swap(new HttpFactory);
    Http::fake(['sandbox.payfast.co.za/eng/query/validate' => Http::response('VALID'), 'api.payfast.co.za/*' => Http::response(['code' => 200, 'status' => 'success', 'data' => ['response' => true]])]);
});

function familyItn(Subscription $s, array $overrides = []): array
{
    $fields = $overrides + ['m_payment_id' => 'sub-'.$s->id, 'pf_payment_id' => (string) random_int(100000, 999999), 'payment_status' => 'COMPLETE', 'item_name' => 'Lumora Premium family plan',
        'amount_gross' => number_format($s->price_cents / 100, 2, '.', ''), 'amount_fee' => '-1.10', 'amount_net' => '78.89', 'custom_int1' => (string) $s->id, 'name_first' => 'Nomsa',
        'email_address' => 'nomsa@example.co.za', 'merchant_id' => '10000100', 'token' => 'fam-token', 'billing_date' => now()->toDateString()];
    $fields['signature'] = PayFastGateway::itnSignature($fields, FP_PASS);

    return $fields;
}

function ownPremium(LearnerProfile $l, string $source = 'web'): Subscription
{
    $s = Subscription::create(['learner_profile_id' => $l->id, 'payer_user_id' => $l->guardian_user_id, 'plan_id' => Plan::where('key', 'premium')->value('id'), 'source' => $source, 'gateway' => $source === 'web' ? 'payfast' : $source,
        'gateway_reference' => 'tok-'.$l->id, 'status' => SubscriptionStatus::Active, 'price_cents' => 4799, 'current_period_start' => now()->subDays(10), 'current_period_end' => now()->addDays(20)]);
    if ($source === 'web') {
        Payment::create(['subscription_id' => $s->id, 'amount_cents' => 4799, 'status' => 'paid', 'gateway' => 'payfast', 'gateway_payment_id' => 'pf-'.$l->id, 'paid_at' => now()->subDays(10), 'receipt_number' => 'LUM-2026-00000'.$l->id]);
    }

    return $s;
}

it('moves two children from their own plans onto one family plan without losing progress (demo)', function () {
    $own = [ownPremium($this->thabo), ownPremium($this->lerato)];
    foreach ([$this->thabo, $this->lerato] as $l) {
        PortfolioItem::create(['learner_profile_id' => $l->id, 'kind' => 'challenge', 'ref' => 'x-'.$l->id, 'title' => ['en' => 'Bridge'], 'summary' => ['en' => 'Engineering']]);
    }
    $view = $this->actingAs($this->parent)->getJson('/api/v1/family-plan', $this->web)->assertOk()->json('data');
    expect($view['plan'])->toBeNull()->and($view['offers'][0]['prices'])->toBe(['2' => 7999, '3' => 9999])->and(collect($view['children'])->pluck('own_plan')->filter()->count())->toBe(2);

    $this->postJson('/api/v1/family-plan/checkout', ['plan' => 'premium', 'children' => [$this->thabo->uuid, $this->lerato->uuid], 'gateway' => 'payfast'], $this->web)->assertOk()->assertJsonPath('data.method', 'POST');
    $family = Subscription::query()->whereNotNull('family_seats')->sole();
    expect($family->price_cents)->toBe(7999)->and($family->family_seats)->toBe(2)->and($family->gateway_meta['replaces_many'])->toBe([$own[0]->id, $own[1]->id]);
    // No gap: own plans run until the family payment succeeds.
    expect($own[0]->refresh()->status)->toBe(SubscriptionStatus::Active)->and(FamilyPlanMember::count())->toBe(0);

    // An underpayment never activates it.
    $this->post('/api/v1/webhooks/payfast', familyItn($family, ['amount_gross' => '47.99']))->assertOk();
    expect($family->refresh()->status)->toBe(SubscriptionStatus::Pending);

    $this->post('/api/v1/webhooks/payfast', familyItn($family))->assertOk();
    expect($family->refresh()->status)->toBe(SubscriptionStatus::Active)
        ->and($own[0]->refresh()->status)->toBe(SubscriptionStatus::Expired)->and($own[1]->refresh()->status)->toBe(SubscriptionStatus::Expired)
        ->and(Payment::where('gateway_payment_id', 'pf-'.$this->thabo->id)->first()->refunded_cents)->toBeGreaterThan(2900);
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/refunds/pf-'.$this->lerato->id));
    foreach ([$this->thabo, $this->lerato] as $l) {
        $e = app(EntitlementService::class)->for($l->refresh());
        expect($e['plan'])->toBe('premium')->and(app(EntitlementService::class)->current($l)->id)->toBe($family->id)
            ->and(PortfolioItem::where('learner_profile_id', $l->id)->count())->toBe(1);
    }
    expect(app(EntitlementService::class)->for($this->sizwe)['plan'])->toBe('standard');
    $this->getJson('/api/v1/family-plan', $this->web)->assertJsonPath('data.plan.seats', 2)->assertJsonPath('data.plan.price_display', 'R79.99')
        ->assertJsonPath('data.children.0.on_plan', true)->assertJsonPath('data.children.1.on_plan', false)->assertJsonPath('data.children.2.on_plan', true); // Lerato, Sizwe, Thabo
    // The child's own plan tab shows the family plan and won't cancel it from there.
    $this->getJson("/api/v1/learners/{$this->thabo->uuid}/billing", $this->web)->assertJsonPath('data.subscription.family.seats', 2);
    $this->postJson("/api/v1/learners/{$this->thabo->uuid}/billing/cancel", [], $this->web)->assertStatus(422)->assertJsonPath('reason', 'family_plan');
    $this->postJson("/api/v1/learners/{$this->thabo->uuid}/billing/checkout", ['plan' => 'platinum', 'gateway' => 'payfast'], $this->web)->assertJsonPath('reason', 'family_plan');
});

it('swaps a child in the app within the seats; the swapped child keeps progress and returns to Standard', function () {
    $family = Subscription::create(['learner_profile_id' => $this->thabo->id, 'payer_user_id' => $this->parent->id, 'plan_id' => Plan::where('key', 'premium')->value('id'), 'source' => SubscriptionSource::Web, 'gateway' => 'payfast',
        'status' => SubscriptionStatus::Active, 'price_cents' => 7999, 'family_seats' => 2, 'current_period_start' => now(), 'current_period_end' => now()->addMonth()]);
    foreach ([$this->thabo, $this->lerato] as $l) {
        FamilyPlanMember::create(['subscription_id' => $family->id, 'learner_profile_id' => $l->id, 'added_at' => now()]);
    }
    $token = $this->parent->createToken('phone', ['guardian'])->plainTextToken;
    $app = ['X-Lumora-Client' => 'app'];
    $this->withToken($token)->getJson('/api/v1/family-plan', $app)->assertOk()->assertJsonPath('data.plan.price_display', null)->assertJsonPath('data.offers.0.prices', null)->assertJsonPath('data.manage_on_web', true);

    // Too many children for the seats.
    $this->withToken($token)->putJson('/api/v1/family-plan/members', ['children' => [$this->thabo->uuid, $this->lerato->uuid, $this->sizwe->uuid]], $app)->assertJsonPath('reason', 'family_size');
    // Swap Thabo (the plan's first child) for Sizwe.
    $this->withToken($token)->putJson('/api/v1/family-plan/members', ['children' => [$this->lerato->uuid, $this->sizwe->uuid]], $app)->assertOk();
    $e = app(EntitlementService::class);
    expect($e->for($this->thabo)['plan'])->toBe('standard')->and($e->for($this->sizwe)['plan'])->toBe('premium')->and($e->for($this->lerato)['plan'])->toBe('premium');
    expect(FamilyPlanMember::where('learner_profile_id', $this->thabo->id)->whereNotNull('removed_at')->exists())->toBeTrue();

    // Buying and cancelling are website-only; another parent can't touch it.
    $this->withToken($token)->postJson('/api/v1/family-plan/cancel', [], $app)->assertForbidden()->assertJsonPath('reason', 'manage_on_web');
    app('auth')->forgetGuards();
    $this->flushHeaders();
    $other = parentUser(['phone' => '+27829998888']);
    $otherKid = LearnerProfile::factory()->create(['guardian_user_id' => $other->id]);
    $this->actingAs($other, 'web')->putJson('/api/v1/family-plan/members', ['children' => [$otherKid->uuid]], $this->web)->assertNotFound();
    app('auth')->forgetGuards();
    $this->actingAs($this->parent, 'web')->putJson('/api/v1/family-plan/members', ['children' => [$this->lerato->uuid, $otherKid->uuid]], $this->web)->assertForbidden();

    // Cancel on the website: access to the end of the period, then everyone back to Standard.
    $this->postJson('/api/v1/family-plan/cancel', [], $this->web)->assertOk()->assertJsonPath('data.plan.renews', false);
    expect($e->for($this->sizwe)['plan'])->toBe('premium');
    $this->travel(32)->days();
    EntitlementService::forget($this->sizwe->id);
    expect($e->for($this->sizwe)['plan'])->toBe('standard');
});

it('refuses children on app-store plans, one child, other parents’ children and tiers with no family price', function () {
    ownPremium($this->sizwe, 'apple');
    $go = fn (array $kids, string $plan = 'premium') => $this->actingAs($this->parent)->postJson('/api/v1/family-plan/checkout', ['plan' => $plan, 'children' => $kids, 'gateway' => 'payfast'], $this->web);
    $go([$this->thabo->uuid, $this->sizwe->uuid])->assertJsonPath('reason', 'family_blocked');
    $go([$this->thabo->uuid])->assertUnprocessable();
    $go([$this->thabo->uuid, $this->lerato->uuid], 'platinum')->assertJsonPath('reason', 'no_family_price');
    $stranger = LearnerProfile::factory()->create(['guardian_user_id' => parentUser(['phone' => '+27827776666'])->id]);
    $go([$this->thabo->uuid, $stranger->uuid])->assertForbidden();
    expect(Subscription::query()->whereNotNull('family_seats')->count())->toBe(0);
});

it('lets HQ set family prices; existing family plans renew at the price they were bought at', function () {
    [$admin, $secret] = staffWith2fa();
    signInHq($admin, $secret);
    $premium = Plan::where('key', 'premium')->first();
    $this->put("/hq/plans/{$premium->id}", ['name' => 'Premium', 'description' => $premium->description, 'price_rand' => 47.99, 'active' => true, 'entitlements' => $premium->entitlements, 'family2_rand' => 89.99, 'family3_rand' => 79])
        ->assertSessionHasErrors('family3_rand');
    $this->put("/hq/plans/{$premium->id}", ['name' => 'Premium', 'description' => $premium->description, 'price_rand' => 47.99, 'active' => true, 'entitlements' => $premium->entitlements, 'family2_rand' => 89.99, 'family3_rand' => ''])
        ->assertSessionHasNoErrors();
    expect($premium->refresh()->familyPrice(2))->toBe(8999)->and($premium->familyPrice(3))->toBeNull();

    $family = Subscription::create(['learner_profile_id' => $this->thabo->id, 'payer_user_id' => $this->parent->id, 'plan_id' => $premium->id, 'source' => SubscriptionSource::Web, 'gateway' => 'payfast',
        'status' => SubscriptionStatus::Active, 'price_cents' => 7999, 'family_seats' => 2, 'current_period_start' => now(), 'current_period_end' => now()->addMonth()]);
    expect(app(PlanService::class)->renewalPrice($family))->toBe(7999);
});
