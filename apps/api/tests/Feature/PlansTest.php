<?php

use App\Domain\Billing\EntitlementService;
use App\Domain\Billing\PlanService;
use App\Domain\Billing\SubscriptionSource;
use App\Domain\Billing\SubscriptionStatus;
use App\Models\LearnerProfile;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedRoles();
    $this->seed(PlanSeeder::class);
    $this->parent = parentUser();
    $this->learner = LearnerProfile::factory()->create(['guardian_user_id' => $this->parent->id, 'date_of_birth' => now()->subYears(11)->toDateString()]);
    $this->token = $this->parent->createToken('phone', ['guardian'])->plainTextToken;
});

function subscribe(LearnerProfile $learner, string $plan, array $attributes = []): Subscription
{
    return Subscription::create($attributes + [
        'learner_profile_id' => $learner->id,
        'plan_id' => Plan::where('key', $plan)->value('id'),
        'source' => SubscriptionSource::Web,
        'status' => SubscriptionStatus::Active,
        'price_cents' => 4799,
        'current_period_start' => now(),
        'current_period_end' => now()->addMonth(),
    ]);
}

it('lists the three plans with prices and what they include', function () {
    $this->getJson('/api/v1/plans')->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('data.0.price_display', 'Free')
        ->assertJsonPath('data.1.price_display', 'R47.99')
        ->assertJsonPath('data.2.price_display', 'R96.99')
        ->assertJsonPath('data.1.features.2.display', '30 messages')
        ->assertJsonPath('data.1.features.0.display', 'Unlimited');
});

it('puts every learner on Standard until they subscribe', function () {
    $e = app(EntitlementService::class)->for($this->learner);
    expect($e['plan'])->toBe('standard')->and($e['source'])->toBe('free')->and($e['features']['lessons.weekly_limit'])->toBe(5);

    $this->withToken($this->token)->getJson("/api/v1/learners/{$this->learner->uuid}")->assertJsonPath('data.entitlements.plan', 'standard');
});

it('unlocks the paid plan, keeps it while cancelled to the period end, then falls back', function () {
    $s = subscribe($this->learner, 'premium');
    $service = app(EntitlementService::class);
    expect($service->for($this->learner)['plan'])->toBe('premium')
        ->and($service->allows($this->learner, 'tests.full'))->toBeTrue()
        ->and($service->limit($this->learner, 'lessons.weekly_limit'))->toBeNull()
        ->and($service->limit($this->learner, 'lum_ai.daily_messages'))->toBe(30);

    $s->update(['status' => SubscriptionStatus::Cancelled, 'cancel_at_period_end' => true]);
    expect($service->for($this->learner)['plan'])->toBe('premium')->and($service->for($this->learner)['ends_at'])->not->toBeNull();

    $this->travel(32)->days();
    EntitlementService::forget($this->learner->id);
    expect($service->for($this->learner)['plan'])->toBe('standard');
});

it('keeps access during the grace period after a failed renewal', function () {
    subscribe($this->learner, 'premium', ['status' => SubscriptionStatus::PastDue, 'current_period_end' => now()->subDay(), 'grace_until' => now()->addDays(6)]);
    expect(app(EntitlementService::class)->for($this->learner)['plan'])->toBe('premium');

    $this->travel(7)->days();
    EntitlementService::forget($this->learner->id);
    expect(app(EntitlementService::class)->for($this->learner)['plan'])->toBe('standard');
});

it('uses the best plan when a learner has a grant and a paid plan', function () {
    subscribe($this->learner, 'premium');
    app(PlanService::class)->grant($this->learner, Plan::where('key', 'platinum')->first(), 30, 'School pilot', $this->parent);

    expect(app(EntitlementService::class)->for($this->learner)['plan'])->toBe('platinum');
});

it('blocks features outside the plan on the server', function () {
    Route::middleware(['api', 'auth:sanctum', 'entitled:tests.full'])->get('/api/test/{learner}/tests', fn () => ['ok' => true]);

    $this->withToken($this->token)->getJson("/api/test/{$this->learner->uuid}/tests")->assertForbidden()->assertJson(['reason' => 'upgrade_required', 'feature' => 'tests.full']);
    subscribe($this->learner, 'premium');
    $this->withToken($this->token)->getJson("/api/test/{$this->learner->uuid}/tests")->assertOk();
});

it('lets HQ change a price: new subscribers at once, existing ones after notice', function () {
    $admin = User::factory()->create();
    $admin->assignRole('hq_admin');
    $s = subscribe($this->learner, 'premium');
    $plan = Plan::where('key', 'premium')->first();
    $plans = app(PlanService::class);

    $plans->update($plan, ['name' => 'Premium', 'description' => $plan->description, 'price_cents' => 5499, 'active' => true, 'entitlements' => $plan->entitlements], $admin);

    expect($plan->refresh()->price_cents)->toBe(5499)
        ->and($plans->renewalPrice($s->refresh()))->toBe(4799);
    $this->travel(31)->days();
    expect($plans->renewalPrice($s->refresh()))->toBe(5499)
        ->and(Activity::where('event', 'plan_updated')->first()->properties['existing_subscribers_from'])->not->toBeNull();
});

it('applies feature changes to existing subscribers immediately', function () {
    $admin = User::factory()->create();
    subscribe($this->learner, 'premium');
    $service = app(EntitlementService::class);
    expect($service->limit($this->learner, 'lum_ai.daily_messages'))->toBe(30);

    $plan = Plan::where('key', 'premium')->first();
    app(PlanService::class)->update($plan, ['name' => 'Premium', 'description' => 'x', 'price_cents' => 4799, 'active' => true, 'entitlements' => ['lum_ai.daily_messages' => 50, 'tests.full' => '1'] + $plan->entitlements], $admin);

    expect($service->limit($this->learner, 'lum_ai.daily_messages'))->toBe(50);
});

it('keeps Standard free and on sale', function () {
    $admin = User::factory()->create();
    $standard = Plan::standard();
    $base = ['name' => 'Standard', 'description' => 'x', 'entitlements' => $standard->entitlements];

    expect(fn () => app(PlanService::class)->update($standard, $base + ['price_cents' => 100, 'active' => true], $admin))->toThrow(ValidationException::class);
    expect(fn () => app(PlanService::class)->update($standard, $base + ['price_cents' => 0, 'active' => false], $admin))->toThrow(ValidationException::class);
});

it('lets HQ admins edit plans and support grant them, with an audit trail', function () {
    [$admin, $secret] = staffWith2fa();
    signInHq($admin, $secret);
    $premium = Plan::where('key', 'premium')->first();

    $this->get('/hq/plans')->assertOk()->assertInertia(fn ($page) => $page->component('hq/Plans')->has('plans', 3)->has('features', 7));
    $this->put("/hq/plans/{$premium->id}", ['name' => 'Premium', 'description' => 'Every lesson', 'price_rand' => '49.99', 'active' => true, 'entitlements' => $premium->entitlements])->assertSessionHas('status');
    expect($premium->refresh()->price_cents)->toBe(4999);
    $this->post('/hq/sign-out');

    [$support, $supportSecret] = staffWith2fa('support', 'sam@lumora.co.za');
    signInHq($support, $supportSecret);
    $this->get('/hq/plans')->assertForbidden();
    $this->post("/hq/learners/{$this->learner->uuid}/grants", ['plan' => 'standard', 'days' => 30, 'reason' => 'Pilot school'])->assertSessionHasErrors('plan');
    $this->post("/hq/learners/{$this->learner->uuid}/grants", ['plan' => 'premium', 'days' => 30, 'reason' => 'Pilot school'])->assertSessionHas('status');

    expect(app(EntitlementService::class)->for($this->learner)['plan'])->toBe('premium')
        ->and(Activity::where('event', 'plan_granted')->first()->causer_id)->toBe($support->id);

    $grant = Subscription::where('source', 'hq_grant')->first();
    $this->delete("/hq/grants/{$grant->id}")->assertSessionHas('status');
    expect(app(EntitlementService::class)->for($this->learner)['plan'])->toBe('standard');
});
