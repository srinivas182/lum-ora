<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Testers;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Integrations\Contracts\ConnectionTester;
use App\Domain\Integrations\ProviderDefinition;
use Illuminate\Http\Client\Factory as HttpFactory;
use Throwable;

/**
 * Signs a service-account JWT (RS256), exchanges it for an access token and
 * lists Text-to-Speech voices, checking for South African English.
 */
final class GoogleSpeechTester implements ConnectionTester
{
    public function __construct(private readonly HttpFactory $http) {}

    public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult
    {
        $account = json_decode((string) ($credentials['service_account_json'] ?? ''), true);
        if (! is_array($account) || ! isset($account['client_email'], $account['private_key'])) {
            return ConnectionTestResult::fail('Paste the whole service account JSON key file.');
        }

        try {
            $token = $this->accessToken($account);
            if ($token === null) {
                return ConnectionTestResult::fail('Google rejected the service account key.');
            }
            $response = $this->http->withToken($token)->timeout(15)->get('https://texttospeech.googleapis.com/v1/voices');
        } catch (Throwable) {
            return ConnectionTestResult::fail('Could not reach Google Cloud.');
        }
        if ($response->failed()) {
            return ConnectionTestResult::fail('Text-to-Speech is not enabled for this project (HTTP '.$response->status().').');
        }

        $voices = collect((array) $response->json('voices'));
        $za = $voices->filter(fn ($v): bool => in_array('en-ZA', (array) data_get($v, 'languageCodes'), true))->count();

        return ConnectionTestResult::ok("Connected. {$voices->count()} voices, {$za} for South African English.");
    }

    /** @param  array<string, mixed>  $account */
    private function accessToken(array $account): ?string
    {
        $b64 = fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $now = time();
        $header = $b64((string) json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $claims = $b64((string) json_encode([
            'iss' => $account['client_email'],
            'scope' => 'https://www.googleapis.com/auth/cloud-platform',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 600,
        ]));

        $key = openssl_pkey_get_private((string) $account['private_key']);
        if ($key === false || ! openssl_sign("{$header}.{$claims}", $signature, $key, OPENSSL_ALGO_SHA256)) {
            return null;
        }

        $response = $this->http->asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => "{$header}.{$claims}.".$b64($signature),
        ]);

        return $response->successful() ? (string) $response->json('access_token') : null;
    }
}
