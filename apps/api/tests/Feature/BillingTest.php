<?php

use App\Domain\Billing\BillingService;
use App\Domain\Billing\EntitlementService;
use App\Domain\Billing\Gateways\PayFastGateway;
use App\Domain\Billing\SubscriptionSource;
use App\Domain\Billing\SubscriptionStatus;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Platform\PlatformSettings;
use App\Models\BillingEvent;
use App\Models\LearnerProfile;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use Database\Seeders\PlanSeeder;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Spatie\Activitylog\Models\Activity;

const PF_PASS = 'jt7NOE43FZPn';

beforeEach(function () {
    seedRoles();
    $this->seed(PlanSeeder::class);
    $this->parent = parentUser(['email' => 'nomsa@example.co.za', 'name' => 'Nomsa Dlamini']);
    $this->learner = LearnerProfile::factory()->create(['guardian_user_id' => $this->parent->id, 'first_name' => 'Lwazi', 'date_of_birth' => now()->subYears(10)->toDateString()]);
    $this->web = ['Referer' => config('app.url')];

    $integrations = app(IntegrationManager::class);
    $integrations->save('payfast', ['merchant_id' => '10000100', 'merchant_key' => '46f0cd694581a', 'passphrase' => PF_PASS], true);
    $integrations->save('paystack', ['public_key' => 'pk_test_x', 'secret_key' => 'sk_test_secret'], true);

    Http::swap(new HttpFactory);
    Http::fake([
        'sandbox.payfast.co.za/eng/query/validate' => Http::response('VALID'),
        'api.payfast.co.za/*' => Http::response(['code' => 200, 'status' => 'success', 'data' => ['response' => true]]),
        'api.paystack.co/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/abc123']]),
        'api.paystack.co/plan' => Http::response(['status' => true, 'data' => ['plan_code' => 'PLN_premium']]),
        'api.paystack.co/*' => Http::response(['status' => true, 'data' => ['id' => 555]]),
    ]);
});

/** A PayFast ITN, signed the way PayFast signs it. */
function itn(Subscription $s, array $overrides = []): array
{
    $fields = $overrides + [
        'm_payment_id' => 'sub-'.$s->id,
        'pf_payment_id' => (string) random_int(100000, 999999),
        'payment_status' => 'COMPLETE',
        'item_name' => 'Lumora Premium',
        'amount_gross' => number_format($s->price_cents / 100, 2, '.', ''),
        'amount_fee' => '-1.10',
        'amount_net' => '46.89',
        'custom_int1' => (string) $s->id,
        'name_first' => 'Nomsa',
        'email_address' => 'nomsa@example.co.za',
        'merchant_id' => '10000100',
        'token' => 'dc0521d3-55fe-269b-fa00-b647310d760f',
        'billing_date' => now()->toDateString(),
    ];
    $fields['signature'] = PayFastGateway::itnSignature($fields, PF_PASS);

    return $fields;
}

function startPremium($test, string $gateway = 'payfast', string $plan = 'premium'): Subscription
{
    $test->actingAs($test->parent)->postJson("/api/v1/learners/{$test->learner->uuid}/billing/checkout", ['plan' => $plan, 'gateway' => $gateway], $test->web)->assertOk();

    return Subscription::query()->latest('id')->firstOrFail();
}

function activeSub(LearnerProfile $learner, string $plan, int $price, array $attributes = []): Subscription
{
    return Subscription::create($attributes + [
        'learner_profile_id' => $learner->id,
        'payer_user_id' => $learner->guardian_user_id,
        'plan_id' => Plan::where('key', $plan)->value('id'),
        'source' => SubscriptionSource::Web,
        'gateway' => 'payfast',
        'gateway_reference' => 'tok-'.$plan,
        'status' => SubscriptionStatus::Active,
        'price_cents' => $price,
        'current_period_start' => now(),
        'current_period_end' => now()->addMonth(),
    ]);
}

it('starts a PayFast subscription with a correctly signed sandbox form', function () {
    $this->actingAs($this->parent);
    $res = $this->postJson("/api/v1/learners/{$this->learner->uuid}/billing/checkout", ['plan' => 'premium', 'gateway' => 'payfast'], $this->web)->assertOk();

    $form = $res->json('data');
    expect($form['url'])->toBe('https://sandbox.payfast.co.za/eng/process')
        ->and($form['method'])->toBe('POST')
        ->and($form['fields']['amount'])->toBe('47.99')
        ->and($form['fields']['recurring_amount'])->toBe('47.99')
        ->and($form['fields']['subscription_type'])->toBe('1')
        ->and($form['fields']['frequency'])->toBe('3')
        ->and($form['fields']['notify_url'])->toEndWith('/api/v1/webhooks/payfast');

    $signature = $form['fields']['signature'];
    unset($form['fields']['signature']);
    expect($signature)->toBe(PayFastGateway::checkoutSignature($form['fields'], PF_PASS));

    $s = Subscription::query()->latest('id')->first();
    expect($s->status)->toBe(SubscriptionStatus::Pending)->and($s->gateway)->toBe('payfast');
    expect(app(EntitlementService::class)->for($this->learner)['plan'])->toBe('standard');
});

it('activates the plan from a verified PayFast ITN, once, with a receipt', function () {
    $s = startPremium($this);
    $payload = itn($s);

    $this->post('/api/v1/webhooks/payfast', $payload)->assertOk();
    $this->post('/api/v1/webhooks/payfast', $payload)->assertOk(); // PayFast retries: applied once

    $s->refresh();
    expect($s->status)->toBe(SubscriptionStatus::Active)
        ->and($s->gateway_reference)->toBe('dc0521d3-55fe-269b-fa00-b647310d760f')
        ->and($s->current_period_end->isAfter(now()->addDays(27)))->toBeTrue()
        ->and(Payment::count())->toBe(1)
        ->and(Payment::first()->receipt_number)->toMatch('/^LUM-\d{4}-\d{6}$/')
        ->and(Payment::first()->vat_cents)->toBe(0)
        ->and(app(EntitlementService::class)->for($this->learner)['plan'])->toBe('premium');

    // Server confirmation was asked for, and names/emails are not kept in the event log.
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/eng/query/validate'));
    expect(BillingEvent::first()->payload)->not->toHaveKey('email_address')->not->toHaveKey('name_first');
});

it('rejects an ITN with a bad signature, an unconfirmed ITN and an underpayment', function () {
    $s = startPremium($this);

    $forged = itn($s);
    $forged['amount_gross'] = '0.01';
    $this->post('/api/v1/webhooks/payfast', $forged)->assertStatus(400);
    expect(Activity::where('event', 'webhook_rejected')->count())->toBe(1);

    $underpaid = itn($s, ['amount_gross' => '1.00']);
    $this->post('/api/v1/webhooks/payfast', $underpaid)->assertOk();
    expect($s->refresh()->status)->toBe(SubscriptionStatus::Pending)
        ->and(Activity::where('event', 'payment_amount_mismatch')->exists())->toBeTrue();

    Http::swap(new HttpFactory);
    Http::fake(['sandbox.payfast.co.za/eng/query/validate' => Http::response('INVALID')]);
    $this->post('/api/v1/webhooks/payfast', itn($s))->assertStatus(400);
    expect($s->refresh()->status)->toBe(SubscriptionStatus::Pending)->and(Payment::count())->toBe(0);
});

it('renews on the next PayFast ITN and marks a failed renewal past due with grace', function () {
    $s = startPremium($this);
    $this->post('/api/v1/webhooks/payfast', itn($s))->assertOk();
    $end = $s->refresh()->current_period_end;

    $this->travelTo($end->copy()->addHour());
    $this->post('/api/v1/webhooks/payfast', itn($s))->assertOk();
    expect(Payment::count())->toBe(2)->and($s->refresh()->current_period_end->isAfter($end->copy()->addDays(27)))->toBeTrue();

    $this->post('/api/v1/webhooks/payfast', itn($s, ['payment_status' => 'FAILED']))->assertOk();
    expect($s->refresh()->status)->toBe(SubscriptionStatus::PastDue)
        ->and($s->grace_until->isAfter(now()->addDays(6)))->toBeTrue()
        ->and(app(EntitlementService::class)->for($this->learner)['plan'])->toBe('premium');
});

it('takes Paystack payments by verified webhook only', function () {
    $res = $this->actingAs($this->parent)->postJson("/api/v1/learners/{$this->learner->uuid}/billing/checkout", ['plan' => 'premium', 'gateway' => 'paystack'], $this->web)->assertOk();
    expect($res->json('data.url'))->toBe('https://checkout.paystack.com/abc123')->and($res->json('data.method'))->toBe('GET');
    $s = Subscription::query()->latest('id')->first();
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/transaction/initialize') && $r['plan'] === 'PLN_premium' && $r['amount'] === 4799 && $r['currency'] === 'ZAR');

    $body = json_encode(['event' => 'charge.success', 'data' => [
        'id' => 9001, 'reference' => 'lum-sub-'.$s->id, 'amount' => 4799, 'metadata' => ['subscription_id' => $s->id],
        'customer' => ['email' => 'nomsa@example.co.za', 'customer_code' => 'CUS_1'], 'authorization' => ['authorization_code' => 'AUTH_1', 'last4' => '4081'],
    ]]);

    $this->call('POST', '/api/v1/webhooks/paystack', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => 'nope'], $body)->assertStatus(400);
    expect($s->refresh()->status)->toBe(SubscriptionStatus::Pending);

    $this->call('POST', '/api/v1/webhooks/paystack', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, 'sk_test_secret')], $body)->assertOk();
    expect($s->refresh()->status)->toBe(SubscriptionStatus::Active)
        ->and($s->gateway_meta['authorization_code'])->toBe('AUTH_1')
        ->and(BillingEvent::first()->payload['data'])->not->toHaveKey('authorization');
});

it('shows the plan read-only in the app with no prices, and refuses purchases from the app', function () {
    activeSub($this->learner, 'premium', 4799);
    $token = $this->parent->createToken('phone', ['guardian'])->plainTextToken;

    $this->withToken($token)->getJson("/api/v1/learners/{$this->learner->uuid}/billing", ['X-Lumora-Client' => 'app'])->assertOk()
        ->assertJsonPath('data.plan.key', 'premium')
        ->assertJsonPath('data.plan.price_display', null)
        ->assertJsonPath('data.manage_on_web', true)
        ->assertJsonMissingPath('data.payments')
        ->assertJsonMissingPath('data.gateways');
    $this->withToken($token)->getJson('/api/v1/plans', ['X-Lumora-Client' => 'app'])->assertJsonPath('data.1.price_cents', null);

    $this->withToken($token)->postJson("/api/v1/learners/{$this->learner->uuid}/billing/checkout", ['plan' => 'platinum', 'gateway' => 'payfast'])
        ->assertForbidden()->assertJsonPath('reason', 'manage_on_web');
});

it('never lets a child token or another parent see or change billing', function () {
    $s = activeSub($this->learner, 'premium', 4799);
    $child = $this->parent->createToken('kid', ['learner:'.$this->learner->uuid])->plainTextToken;
    $this->withToken($child)->postJson("/api/v1/learners/{$this->learner->uuid}/billing/cancel")->assertForbidden();

    $other = parentUser(['phone' => '+27829998888']);
    $this->actingAs($other)->getJson("/api/v1/learners/{$this->learner->uuid}/billing", $this->web)->assertForbidden();
    expect($s->refresh()->status)->toBe(SubscriptionStatus::Active);
});

it('cancels at the end of the paid month and tells PayFast to stop', function () {
    $s = activeSub($this->learner, 'premium', 4799);
    $this->actingAs($this->parent)->postJson("/api/v1/learners/{$this->learner->uuid}/billing/cancel", [], $this->web)->assertOk()
        ->assertJsonPath('data.subscription.status', 'cancelled')
        ->assertJsonPath('data.subscription.renews', false)
        ->assertJsonPath('data.plan.key', 'premium');

    Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && str_contains($r->url(), '/subscriptions/tok-premium/cancel?testing=true') && $r->hasHeader('signature'));
    expect(Activity::where('event', 'subscription_cancelled')->exists())->toBeTrue();
});

it('sends the parent to the gateway to replace the card', function () {
    $s = activeSub($this->learner, 'premium', 4799);
    $this->actingAs($this->parent)->postJson("/api/v1/learners/{$this->learner->uuid}/billing/card", [], $this->web)->assertOk()
        ->assertJsonPath('data.url', 'https://sandbox.payfast.co.za/eng/recurring/update/tok-premium?return='.rawurlencode(url("/parent/children/{$this->learner->uuid}?tab=plan")));

    $s->update(['gateway' => 'paystack', 'gateway_reference' => 'SUB_1']);
    Http::swap(new HttpFactory);
    Http::fake(['api.paystack.co/subscription/SUB_1/manage/link' => Http::response(['status' => true, 'data' => ['link' => 'https://paystack.com/manage/subscriptions/SUB_1?token=t']])]);
    $this->postJson("/api/v1/learners/{$this->learner->uuid}/billing/card", [], $this->web)->assertJsonPath('data.url', 'https://paystack.com/manage/subscriptions/SUB_1?token=t');
});

it('moves to a smaller plan from the next renewal', function () {
    $s = activeSub($this->learner, 'platinum', 9699);
    $this->actingAs($this->parent)->postJson("/api/v1/learners/{$this->learner->uuid}/billing/change", ['plan' => 'premium'], $this->web)->assertOk()
        ->assertJsonPath('data.subscription.downgrade_to', 'Premium')
        ->assertJsonPath('data.plan.key', 'platinum');
    Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PATCH' && str_contains($r->url(), '/subscriptions/tok-platinum/update') && $r['amount'] === 4799);

    // At renewal PayFast charges R47.99 and the plan becomes Premium.
    $this->travelTo($s->current_period_end->copy()->addHour());
    $this->post('/api/v1/webhooks/payfast', itn($s, ['amount_gross' => '47.99', 'token' => 'tok-platinum']))->assertOk();
    expect($s->refresh()->plan->key)->toBe('premium')->and($s->price_cents)->toBe(4799)->and($s->downgrade_to_plan_id)->toBeNull();
});

it('upgrades straight away and refunds the unused days of the old plan', function () {
    $old = activeSub($this->learner, 'premium', 4799, ['current_period_start' => now()->subDays(10), 'current_period_end' => now()->addDays(20)]);
    Payment::create(['subscription_id' => $old->id, 'amount_cents' => 4799, 'status' => 'paid', 'gateway' => 'payfast', 'gateway_payment_id' => 'pf-old', 'paid_at' => now()->subDays(10), 'receipt_number' => 'LUM-2026-000001']);

    $new = startPremium($this, 'payfast', 'platinum');
    expect($new->gateway_meta['replaces'])->toBe($old->id);
    $this->post('/api/v1/webhooks/payfast', itn($new, ['token' => 'tok-new']))->assertOk();

    expect($old->refresh()->status)->toBe(SubscriptionStatus::Expired)
        ->and(app(EntitlementService::class)->for($this->learner)['plan'])->toBe('platinum')
        ->and(Payment::where('gateway_payment_id', 'pf-old')->first()->refunded_cents)->toBeGreaterThan(2900)->toBeLessThan(3400);
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/refunds/pf-old'));
});

it('refuses checkout for the plan already held, a downgrade by checkout, and store plans', function () {
    activeSub($this->learner, 'platinum', 9699);
    $this->actingAs($this->parent);
    $url = "/api/v1/learners/{$this->learner->uuid}/billing/checkout";
    $this->postJson($url, ['plan' => 'platinum', 'gateway' => 'payfast'], $this->web)->assertStatus(422)->assertJsonPath('reason', 'already_on_plan');
    $this->postJson($url, ['plan' => 'premium', 'gateway' => 'payfast'], $this->web)->assertStatus(422)->assertJsonPath('reason', 'use_downgrade');
    $this->postJson($url, ['plan' => 'standard', 'gateway' => 'payfast'], $this->web)->assertStatus(422)->assertJsonPath('reason', 'invalid_plan');

    Subscription::query()->update(['source' => SubscriptionSource::Apple->value]);
    EntitlementService::forget($this->learner->id);
    $this->postJson($url, ['plan' => 'premium', 'gateway' => 'payfast'], $this->web)->assertStatus(422)->assertJsonPath('reason', 'store_subscription');
});

it('lets the parent refund the first month within the window, and not after', function () {
    $s = startPremium($this);
    $this->post('/api/v1/webhooks/payfast', itn($s))->assertOk();
    $payment = Payment::first();

    $billing = $this->getJson("/api/v1/learners/{$this->learner->uuid}/billing", $this->web)->assertOk();
    expect($billing->json('data.payments.0.refundable'))->toBeTrue();

    $this->travel(8)->days();
    $this->postJson("/api/v1/learners/{$this->learner->uuid}/billing/payments/{$payment->id}/refund", [], $this->web)
        ->assertStatus(422)->assertJsonPath('reason', 'refund_window_closed');

    $this->travelBack();
    $this->postJson("/api/v1/learners/{$this->learner->uuid}/billing/payments/{$payment->id}/refund", [], $this->web)->assertOk()
        ->assertJsonPath('data.plan.key', 'standard');
    expect($payment->refresh()->status)->toBe('refunded')->and($payment->refunded_cents)->toBe(4799);
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), "/refunds/{$payment->gateway_payment_id}") && $r['amount'] === 4799);
});

it('downloads a PDF receipt, as a tax invoice when Lumora has a VAT number', function () {
    $s = startPremium($this);
    $this->post('/api/v1/webhooks/payfast', itn($s))->assertOk();
    $payment = Payment::first();

    $res = $this->get("/api/v1/learners/{$this->learner->uuid}/billing/payments/{$payment->id}/receipt", $this->web)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($res->getContent())->toStartWith('%PDF-1.4')->toContain('RECEIPT')->toContain($payment->receipt_number)->not->toContain('VAT at 15%');

    $settings = app(PlatformSettings::class);
    $settings->setText('vat_number', '4123456789');
    $settings->setText('business_name', 'Khumo Learning (Pty) Ltd');
    $s2 = startPremium($this, 'payfast', 'platinum');
    $this->post('/api/v1/webhooks/payfast', itn($s2, ['token' => 'tok-2']))->assertOk();
    $taxed = Payment::latest('id')->first();
    expect($taxed->vat_cents)->toBe((int) round(9699 * 15 / 115));

    $pdf = $this->get("/api/v1/learners/{$this->learner->uuid}/billing/payments/{$taxed->id}/receipt", $this->web)->getContent();
    expect($pdf)->toContain('TAX INVOICE')->toContain('VAT number: 4123456789')->toContain('Khumo Learning \\(Pty\\) Ltd');
});

it('reminds during grace and returns to Standard when grace ends; drops unfinished checkouts', function () {
    enableMessaging();
    $s = activeSub($this->learner, 'premium', 4799, ['current_period_end' => now()->subDays(3)]);
    $abandoned = startPremium($this, 'payfast', 'platinum');
    $abandoned->forceFill(['created_at' => now()->subDays(2)])->save();

    app(BillingService::class)->sweep();
    expect($s->refresh()->status)->toBe(SubscriptionStatus::PastDue)->and($abandoned->refresh()->status)->toBe(SubscriptionStatus::Expired);
    expect($s->gateway_meta['reminders'] ?? [])->toBe([1]);

    $this->travel(2)->days();
    app(BillingService::class)->sweep();
    expect($s->refresh()->gateway_meta['reminders'])->toBe([1, 3]);

    $this->travel(6)->days();
    app(BillingService::class)->sweep();
    EntitlementService::forget($this->learner->id);
    expect($s->refresh()->status)->toBe(SubscriptionStatus::Expired)
        ->and(app(EntitlementService::class)->for($this->learner)['plan'])->toBe('standard');
});

it('lets HQ admins refund any amount, but not support staff', function () {
    $s = activeSub($this->learner, 'premium', 4799);
    $payment = Payment::create(['subscription_id' => $s->id, 'amount_cents' => 4799, 'status' => 'paid', 'gateway' => 'paystack', 'gateway_payment_id' => 'ref-1', 'paid_at' => now()->subMonths(2), 'receipt_number' => 'LUM-2026-000009']);

    [$support, $supportSecret] = staffWith2fa('support', 'help@lumora.co.za');
    signInHq($support, $supportSecret);
    $this->get('/hq/payments?q=000009')->assertOk()->assertInertia(fn ($page) => $page->component('hq/Payments')->has('payments', 1));
    $this->post("/hq/payments/{$payment->id}/refund", ['amount_rand' => '10', 'reason' => 'Goodwill'])->assertForbidden();
    $this->post('/hq/sign-out');

    [$admin, $secret] = staffWith2fa();
    signInHq($admin, $secret);
    $this->post("/hq/payments/{$payment->id}/refund", ['amount_rand' => '20.00', 'reason' => 'Lesson outage'])->assertRedirect();
    expect($payment->refresh()->refunded_cents)->toBe(2000)->and($payment->status)->toBe('partially_refunded')
        ->and($s->refresh()->status)->toBe(SubscriptionStatus::Active);
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/refund') && $r['transaction'] === 'ref-1' && $r['amount'] === 2000);
    expect(Activity::where('event', 'payment_refunded')->first()->properties['reason'])->toBe('Lesson outage');

    $this->get("/hq/payments/{$payment->id}/receipt")->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

it('tests payment, speech and storage connections live', function () {
    Http::swap(new HttpFactory);
    Http::fake([
        'payments.yoco.com/*' => Http::response(['message' => 'Unauthorized'], 401),
        'stagingapi.ozow.com/*' => Http::response([]),
        'sandbox-card.peachpayments.com/*' => Http::response(['result' => ['code' => '800.900.300', 'description' => 'invalid authentication']], 400),
        'lumora-media.s3.af-south-1.amazonaws.com/*' => Http::sequence()->push('', 200)->push('Lumora connection test', 200)->push('', 204),
        'api.payfast.co.za/ping*' => Http::response('"API v1"'),
        'api.paystack.co/balance' => Http::response(['status' => true, 'data' => []]),
        'southafricanorth.tts.speech.microsoft.com/*' => Http::response([['Locale' => 'zu-ZA'], ['Locale' => 'zu-ZA'], ['Locale' => 'en-ZA']]),
    ]);
    $integrations = app(IntegrationManager::class);

    expect($integrations->test('payfast')->ok)->toBeTrue()
        ->and($integrations->test('paystack')->message)->toContain('test keys');

    $integrations->save('azure_speech', ['key' => 'k', 'region' => 'southafricanorth'], true);
    expect($integrations->test('azure_speech')->message)->toContain('2 isiZulu');

    $integrations->save('yoco', ['public_key' => 'pk', 'secret_key' => 'bad'], true);
    $integrations->save('ozow', ['site_code' => 'TST-1', 'private_key' => 'p', 'api_key' => 'k'], true);
    $integrations->save('peach', ['entity_id' => '8a82', 'access_token' => 'bad'], true);
    expect($integrations->test('yoco')->ok)->toBeFalse()
        ->and($integrations->test('ozow')->message)->toBe('Connected to Ozow (test environment).')
        ->and($integrations->test('peach')->message)->toContain('rejected');
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'GetTransactionByReference?siteCode=TST-1') && $r->header('ApiKey') === ['k']);

    // S3: the read-back must match what was written; the request is SigV4-signed.
    $integrations->save('s3', ['key' => 'AKIA', 'secret' => 's', 'region' => 'af-south-1', 'bucket' => 'lumora-media'], true);
    $result = $integrations->test('s3');
    expect($result->ok)->toBeFalse()->and($result->message)->toContain('could not read it back');
    Http::assertSent(fn (HttpRequest $r) => $r->method() === 'PUT' && str_starts_with($r->header('Authorization')[0] ?? '', 'AWS4-HMAC-SHA256 Credential=AKIA/'));
});

it('saves receipt business details in HQ settings with VAT number checks', function () {
    [$admin, $secret] = staffWith2fa();
    signInHq($admin, $secret);
    $base = collect(PlatformSettings::DEFINITIONS)->map(fn ($d) => $d['default'])->all();

    $this->put('/hq/settings', $base + ['vat_number' => '12345'])->assertSessionHasErrors('vat_number');
    $this->put('/hq/settings', $base + ['vat_number' => '4123456789', 'business_name' => 'Khumo Learning', 'support_email' => 'help@lumora.co.za'])->assertSessionHasNoErrors();
    expect(app(PlatformSettings::class)->vatRegistered())->toBeTrue()
        ->and(app(PlatformSettings::class)->text('business_name'))->toBe('Khumo Learning');
});
