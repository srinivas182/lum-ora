<?php

use App\Domain\Access\Role;
use App\Domain\Identity\TwoFactor;
use App\Domain\Integrations\IntegrationManager;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');
pest()->extend(TestCase::class)->in('Unit');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/** Seed roles (Spatie) for tests that create accounts. */
function seedRoles(): void
{
    test()->seed(RolesSeeder::class);
}

/**
 * Enable WhatsApp, an SMS provider and an email provider, and fake their
 * HTTP APIs as accepting every message. Pass overrides to change responses.
 *
 * @param  array<string, mixed>  $responses
 */
function enableMessaging(array $responses = [], bool $whatsapp = true, bool $sms = true, bool $email = true): void
{
    $manager = app(IntegrationManager::class);
    if ($whatsapp) {
        $manager->save('whatsapp_cloud', ['phone_number_id' => '1001', 'business_account_id' => '2002', 'access_token' => 'wa-token', 'app_secret' => 'wa-secret', 'verify_token' => 'wa-verify'], true);
        $manager->makePrimary('whatsapp_cloud');
    }
    if ($sms) {
        $manager->save('bulksms', ['token_id' => 'tid', 'token_secret' => 'tsecret'], true);
        $manager->makePrimary('bulksms');
    }
    if ($email) {
        $manager->save('brevo', ['api_key' => 'brevo-key', 'from_address' => 'hello@lumora.co.za', 'from_name' => 'Lumora'], true);
        $manager->makePrimary('brevo');
    }

    Http::fake($responses + [
        'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.'.uniqid()]]]),
        'api.bulksms.com/*' => Http::response([['id' => 'bulk-'.uniqid()]], 201),
        'api.brevo.com/*' => Http::response(['messageId' => '<brevo-'.uniqid().'>'], 201),
    ]);
}

/** The last six-digit code sent through any faked provider. */
function lastSentCode(): ?string
{
    $code = null;
    foreach (Http::recorded() as [$request]) {
        /** @var HttpRequest $request */
        if (preg_match('/\b(\d{6})\b/', $request->body(), $m) === 1) {
            $code = $m[1];
        }
    }

    return $code;
}

/** Number of messages sent to a host (e.g. "graph.facebook.com"). */
function sentTo(string $host): int
{
    return Http::recorded(fn (HttpRequest $request) => str_contains($request->url(), $host) && $request->method() === 'POST')->count();
}

/** A parent account with a phone number. */
function parentUser(array $attributes = []): User
{
    seedRoles();
    $user = User::factory()->create($attributes + ['phone' => '+27821234567']);
    $user->assignRole(Role::Parent->value);

    return $user;
}

/** Request a code, read it from the faked provider and exchange it for a verification token. */
function verifiedToken(string $destination, string $purpose): string
{
    $challenge = test()->postJson('/api/v1/auth/otp/request', ['destination' => $destination, 'purpose' => $purpose])->assertCreated()->json('challenge_id');

    return test()->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $challenge, 'code' => lastSentCode()])->assertOk()->json('verification_token');
}

/** An HQ user with two-factor sign-in already set up. Returns [user, secret]. */
function staffWith2fa(string $role = 'hq_admin', string $email = 'admin@lumora.co.za'): array
{
    $secret = app(TwoFactor::class)->newSecret();
    $user = User::factory()->create(['email' => $email, 'password' => 'staff-passphrase-1']);
    $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => [TwoFactor::hashRecoveryCode('AAAA-BBBB')]])->save();
    $user->assignRole($role);

    return [$user, $secret];
}

function signInHq(User $user, string $secret): void
{
    test()->post('/hq/sign-in', ['email' => $user->email, 'password' => 'staff-passphrase-1'])->assertRedirect('/hq/two-factor');
    test()->post('/hq/two-factor', ['code' => app(TwoFactor::class)->codeAt($secret, time())])->assertRedirect('/hq');
}

/** A Yoco Checkout webhook signed with Standard Webhooks. */
function yocoHook(string $secret, array $body, ?int $time = null): array
{
    $json = json_encode($body);
    $id = 'msg_'.bin2hex(random_bytes(4));
    $ts = (string) ($time ?? time());
    $sig = base64_encode(hash_hmac('sha256', "{$id}.{$ts}.{$json}", base64_decode(substr($secret, 6)), true));

    return [$json, ['CONTENT_TYPE' => 'application/json', 'HTTP_WEBHOOK_ID' => $id, 'HTTP_WEBHOOK_TIMESTAMP' => $ts, 'HTTP_WEBHOOK_SIGNATURE' => "v1,{$sig}"]];
}
