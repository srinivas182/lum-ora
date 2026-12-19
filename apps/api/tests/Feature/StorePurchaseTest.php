<?php

use App\Domain\Billing\EntitlementService;
use App\Domain\Billing\Stores\Jwt;
use App\Domain\Integrations\IntegrationManager;
use App\Models\LearnerProfile;
use App\Models\Plan;
use App\Models\Subscription;
use Database\Seeders\PlanSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;

/** An EC key and a self-signed certificate, standing in for Apple's signing chain. */
function appleSigner(): array
{
    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    openssl_pkey_export($key, $pem);
    $cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'Test Apple'], $key, ['digest_alg' => 'sha256']), null, $key, 1, ['digest_alg' => 'sha256']);
    openssl_x509_export($cert, $certPem);
    $der = preg_replace('/-----[^-]+-----|\s/', '', $certPem);

    return ['pem' => $pem, 'x5c' => $der];
}

function appleJws(array $signer, array $claims): string
{
    return Jwt::sign(['x5c' => [$signer['x5c']]], $claims, $signer['pem'], 'ES256');
}

beforeEach(function () {
    seedRoles();
    enableMessaging();
    $this->seed(PlanSeeder::class);
    Plan::where('key', 'premium')->update(['apple_product_id' => 'za.lumora.premium.monthly', 'google_product_id' => 'premium_monthly']);
    Plan::where('key', 'platinum')->update(['apple_product_id' => 'za.lumora.platinum.monthly', 'google_product_id' => 'platinum_monthly']);

    $this->signer = appleSigner();
    $rsa = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
    openssl_pkey_export($rsa, $rsaPem);
    $m = app(IntegrationManager::class);
    $m->save('app_store', ['issuer_id' => 'issuer', 'key_id' => 'KEY123', 'private_key' => $this->signer['pem'], 'bundle_id' => 'za.co.lumora.app', 'environment' => 'sandbox'], true);
    $m->save('google_play', ['package_name' => 'za.co.lumora.app', 'service_account_json' => json_encode(['client_email' => 'svc@lumora.iam.gserviceaccount.com', 'private_key' => $rsaPem, 'token_uri' => 'https://oauth2.googleapis.com/token']), 'rtdn_token' => 'push-secret'], true);

    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->create(['guardian_user_id' => $this->parent->id]);
    $this->h = ['Authorization' => 'Bearer '.$this->parent->createToken('phone', ['guardian'])->plainTextToken];
});

it('shows store products in the app and never to a child session', function () {
    $data = $this->getJson("/api/v1/learners/{$this->kid->uuid}/billing", $this->h)->assertOk()->json('data');
    expect($data['store']['products'])->toHaveCount(2)->and($data['store']['products'][0])->toMatchArray(['plan' => 'premium', 'apple_product_id' => 'za.lumora.premium.monthly'])
        ->and($data['manage_on_web'])->toBeFalse()->and($data)->not->toHaveKey('gateways');

    $child = ['Authorization' => 'Bearer '.$this->parent->createToken('device', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->postJson("/api/v1/learners/{$this->kid->uuid}/store/intent", ['plan' => 'premium', 'store' => 'apple'], $child)->assertForbidden();
});

it('verifies an App Store purchase against Apple and grants Premium', function () {
    $intent = $this->postJson("/api/v1/learners/{$this->kid->uuid}/store/intent", ['plan' => 'premium', 'store' => 'apple'], $this->h)->assertCreated()->json('data');
    expect($intent['product_id'])->toBe('za.lumora.premium.monthly');
    $tx = ['transactionId' => '2000000111', 'originalTransactionId' => '2000000100', 'bundleId' => 'za.co.lumora.app', 'productId' => 'za.lumora.premium.monthly',
        'appAccountToken' => $intent['token'], 'purchaseDate' => now()->getTimestampMs(), 'expiresDate' => now()->addMonth()->getTimestampMs(), 'price' => 79990, 'currency' => 'ZAR'];
    Http::fake([
        'api.storekit-sandbox.itunes.apple.com/inApps/v1/transactions/*' => Http::response(['signedTransactionInfo' => appleJws($this->signer, $tx)]),
        'api.storekit-sandbox.itunes.apple.com/inApps/v1/subscriptions/*' => Http::response(['data' => [['lastTransactions' => [['originalTransactionId' => '2000000100', 'status' => 1, 'signedTransactionInfo' => appleJws($this->signer, $tx), 'signedRenewalInfo' => appleJws($this->signer, ['autoRenewStatus' => 1])]]]]]),
        '*' => Http::response([], 200),
    ]);

    $this->postJson('/api/v1/store/apple/verify', ['signed_transaction' => appleJws($this->signer, $tx)], $this->h)->assertOk()->assertJsonPath('data.plan', 'premium')->assertJsonPath('data.status', 'active');
    expect(app(EntitlementService::class)->for($this->kid)['plan'])->toBe('premium');
    $sub = Subscription::where('gateway', 'apple')->first();
    expect($sub->gateway_reference)->toBe('2000000100')->and($sub->price_cents)->toBe(7999);

    // The API token is a signed ES256 JWT for this app.
    Http::assertSent(function (HttpRequest $r) {
        if (! str_contains($r->url(), 'storekit-sandbox')) {
            return false;
        }
        [$h, $c] = array_map(fn ($p) => json_decode(Jwt::unb64($p), true), array_slice(explode('.', substr($r->header('Authorization')[0], 7)), 0, 2));

        return $h['alg'] === 'ES256' && $h['kid'] === 'KEY123' && $c['aud'] === 'appstoreconnect-v1' && $c['bid'] === 'za.co.lumora.app';
    });

    // A web plan cannot be bought over: the store says it is managed on the website.
    Subscription::query()->delete();
    Subscription::create(['learner_profile_id' => $this->kid->id, 'plan_id' => Plan::where('key', 'premium')->value('id'), 'source' => 'web', 'gateway' => 'payfast', 'status' => 'active', 'current_period_end' => now()->addMonth()]);
    $this->postJson("/api/v1/learners/{$this->kid->uuid}/store/intent", ['plan' => 'platinum', 'store' => 'apple'], $this->h)->assertUnprocessable()->assertJsonValidationErrors(['plan' => 'managed on the website']);
});

it('refuses a purchase for another app, another family or another plan', function () {
    $intent = $this->postJson("/api/v1/learners/{$this->kid->uuid}/store/intent", ['plan' => 'premium', 'store' => 'apple'], $this->h)->json('data');
    $tx = fn (array $o) => appleJws($this->signer, $o + ['transactionId' => '1', 'originalTransactionId' => '1', 'bundleId' => 'za.co.lumora.app', 'productId' => 'za.lumora.premium.monthly', 'appAccountToken' => $intent['token'], 'expiresDate' => now()->addMonth()->getTimestampMs()]);

    Http::fake([
        '*/transactions/1' => Http::response(['signedTransactionInfo' => $tx(['bundleId' => 'com.other.app'])]),
        '*/transactions/2' => Http::response(['signedTransactionInfo' => $tx(['productId' => 'za.lumora.platinum.monthly'])]),
        '*/transactions/3' => Http::response(['signedTransactionInfo' => $tx([])]),
    ]);
    $this->postJson('/api/v1/store/apple/verify', ['transaction_id' => '1'], $this->h)->assertJsonValidationErrors(['transaction' => 'not for Lumora']);
    $this->postJson('/api/v1/store/apple/verify', ['transaction_id' => '2'], $this->h)->assertJsonValidationErrors(['transaction' => 'does not match']);

    $other = parentUser(['phone' => '+27829998888', 'email' => 'other@example.com']);
    $this->postJson('/api/v1/store/apple/verify', ['transaction_id' => '3'], ['Authorization' => 'Bearer '.$other->createToken('phone', ['guardian'])->plainTextToken])
        ->assertJsonValidationErrors(['purchase' => 'couldn’t match']);
    expect(Subscription::count())->toBe(0);
});

it('verifies and acknowledges a Google Play purchase, and follows real-time notifications', function () {
    $intent = $this->postJson("/api/v1/learners/{$this->kid->uuid}/store/intent", ['plan' => 'premium', 'store' => 'google'], $this->h)->json('data');
    $reads = 0;
    $state = fn (string $s, bool $renew = true) => ['subscriptionState' => $s, 'acknowledgementState' => 'ACKNOWLEDGEMENT_STATE_PENDING', 'startTime' => now()->toIso8601String(),
        'externalAccountIdentifiers' => ['obfuscatedExternalAccountId' => $intent['token']],
        'lineItems' => [['productId' => 'premium_monthly', 'expiryTime' => now()->addMonth()->toIso8601String(), 'autoRenewingPlan' => ['autoRenewEnabled' => $renew]]]];
    Http::fake([
        'oauth2.googleapis.com/token' => Http::response(['access_token' => 'goog-token', 'expires_in' => 3600]),
        'androidpublisher.googleapis.com/*:acknowledge' => Http::response([], 200),
        'androidpublisher.googleapis.com/*' => function () use (&$reads, $state) {
            $reads++;

            return Http::response($reads === 1 ? $state('SUBSCRIPTION_STATE_ACTIVE') : $state('SUBSCRIPTION_STATE_CANCELED', false));
        },
    ]);

    $this->postJson('/api/v1/store/google/verify', ['purchase_token' => 'tok-abc'], $this->h)->assertOk()->assertJsonPath('data.status', 'active');
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), 'premium_monthly/tokens/tok-abc:acknowledge') && $r->hasHeader('Authorization', 'Bearer goog-token'));
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'oauth2.googleapis.com') && $r['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer');

    $push = fn (string $id) => ['message' => ['messageId' => $id, 'data' => base64_encode(json_encode(['packageName' => 'za.co.lumora.app', 'subscriptionNotification' => ['notificationType' => 3, 'purchaseToken' => 'tok-abc', 'subscriptionId' => 'premium_monthly']]))]];
    $this->postJson('/api/v1/webhooks/google?token=wrong', $push('m1'))->assertForbidden();
    $this->postJson('/api/v1/webhooks/google?token=push-secret', $push('m1'))->assertNoContent();
    $this->postJson('/api/v1/webhooks/google?token=push-secret', $push('m1'))->assertNoContent(); // replay ignored

    $sub = Subscription::where('gateway', 'google')->first();
    expect($sub->status->value)->toBe('cancelled')->and($sub->givesAccess())->toBeTrue()->and($sub->cancel_at_period_end)->toBeTrue();
});

it('accepts only correctly signed Apple notifications and re-reads Apple each time', function () {
    $intent = $this->postJson("/api/v1/learners/{$this->kid->uuid}/store/intent", ['plan' => 'premium', 'store' => 'apple'], $this->h)->json('data');
    $tx = ['transactionId' => '5', 'originalTransactionId' => '5', 'bundleId' => 'za.co.lumora.app', 'productId' => 'za.lumora.premium.monthly', 'appAccountToken' => $intent['token'], 'expiresDate' => now()->addMonth()->getTimestampMs()];
    Http::fake([
        '*/transactions/*' => Http::response(['signedTransactionInfo' => appleJws($this->signer, $tx)]),
        '*/subscriptions/*' => Http::sequence()
            ->push(['data' => [['lastTransactions' => [['originalTransactionId' => '5', 'status' => 1, 'signedTransactionInfo' => appleJws($this->signer, $tx)]]]]])
            ->push(['data' => [['lastTransactions' => [['originalTransactionId' => '5', 'status' => 5, 'signedTransactionInfo' => appleJws($this->signer, $tx + ['revocationDate' => now()->getTimestampMs()])]]]]]),
    ]);
    $this->postJson('/api/v1/store/apple/verify', ['transaction_id' => '5'], $this->h)->assertOk();

    $notification = ['notificationType' => 'REFUND', 'notificationUUID' => 'n-1', 'data' => ['signedTransactionInfo' => appleJws($this->signer, $tx)]];
    // Tampered payload: signature no longer matches.
    $parts = explode('.', appleJws($this->signer, $notification));
    $parts[1] = Jwt::b64(json_encode($notification + ['x' => 1]));
    $this->postJson('/api/v1/webhooks/apple', ['signedPayload' => implode('.', $parts)])->assertStatus(400);

    $this->postJson('/api/v1/webhooks/apple', ['signedPayload' => appleJws($this->signer, $notification)])->assertOk();
    expect(Subscription::where('gateway', 'apple')->first()->status->value)->toBe('expired')
        ->and(app(EntitlementService::class)->for($this->kid)['plan'])->toBe('standard');
});
