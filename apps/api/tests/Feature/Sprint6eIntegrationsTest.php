<?php

use App\Domain\Billing\BillingException;
use App\Domain\Billing\BillingService;
use App\Domain\Billing\Gateways;
use App\Domain\Billing\Gateways\OzowGateway;
use App\Domain\Billing\SubscriptionStatus;
use App\Domain\Integrations\IntegrationCategory;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Messaging\MessageRouter;
use App\Domain\Messaging\OutboundMessage;
use App\Models\IntegrationSetting;
use App\Models\LearnerProfile;
use App\Models\Payment;
use App\Models\Subscription;
use Database\Seeders\PlanSeeder;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    seedRoles();
    $this->seed(PlanSeeder::class);
    $this->parent = parentUser(['email' => 'nomsa@example.co.za', 'name' => 'Nomsa Dlamini']);
    $this->learner = LearnerProfile::factory()->create(['guardian_user_id' => $this->parent->id, 'first_name' => 'Lwazi', 'date_of_birth' => now()->subYears(10)->toDateString()]);
    $this->web = ['Referer' => config('app.url')];
    $this->billing = "/api/v1/learners/{$this->learner->uuid}/billing";
    Http::swap(new HttpFactory);
});

afterEach(fn () => Date::setTestNow());

/** A Yoco Checkout webhook signed with Standard Webhooks. */
function yocoHook(string $secret, array $body, ?int $time = null): array
{
    $json = json_encode($body);
    $id = 'msg_'.bin2hex(random_bytes(4));
    $ts = (string) ($time ?? time());
    $sig = base64_encode(hash_hmac('sha256', "{$id}.{$ts}.{$json}", base64_decode(substr($secret, 6)), true));

    return [$json, ['CONTENT_TYPE' => 'application/json', 'HTTP_WEBHOOK_ID' => $id, 'HTTP_WEBHOOK_TIMESTAMP' => $ts, 'HTTP_WEBHOOK_SIGNATURE' => "v1,{$sig}"]];
}

it('sends email through SendGrid and Everlytic, and checks their keys', function () {
    $m = app(IntegrationManager::class);
    $m->save('sendgrid', ['api_key' => 'SG.x', 'from_address' => 'hello@lumora.co.za'], true);
    Http::fake([
        'api.sendgrid.com/v3/mail/send' => Http::response('', 202, ['X-Message-Id' => 'sg-1']),
        'api.sendgrid.com/v3/scopes' => Http::sequence()->push(['scopes' => ['mail.send']])->push(['scopes' => ['stats.read']]),
        'api.everlytic.net/*' => Http::response(['transaction' => [['id' => 'ev-1']]]),
    ]);
    $log = app(MessageRouter::class)->send(new OutboundMessage(IntegrationCategory::Email, 'p@example.co.za', 'Hello', 'test', 'Test'));
    expect($log->refresh()->provider_message_id)->toBe('sg-1');
    expect($m->test('sendgrid')->ok)->toBeTrue()->and($m->test('sendgrid')->message)->toContain('Mail Send');

    $m->save('sendgrid', ['api_key' => 'SG.x', 'from_address' => 'hello@lumora.co.za'], false);
    $m->save('everlytic', ['username' => 'lumora', 'api_key' => 'k', 'from_address' => 'hello@lumora.co.za'], true);
    expect($m->test('everlytic')->message)->toContain('test address');
    $m->save('everlytic', ['username' => 'lumora', 'api_key' => 'k', 'from_address' => 'hello@lumora.co.za', 'test_address' => 'ops@lumora.co.za'], true);
    expect($m->test('everlytic')->ok)->toBeTrue();
    $log = app(MessageRouter::class)->send(new OutboundMessage(IntegrationCategory::Email, 'p@example.co.za', 'Hello', 'test', 'Test'));
    expect($log->refresh()->provider_message_id)->toBe('ev-1');
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'everlytic') && $r['headers']['to'][0]['email'] === 'p@example.co.za' && $r->header('Authorization')[0] === 'Basic '.base64_encode('lumora:k'));
});

it('sells prepaid months through Yoco, verified by a Standard Webhooks signature', function () {
    app(IntegrationManager::class)->save('yoco', ['public_key' => 'pk_test', 'secret_key' => 'sk_test_y'], true);
    Http::fake([
        'payments.yoco.com/api/webhooks' => Http::sequence()->push([])->push(['id' => 'wh_1', 'secret' => 'whsec_'.base64_encode('yoco-secret-32-bytes-long-123456')]),
        'payments.yoco.com/api/checkouts' => Http::response(['id' => 'ch_1', 'redirectUrl' => 'https://c.yoco.com/checkout/ch_1']),
    ]);
    // "Test connection" registers the webhook and keeps its secret.
    expect(app(IntegrationManager::class)->test('yoco')->message)->toContain('registered the payment webhook');
    $secret = (string) IntegrationSetting::where('provider', 'yoco')->first()->credentials['webhook_secret'];
    expect($secret)->toStartWith('whsec_');

    $this->actingAs($this->parent)->getJson($this->billing, $this->web)->assertJsonPath('data.gateway_modes.yoco', 'prepaid');
    $this->actingAs($this->parent)->postJson("{$this->billing}/checkout", ['plan' => 'premium', 'gateway' => 'yoco', 'months' => 2], $this->web)->assertUnprocessable();
    $res = $this->actingAs($this->parent)->postJson("{$this->billing}/checkout", ['plan' => 'premium', 'gateway' => 'yoco', 'months' => 3], $this->web)->assertOk();
    expect($res->json('data.url'))->toBe('https://c.yoco.com/checkout/ch_1');
    $s = Subscription::latest('id')->first();
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/api/checkouts') && $r['amount'] === 4799 * 3 && $r['metadata']['subscription_id'] === (string) $s->id);

    $event = ['id' => 'evt_1', 'type' => 'payment.succeeded', 'payload' => ['id' => 'p_1', 'amount' => 4799 * 3, 'currency' => 'ZAR', 'metadata' => ['checkoutId' => 'ch_1', 'subscription_id' => (string) $s->id]]];
    [$json, $headers] = yocoHook($secret, $event, time() - 600);
    $this->call('POST', '/api/v1/webhooks/yoco', [], [], [], $headers, $json)->assertStatus(400); // too old
    [$json, $headers] = yocoHook('whsec_'.base64_encode('wrong'), $event);
    $this->call('POST', '/api/v1/webhooks/yoco', [], [], [], $headers, $json)->assertStatus(400);
    [$json, $headers] = yocoHook($secret, $event);
    $this->call('POST', '/api/v1/webhooks/yoco', [], [], [], $headers, $json)->assertOk();

    $s->refresh();
    expect($s->status)->toBe(SubscriptionStatus::Active)->and($s->cancel_at_period_end)->toBeTrue()
        ->and((int) round($s->current_period_start->diffInMonths($s->current_period_end)))->toBe(3)
        ->and(Payment::sole()->gateway_payment_id)->toBe('ch_1');
    $this->actingAs($this->parent)->getJson($this->billing, $this->web)->assertJsonPath('data.subscription.prepaid', true)->assertJsonPath('data.subscription.renews', false);
    $this->actingAs($this->parent)->postJson("{$this->billing}/cancel", [], $this->web)->assertStatus(422);
});

it('extends a prepaid plan from its end date when the family pays again, and reminds before it ends', function () {
    app(IntegrationManager::class)->save('yoco', ['public_key' => 'pk', 'secret_key' => 'sk_test_y', 'webhook_secret' => 'whsec_'.base64_encode('k')], true);
    Http::fake(['payments.yoco.com/api/checkouts' => Http::response(['id' => 'ch_x', 'redirectUrl' => 'https://c.yoco.com/x'])]);
    $pay = function (int $months): Subscription {
        $this->actingAs($this->parent)->postJson("{$this->billing}/checkout", ['plan' => 'premium', 'gateway' => 'yoco', 'months' => $months], $this->web)->assertOk();
        $s = Subscription::latest('id')->first();
        [$json, $headers] = yocoHook('whsec_'.base64_encode('k'), ['id' => 'evt_'.$s->id, 'type' => 'payment.succeeded', 'payload' => ['id' => 'p_'.$s->id, 'amount' => 4799 * $months, 'metadata' => ['checkoutId' => 'ch_'.$s->id, 'subscription_id' => (string) $s->id]]]);
        $this->call('POST', '/api/v1/webhooks/yoco', [], [], [], $headers, $json)->assertOk();

        return $s;
    };
    $first = $pay(1);
    $end = $first->refresh()->current_period_end;
    $second = $pay(3);
    expect($second->refresh()->status)->toBe(SubscriptionStatus::Expired)->and($second->gateway_meta['merged_into'])->toBe($first->id)
        ->and($first->refresh()->current_period_end->toDateString())->toBe($end->copy()->addMonthsNoOverflow(3)->toDateString())
        ->and(Payment::where('subscription_id', $first->id)->count())->toBe(2);

    Date::setTestNow($first->current_period_end->copy()->subDays(6));
    app(BillingService::class)->sweep();
    expect($first->refresh()->gateway_meta['prepaid_reminders'])->toBe([7]);
    Date::setTestNow($first->current_period_end->copy()->addHour());
    app(BillingService::class)->sweep();
    expect($first->refresh()->status)->toBe(SubscriptionStatus::Expired);
});

it('takes instant EFT through Ozow with a hash check, a confirmation lookup, and no test notices in live mode', function () {
    app(IntegrationManager::class)->save('ozow', ['site_code' => 'TSTSTE0001', 'private_key' => 'privkey', 'api_key' => 'apikey'], true);
    $res = $this->actingAs($this->parent)->postJson("{$this->billing}/checkout", ['plan' => 'premium', 'gateway' => 'ozow', 'months' => 12], $this->web)->assertOk();
    $fields = $res->json('data.fields');
    $s = Subscription::latest('id')->first();
    expect($res->json('data.url'))->toBe('https://pay.ozow.com')->and($res->json('data.method'))->toBe('POST')->and($fields['Amount'])->toBe(number_format(4799 * 12 / 100, 2, '.', ''))->and($fields['IsTest'])->toBe('true');
    $unsigned = $fields;
    unset($unsigned['HashCheck']);
    expect($fields['HashCheck'])->toBe(hash('sha512', strtolower(implode('', $unsigned).'privkey')));

    $notice = ['SiteCode' => 'TSTSTE0001', 'TransactionId' => 'oz-1', 'TransactionReference' => $fields['TransactionReference'], 'Amount' => $fields['Amount'], 'Status' => 'Complete',
        'Optional1' => (string) $s->id, 'Optional2' => '12', 'Optional3' => '', 'Optional4' => '', 'Optional5' => '', 'CurrencyCode' => 'ZAR', 'IsTest' => 'true', 'StatusMessage' => ''];
    $notice['Hash'] = OzowGateway::hash(array_values($notice), 'privkey');
    Http::fake(['stagingapi.ozow.com/GetTransactionByReference*' => Http::response([['transactionId' => 'oz-1', 'status' => 'Complete', 'amount' => 4799 * 12 / 100]])]);

    $this->post('/api/v1/webhooks/ozow', ['Hash' => 'bad'] + $notice)->assertStatus(400);
    $this->post('/api/v1/webhooks/ozow', $notice)->assertOk();
    expect($s->refresh()->status)->toBe(SubscriptionStatus::Active)->and((int) round($s->current_period_start->diffInMonths($s->current_period_end)))->toBe(12);
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'GetTransactionByReference') && $r->header('ApiKey') === ['apikey']);

    // Live mode ignores test notices; refunds go through the Ozow portal.
    IntegrationSetting::where('provider', 'ozow')->update(['mode' => 'live']);
    $this->post('/api/v1/webhooks/ozow', ['TransactionId' => 'oz-2', 'Hash' => OzowGateway::hash(array_values(['TransactionId' => 'oz-2'] + $notice), 'privkey')] + $notice)->assertStatus(400);
    expect(fn () => app(Gateways::class)->get('ozow')->refund(Payment::sole(), 100, 'test'))->toThrow(BillingException::class);
});

it('takes PayU payments only after confirming them with getTransaction', function () {
    app(IntegrationManager::class)->save('payu', ['safekey' => '{SAFE-KEY}', 'username' => 'Staging Integration Store 1', 'password' => 'secret'], true);
    Http::fake(['staging.payu.co.za/service/PayUAPI' => Http::sequence()
        ->push('<soap:Envelope><soap:Body><ns2:setTransactionResponse><return><successful>true</successful><payUReference>1234567890</payUReference></return></ns2:setTransactionResponse></soap:Body></soap:Envelope>')
        ->push('<soap:Envelope><soap:Body><ns2:getTransactionResponse><return><successful>true</successful><transactionState>SUCCESSFUL</transactionState><merchantReference>__REF__</merchantReference><basket><amountInCents>4799</amountInCents></basket></return></ns2:getTransactionResponse></soap:Body></soap:Envelope>')]);
    $res = $this->actingAs($this->parent)->postJson("{$this->billing}/checkout", ['plan' => 'premium', 'gateway' => 'payu', 'months' => 1], $this->web)->assertOk();
    expect($res->json('data.url'))->toBe('https://staging.payu.co.za/rpp.do?PayUReference=1234567890');
    $s = Subscription::latest('id')->first();
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->body(), '<ns1:setTransaction>') && str_contains($r->body(), '<amountInCents>4799</amountInCents>') && str_contains($r->body(), '<wsse:Username>Staging Integration Store 1</wsse:Username>'));

    // The IPN only names the reference; the merchant reference and amount come from PayU.
    Http::swap(new HttpFactory);
    Http::fake(['staging.payu.co.za/service/PayUAPI' => Http::response('<return><successful>true</successful><transactionState>SUCCESSFUL</transactionState><merchantReference>lum-sub-'.$s->id.'-20261220101500</merchantReference><amountInCents>4799</amountInCents></return>')]);
    $this->call('POST', '/api/v1/webhooks/payu', [], [], [], ['CONTENT_TYPE' => 'application/xml'], '<PaymentNotification><PayUReference>1234567890</PayUReference><TransactionState>SUCCESSFUL</TransactionState></PaymentNotification>')->assertOk();
    expect($s->refresh()->status)->toBe(SubscriptionStatus::Active)->and(Payment::sole()->gateway_payment_id)->toBe('1234567890');
    $this->call('POST', '/api/v1/webhooks/payu', [], [], [], ['CONTENT_TYPE' => 'application/xml'], '<x>no ref</x>')->assertStatus(400);
});

it('runs Peach monthly billing: card page, server-side result, Lumora-charged renewals and retries', function () {
    app(IntegrationManager::class)->save('peach', ['entity_id' => '8ac7a4c', 'access_token' => 'tok'], true);
    Http::fake([
        'sandbox-card.peachpayments.com/v1/checkouts' => Http::response(['id' => 'CHK1234567890.uat01', 'result' => ['code' => '000.200.100']]),
        'sandbox-card.peachpayments.com/v1/checkouts/*/payment*' => Http::response(['id' => 'pay-1', 'registrationId' => 'reg-1', 'amount' => '47.99', 'result' => ['code' => '000.100.110'], 'card' => ['last4Digits' => '1111']]),
        'sandbox-card.peachpayments.com/v1/registrations/*' => Http::sequence()->push(['id' => 'pay-2', 'amount' => '47.99', 'result' => ['code' => '000.100.110']])->push(['id' => 'x', 'result' => ['code' => '800.100.151']]),
    ]);
    $this->actingAs($this->parent)->getJson($this->billing, $this->web)->assertJsonPath('data.gateway_modes.peach', 'merchant');
    $res = $this->actingAs($this->parent)->postJson("{$this->billing}/checkout", ['plan' => 'premium', 'gateway' => 'peach'], $this->web)->assertOk();
    expect($res->json('data.url'))->toEndWith('/pay/peach/CHK1234567890.uat01');
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1/checkouts') && $r['createRegistration'] === 'true' && $r['standingInstruction.mode'] === 'INITIAL' && $r['amount'] === '47.99');

    $this->actingAs($this->parent)->get('/pay/peach/CHK1234567890.uat01')->assertOk()->assertSee('paymentWidgets.js?checkoutId=CHK1234567890.uat01', false);
    $stranger = parentUser(['email' => 'x@example.co.za', 'phone' => '+27829990000']);
    app('auth')->forgetGuards();
    $this->actingAs($stranger, 'web')->get('/pay/peach/CHK1234567890.uat01')->assertNotFound();
    app('auth')->forgetGuards();
    $this->actingAs($this->parent, 'web')->get('/pay/peach/CHK1234567890.uat01/done')->assertRedirect();
    $s = Subscription::latest('id')->first();
    expect($s->status)->toBe(SubscriptionStatus::Active)->and($s->cancel_at_period_end)->toBeFalse()->and($s->gateway_meta['registration_id'])->toBe('reg-1');

    // Renewal day: Lumora charges the stored card once (merchant-initiated).
    Date::setTestNow($s->current_period_end->copy()->addHour());
    expect(app(BillingService::class)->chargeRenewals())->toBe(1)->and(app(BillingService::class)->chargeRenewals())->toBe(0);
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/v1/registrations/reg-1/payments') && $r['standingInstruction.mode'] === 'REPEATED' && $r['standingInstruction.source'] === 'MIT');
    expect($s->refresh()->status)->toBe(SubscriptionStatus::Active)->and(Payment::count())->toBe(2);

    // Next month the card is declined: grace starts, and a retry waits for the next day.
    Date::setTestNow($s->current_period_end->copy()->addHour());
    app(BillingService::class)->chargeRenewals();
    expect($s->refresh()->status)->toBe(SubscriptionStatus::PastDue)->and(app(BillingService::class)->chargeRenewals())->toBe(0);
});
