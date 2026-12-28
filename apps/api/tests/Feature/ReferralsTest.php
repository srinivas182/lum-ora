<?php

use App\Domain\Billing\BillingService;
use App\Domain\Billing\EntitlementService;
use App\Domain\Billing\Gateways\PayFastGateway;
use App\Domain\Growth\Referrals;
use App\Domain\Integrations\IntegrationManager;
use App\Models\Campaign;
use App\Models\LearnerProfile;
use App\Models\Payment;
use App\Models\Referral;
use App\Models\Subscription;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

const RF_PASS = 'jt7NOE43FZPn';

beforeEach(function () {
    seedRoles();
    $this->seed(PlanSeeder::class);
    $this->nomsa = parentUser(['email' => 'nomsa@example.co.za', 'name' => 'Nomsa Dlamini']);
    $this->nomsaKid = LearnerProfile::factory()->create(['guardian_user_id' => $this->nomsa->id, 'first_name' => 'Lwazi']);
    $this->web = ['Referer' => config('app.url')];
    app(IntegrationManager::class)->save('payfast', ['merchant_id' => '10000100', 'merchant_key' => '46f0cd694581a', 'passphrase' => RF_PASS], true);
    Http::swap(new HttpFactory);
    enableMessaging(['sandbox.payfast.co.za/eng/query/validate' => Http::response('VALID'), 'api.payfast.co.za/*' => Http::response(['code' => 200, 'status' => 'success', 'data' => ['response' => true]])]);
});

function refItn(Subscription $s): array
{
    $f = ['m_payment_id' => 'sub-'.$s->id, 'pf_payment_id' => (string) random_int(100000, 999999), 'payment_status' => 'COMPLETE', 'item_name' => 'Lumora Premium', 'amount_gross' => number_format($s->price_cents / 100, 2, '.', ''),
        'amount_fee' => '-1.10', 'amount_net' => '46.89', 'custom_int1' => (string) $s->id, 'name_first' => 'Thandi', 'email_address' => 'thandi@example.co.za', 'merchant_id' => '10000100', 'token' => 'tok-'.$s->id, 'billing_date' => now()->toDateString()];
    $f['signature'] = PayFastGateway::itnSignature($f, RF_PASS);

    return $f;
}

/** Signs a new parent up on the web with a code, adds a child and starts Premium; returns [user, child, pending subscription]. */
function joinAndCheckout($test, string $destination, ?string $ref, array $extra = []): array
{
    $token = verifiedToken($destination, 'sign_up');
    $test->postJson('/session/register', ['verification_token' => $token, 'name' => 'Thandi Khumalo', 'accept_terms' => true, 'ref' => $ref] + $extra, $test->web)->assertCreated();
    $user = User::query()->latest('id')->firstOrFail();
    $child = LearnerProfile::factory()->create(['guardian_user_id' => $user->id, 'first_name' => 'Ayanda']);
    $test->postJson("/api/v1/learners/{$child->uuid}/billing/checkout", ['plan' => 'premium', 'gateway' => 'payfast'], $test->web)->assertOk();
    app('auth')->forgetGuards();
    $test->flushSession();

    return [$user, $child, Subscription::query()->where('learner_profile_id', $child->id)->latest('id')->firstOrFail()];
}

it('rewards both families with a free Premium month when a referred family pays (demo)', function () {
    $view = $this->actingAs($this->nomsa, 'web')->getJson('/api/v1/referrals', $this->web)->assertOk()->json('data');
    expect($view['code'])->toStartWith('NOMSA-')->and($view['link'])->toEndWith('/r/'.$view['code'])->and($view['joined'])->toBe(0);
    app('auth')->forgetGuards();
    $this->flushSession();

    // The shared link remembers the code and opens sign-up.
    $this->get('/r/'.strtolower($view['code']))->assertRedirect('/sign-up?ref='.$view['code'])->assertCookie('lumora_ref', $view['code']);

    [$thandi, $child, $sub] = joinAndCheckout($this, '0827771234', $view['code']);
    $ref = Referral::query()->where('referred_user_id', $thandi->id)->sole();
    expect($ref->referrer_user_id)->toBe($this->nomsa->id)->and($ref->status)->toBe('joined');

    $this->post('/api/v1/webhooks/payfast', refItn($sub))->assertOk();
    expect($ref->refresh()->status)->toBe('rewarded')->and($ref->grants)->toHaveCount(2);
    // Thandi's child already has paid Premium; Nomsa's child gets a 30-day Premium grant.
    expect(app(EntitlementService::class)->for($this->nomsaKid->refresh())['plan'])->toBe('premium')
        ->and(Subscription::query()->where('learner_profile_id', $this->nomsaKid->id)->where('source', 'hq_grant')->value('grant_reason'))->toBe('A family joined with your code');
    $counts = $this->actingAs($this->nomsa, 'web')->getJson('/api/v1/referrals', $this->web)->json('data');
    expect($counts['joined'])->toBe(1)->and($counts['rewarded'])->toBe(1)->and(json_encode($counts))->not->toContain('Thandi');

    // A refunded first payment takes the rewards back.
    app(BillingService::class)->refund(Payment::query()->where('subscription_id', $sub->id)->sole(), $this->nomsa, null, 'Changed mind', selfService: false);
    expect($ref->refresh()->status)->toBe('void')->and($ref->void_reason)->toBe('refunded');
    EntitlementService::forget($this->nomsaKid->id);
    expect(app(EntitlementService::class)->for($this->nomsaKid)['plan'])->toBe('standard');
});

it('earns nothing for referring your own second email', function () {
    $code = app(Referrals::class)->codeFor($this->nomsa);
    $token = verifiedToken('nomsa+kids@example.co.za', 'sign_up');
    $this->postJson('/session/register', ['verification_token' => $token, 'name' => 'Nomsa D', 'password' => 'Str0ng-pass-word!', 'accept_terms' => true, 'ref' => $code], $this->web)->assertCreated();
    expect(Referral::query()->latest('id')->first()->status)->toBe('void')->and(Referral::query()->latest('id')->first()->void_reason)->toBe('same_person');
});

it('tracks a radio campaign with its own reward, funnel and cap; and lets a parent change their code once', function () {
    [$admin, $secret] = staffWith2fa();
    signInHq($admin, $secret);
    $this->post('/hq/growth/campaigns', ['code' => 'backtoschool', 'name' => 'Back to school (radio)', 'source' => 'radio', 'reward_plan' => 'premium', 'reward_days' => 14, 'max_uses' => 1, 'status' => 'active'])->assertSessionHasNoErrors();
    $campaign = Campaign::query()->where('code', 'BACKTOSCHOOL')->sole();
    app('auth')->forgetGuards();
    $this->flushSession();

    [$thandi, $child, $sub] = joinAndCheckout($this, '0827771235', 'BackToSchool');
    $this->post('/api/v1/webhooks/payfast', refItn($sub))->assertOk();
    expect(Referral::query()->where('referred_user_id', $thandi->id)->value('status'))->toBe('rewarded')
        ->and(Subscription::query()->where('learner_profile_id', $child->id)->where('source', 'hq_grant')->value('grant_reason'))->toBe('Campaign BACKTOSCHOOL');
    // The cap of one use closes the campaign: the next family is not linked.
    $second = parentUser(['phone' => '+27827771236', 'email' => 'second@example.co.za']);
    expect(app(Referrals::class)->attach($second, 'BACKTOSCHOOL'))->toBeNull();

    $this->travel(2)->minutes();
    signInHq($admin, $secret);
    $this->get('/hq/growth')->assertOk()->assertInertia(fn ($p) => $p->component('hq/Growth')->where('campaigns.0.code', 'BACKTOSCHOOL')->where('campaigns.0.funnel.signups', 1)->where('campaigns.0.funnel.paid', 1)->where('campaigns.0.open', false));
    app('auth')->forgetGuards();
    $this->flushSession();

    $this->actingAs($this->nomsa, 'web')->putJson('/api/v1/referrals/code', ['code' => 'backtoschool'], $this->web)->assertUnprocessable();
    $this->putJson('/api/v1/referrals/code', ['code' => 'nomsa-reads'], $this->web)->assertOk()->assertJsonPath('data.code', 'NOMSA-READS')->assertJsonPath('data.changed', true);
    $this->putJson('/api/v1/referrals/code', ['code' => 'nomsa-again'], $this->web)->assertUnprocessable();
});

it('shows Insights v2: range, funnel, cohorts, breakdowns, paid children with family plans, referrals and CSV with small numbers hidden', function () {
    $code = app(Referrals::class)->codeFor($this->nomsa);
    [$thandi, $child, $sub] = joinAndCheckout($this, '0827771237', $code);
    $this->post('/api/v1/webhooks/payfast', refItn($sub))->assertOk();
    DB::table('learning_days')->insert(['learner_profile_id' => $child->id, 'date' => now('Africa/Johannesburg')->toDateString(), 'items' => 3, 'seconds' => 600, 'created_at' => now(), 'updated_at' => now()]);

    [$admin, $secret] = staffWith2fa();
    signInHq($admin, $secret);
    $this->get('/hq/insights?range=7')->assertOk()->assertInertia(fn ($p) => $p->component('hq/Insights')->where('range', '7')
        ->where('v2.funnel.signups', 2)->where('v2.funnel.child', 2)->where('v2.funnel.paid', 1)->where('v2.paid.children', 1)->where('v2.referrals.rewarded', 1)->where('v2.referrals.referrers.0.name', 'Nomsa D.')
        ->has('v2.cohorts', 8)->has('v2.breakdowns.world')->has('v2.breakdowns.voice'));
    $csv = (string) $this->get('/hq/insights/funnel.csv?range=7')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->getContent();
    expect($csv)->toContain('"signups","fewer than 5"')->and($csv)->not->toContain('"signups","1"');
    $this->get('/hq/insights/nothing.csv')->assertNotFound();
});
