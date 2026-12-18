<?php

use App\Domain\Identity\OtpService;
use App\Jobs\OtpSmsFallback;
use App\Models\IntegrationSetting;
use App\Models\MessageLog;
use App\Models\OtpChallenge;
use App\Models\User;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    seedRoles();
    enableMessaging();
});

it('sends a sign-up code by WhatsApp first, using the authentication template', function () {
    $this->freezeSecond();
    $response = $this->postJson('/api/v1/auth/otp/request', ['destination' => '082 123 4567', 'purpose' => 'sign_up'])
        ->assertCreated()
        ->assertJson(['channel' => 'whatsapp', 'destination_masked' => '+27 82 ••• 4567', 'resend_after' => 30, 'sms_fallback_after' => 30, 'code_length' => 6]);

    expect(sentTo('graph.facebook.com'))->toBe(1)->and(sentTo('bulksms'))->toBe(0);
    Http::assertSent(fn ($r) => str_contains($r->url(), '/1001/messages') && $r['template']['name'] === 'lumora_otp' && $r['to'] === '27821234567');

    $challenge = OtpChallenge::find($response->json('challenge_id'));
    expect($challenge->code_hash)->not->toBeNull()->not->toContain(lastSentCode());
});

it('verifies the code and registers a parent who can then call /me', function () {
    $token = verifiedToken('0821234567', 'sign_up');

    $register = $this->postJson('/api/v1/auth/register', [
        'verification_token' => $token, 'name' => 'Nomsa Dlamini', 'accept_terms' => true, 'device_name' => 'Pixel 7',
    ])->assertCreated()->assertJsonPath('account.roles', ['parent'])->assertJsonPath('account.phone_masked', '+27 82 ••• 4567');

    $user = User::where('phone', '+27821234567')->first();
    expect($user->phone_verified_at)->not->toBeNull()->and($user->terms_version)->toBe('2026-12');

    $this->withToken($register->json('token'))->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.name', 'Nomsa Dlamini');
});

it('uses a verification token only once', function () {
    $token = verifiedToken('+27821234567', 'sign_up');
    $payload = ['verification_token' => $token, 'name' => 'A', 'accept_terms' => true];

    $this->postJson('/api/v1/auth/register', $payload)->assertCreated();
    $this->postJson('/api/v1/auth/register', $payload)->assertStatus(422)->assertJson(['reason' => 'invalid_verification']);
});

it('tells sign-up an account exists, but never reveals accounts on sign-in', function () {
    parentUser(['phone' => '+27821234567']);

    $this->postJson('/api/v1/auth/otp/request', ['destination' => '0821234567', 'purpose' => 'sign_up'])
        ->assertStatus(409)->assertJson(['reason' => 'account_exists']);

    Http::swap(new HttpFactory); // start counting from zero
    enableMessaging();
    $unknown = $this->postJson('/api/v1/auth/otp/request', ['destination' => '0839999999', 'purpose' => 'sign_in'])->assertCreated()->json();
    expect(sentTo('graph.facebook.com'))->toBe(0) // nothing is sent...
        ->and(array_keys($unknown))->toBe(['challenge_id', 'channel', 'destination_masked', 'resend_after', 'sms_fallback_after', 'expires_at', 'code_length']); // ...but the reply looks the same

    $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $unknown['challenge_id'], 'code' => '123456'])
        ->assertStatus(422)->assertJson(['reason' => 'invalid_code']);
});

it('signs a parent in with a code and with a password', function () {
    parentUser(['phone' => '+27821234567', 'email' => 'nomsa@example.co.za', 'password' => 'a-strong-passphrase']);

    $token = verifiedToken('0821234567', 'sign_in');
    $this->postJson('/api/v1/auth/login', ['verification_token' => $token])->assertOk()->assertJsonStructure(['token', 'account']);

    $this->postJson('/api/v1/auth/login', ['identifier' => 'NOMSA@example.co.za', 'password' => 'a-strong-passphrase'])->assertOk();
    $this->postJson('/api/v1/auth/login', ['identifier' => '082 123 4567', 'password' => 'a-strong-passphrase'])->assertOk();
});

it('locks a code after five wrong attempts', function () {
    $id = $this->postJson('/api/v1/auth/otp/request', ['destination' => '0821234567', 'purpose' => 'sign_up'])->json('challenge_id');
    $right = lastSentCode();
    $wrong = $right === '000000' ? '111111' : '000000';

    foreach ([4, 3, 2, 1] as $left) {
        $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $id, 'code' => $wrong])->assertStatus(422)->assertJson(['attempts_left' => $left]);
    }
    $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $id, 'code' => $wrong])->assertStatus(423)->assertJson(['reason' => 'locked']);
    $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $id, 'code' => $right])->assertStatus(423);
});

it('rejects expired codes', function () {
    $id = $this->postJson('/api/v1/auth/otp/request', ['destination' => '0821234567', 'purpose' => 'sign_up'])->json('challenge_id');
    $this->travel(11)->minutes();

    $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $id, 'code' => lastSentCode()])->assertStatus(410)->assertJson(['reason' => 'expired']);
});

it('enforces the resend cooldown of 30, 60 then 120 seconds', function () {
    $id = $this->postJson('/api/v1/auth/otp/request', ['destination' => '0821234567', 'purpose' => 'sign_up'])->json('challenge_id');

    $this->postJson('/api/v1/auth/otp/resend', ['challenge_id' => $id])->assertStatus(429)->assertJson(['reason' => 'cooldown']);
    $this->travel(31)->seconds();
    $this->postJson('/api/v1/auth/otp/resend', ['challenge_id' => $id])->assertOk()->assertJson(['resend_after' => 60]);
    $this->travel(61)->seconds();
    $this->postJson('/api/v1/auth/otp/resend', ['challenge_id' => $id])->assertOk()->assertJson(['resend_after' => 120]);
});

it('limits codes to five per number per hour', function () {
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/auth/otp/request', ['destination' => '0821234567', 'purpose' => 'sign_up'])->assertCreated();
    }
    $this->postJson('/api/v1/auth/otp/request', ['destination' => '0821234567', 'purpose' => 'sign_up'])
        ->assertStatus(429)->assertJson(['reason' => 'too_many_requests']);
});

it('lets the person choose SMS instead of WhatsApp', function () {
    $id = $this->postJson('/api/v1/auth/otp/request', ['destination' => '0821234567', 'purpose' => 'sign_up'])->json('challenge_id');
    $this->travel(31)->seconds();

    $this->postJson('/api/v1/auth/otp/resend', ['challenge_id' => $id, 'channel' => 'sms'])->assertOk()->assertJson(['channel' => 'sms']);
    expect(sentTo('bulksms'))->toBe(1);
});

it('falls back to SMS when WhatsApp is not delivered within 30 seconds', function () {
    $id = $this->postJson('/api/v1/auth/otp/request', ['destination' => '0821234567', 'purpose' => 'sign_up'])->json('challenge_id');
    $whatsappCode = lastSentCode();

    $this->travel(31)->seconds();
    (new OtpSmsFallback($id))->handle(app(OtpService::class));

    expect(sentTo('bulksms'))->toBe(1);
    $challenge = OtpChallenge::find($id);
    expect($challenge->channel->value)->toBe('sms')
        ->and(MessageLog::where('provider_key', 'bulksms')->first()->fallback_of_id)->not->toBeNull();

    $smsCode = lastSentCode();
    if ($smsCode !== $whatsappCode) {
        $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $id, 'code' => $whatsappCode])->assertStatus(422);
    }
    $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $id, 'code' => $smsCode])->assertOk();
});

it('does not fall back when WhatsApp reports delivery', function () {
    $id = $this->postJson('/api/v1/auth/otp/request', ['destination' => '0821234567', 'purpose' => 'sign_up'])->json('challenge_id');
    MessageLog::query()->update(['status' => 'delivered']);

    $this->travel(31)->seconds();
    (new OtpSmsFallback($id))->handle(app(OtpService::class));

    expect(sentTo('bulksms'))->toBe(0);
});

it('goes straight to SMS when WhatsApp refuses the message', function () {
    Http::swap(new HttpFactory);
    enableMessaging(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Template not approved']], 400)]);

    $this->postJson('/api/v1/auth/otp/request', ['destination' => '0821234567', 'purpose' => 'sign_up'])->assertCreated();

    expect(sentTo('bulksms'))->toBe(1)
        ->and(MessageLog::where('provider_key', 'whatsapp_cloud')->first()->status->value)->toBe('failed');
});

it('sends codes to numbers outside South Africa by WhatsApp only', function () {
    $this->postJson('/api/v1/auth/otp/request', ['destination' => '+447700900123', 'purpose' => 'sign_up'])
        ->assertCreated()->assertJson(['channel' => 'whatsapp', 'sms_fallback_after' => null]);

    $this->postJson('/api/v1/auth/otp/request', ['destination' => '+447700900124', 'purpose' => 'sign_up', 'channel' => 'sms'])
        ->assertCreated()->assertJson(['channel' => 'whatsapp']);
});

it('registers with email, which needs a password', function () {
    $token = verifiedToken('Thandi@Example.co.za', 'sign_up');
    expect(sentTo('api.brevo.com'))->toBe(1);

    $this->postJson('/api/v1/auth/register', ['verification_token' => $token, 'name' => 'Thandi', 'accept_terms' => true])
        ->assertStatus(422)->assertJsonValidationErrors('password');

    $token = verifiedToken('thandi@example.co.za', 'sign_up');
    $this->postJson('/api/v1/auth/register', ['verification_token' => $token, 'name' => 'Thandi', 'password' => 'short', 'accept_terms' => true])
        ->assertStatus(422)->assertJsonValidationErrors('password');

    $token = verifiedToken('thandi@example.co.za', 'sign_up');
    $this->postJson('/api/v1/auth/register', ['verification_token' => $token, 'name' => 'Thandi', 'password' => 'a long enough passphrase', 'accept_terms' => true])
        ->assertCreated();
    expect(User::where('email', 'thandi@example.co.za')->first()->email_verified_at)->not->toBeNull();
});

it('requires accepting the terms', function () {
    $token = verifiedToken('0821234567', 'sign_up');
    $this->postJson('/api/v1/auth/register', ['verification_token' => $token, 'name' => 'A'])->assertJsonValidationErrors('accept_terms');
});

it('locks password sign-in after five failures and never signs HQ staff in through the app', function () {
    parentUser(['email' => 'p@example.co.za', 'password' => 'right-passphrase']);
    foreach (range(1, 5) as $i) {
        $this->postJson('/api/v1/auth/login', ['identifier' => 'p@example.co.za', 'password' => 'wrong-passphrase'])->assertStatus(422);
    }
    $this->postJson('/api/v1/auth/login', ['identifier' => 'p@example.co.za', 'password' => 'right-passphrase'])->assertStatus(429);

    $staff = User::factory()->create(['email' => 'staff@lumora.co.za', 'password' => 'staff-passphrase']);
    $staff->assignRole('hq_admin');
    $this->postJson('/api/v1/auth/login', ['identifier' => 'staff@lumora.co.za', 'password' => 'staff-passphrase'])->assertStatus(422);

    $this->postJson('/api/v1/auth/otp/request', ['destination' => 'staff@lumora.co.za', 'purpose' => 'sign_in'])->assertCreated();
    expect(sentTo('api.brevo.com'))->toBe(0);
});

it('resets a password and signs out every device', function () {
    $user = parentUser(['email' => 'p@example.co.za', 'password' => 'old-passphrase-1']);
    $user->createToken('old phone', ['guardian']);

    $token = verifiedToken('p@example.co.za', 'reset_password');
    $this->postJson('/api/v1/auth/password/reset', ['verification_token' => $token, 'password' => 'new-passphrase-2', 'password_confirmation' => 'new-passphrase-2'])->assertOk();

    expect($user->tokens()->count())->toBe(0);
    $this->postJson('/api/v1/auth/login', ['identifier' => 'p@example.co.za', 'password' => 'new-passphrase-2'])->assertOk();
});

it('signs out the current device', function () {
    $user = parentUser();
    $token = $user->createToken('phone', ['guardian'])->plainTextToken;

    $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
    expect($user->tokens()->count())->toBe(0);
});

it('never writes codes or destinations to logs, message logs or the challenge table', function () {
    Log::spy();
    $this->postJson('/api/v1/auth/otp/request', ['destination' => '0821234567', 'purpose' => 'sign_up']);
    $code = lastSentCode();

    $dump = json_encode([DB::table('message_logs')->get(), DB::table('otp_challenges')->get(), DB::table('activity_log')->get()]);
    expect($dump)->not->toContain($code)->not->toContain('821234567');
    Log::shouldNotHaveReceived('info');
});

it('updates delivery status from signed WhatsApp webhooks and rejects unsigned ones', function () {
    $this->postJson('/api/v1/auth/otp/request', ['destination' => '0821234567', 'purpose' => 'sign_up']);
    $log = MessageLog::first();

    $body = json_encode(['entry' => [['changes' => [['value' => ['statuses' => [['id' => $log->provider_message_id, 'status' => 'delivered']]]]]]]]);

    $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=bad'], $body)->assertForbidden();
    expect($log->refresh()->status->value)->toBe('sent');

    $signature = 'sha256='.hash_hmac('sha256', $body, 'wa-secret');
    $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => $signature], $body)->assertOk();
    expect($log->refresh()->status->value)->toBe('delivered')->and($log->delivered_at)->not->toBeNull();

    $this->get('/api/v1/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=wa-verify&hub.challenge=42')->assertOk()->assertSee('42');
    $this->get('/api/v1/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=nope&hub.challenge=42')->assertForbidden();
});

it('explains when no provider can send codes yet', function () {
    IntegrationSetting::query()->delete();

    $this->postJson('/api/v1/auth/otp/request', ['destination' => '0821234567', 'purpose' => 'sign_up'])
        ->assertStatus(503)->assertJson(['reason' => 'no_channel']);
});
