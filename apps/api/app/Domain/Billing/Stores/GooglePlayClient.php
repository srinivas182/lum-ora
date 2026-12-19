<?php

declare(strict_types=1);

namespace App\Domain\Billing\Stores;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Integrations\Contracts\ConnectionTester;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Integrations\ProviderDefinition;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/**
 * Google Play Developer API (subscriptions v2). Credentials from HQ →
 * Integrations → Google Play: package name, a service account with
 * "View financial data" and "Manage orders" in Play Console, and the
 * secret token used in the Pub/Sub push URL for real-time notifications.
 */
final class GooglePlayClient implements ConnectionTester
{
    private const API = 'https://androidpublisher.googleapis.com/androidpublisher/v3/applications/';

    public function __construct(private readonly HttpFactory $http, private readonly IntegrationManager $integrations) {}

    /** @return array<string, mixed> SubscriptionPurchaseV2 */
    public function subscription(string $purchaseToken): array
    {
        $c = $this->credentials();
        $response = $this->http->withToken($this->accessToken($c))->acceptJson()->timeout(20)
            ->get(self::API.rawurlencode((string) $c['package_name']).'/purchases/subscriptionsv2/tokens/'.rawurlencode($purchaseToken));
        if ($response->failed()) {
            throw new RuntimeException('Google Play error '.$response->status().': '.mb_substr((string) $response->json('error.message', $response->body()), 0, 160));
        }

        return (array) $response->json();
    }

    public function acknowledge(string $productId, string $purchaseToken): void
    {
        $c = $this->credentials();
        $this->http->withToken($this->accessToken($c))->acceptJson()->timeout(20)
            ->post(self::API.rawurlencode((string) $c['package_name']).'/purchases/subscriptions/'.rawurlencode($productId).'/tokens/'.rawurlencode($purchaseToken).':acknowledge', (object) []);
    }

    public function packageName(): string
    {
        return (string) ($this->credentials()['package_name'] ?? '');
    }

    public function pushToken(): string
    {
        return (string) ($this->credentials()['rtdn_token'] ?? '');
    }

    public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult
    {
        try {
            $this->accessToken($credentials, false);
        } catch (Throwable $e) {
            return ConnectionTestResult::fail(mb_substr($e->getMessage(), 0, 200));
        }

        return ConnectionTestResult::ok('The service account signed in to the Google Play Developer API.');
    }

    /** @param  array<string, mixed>  $c */
    private function accessToken(array $c, bool $cache = true): string
    {
        $account = json_decode((string) ($c['service_account_json'] ?? ''), true);
        if (! is_array($account) || empty($account['client_email']) || empty($account['private_key']) || empty($c['package_name'])) {
            throw new RuntimeException('Google Play is not set up in HQ → Integrations.');
        }
        $fetch = function () use ($account): string {
            $tokenUri = (string) ($account['token_uri'] ?? 'https://oauth2.googleapis.com/token');
            $assertion = Jwt::sign([], [
                'iss' => $account['client_email'], 'scope' => 'https://www.googleapis.com/auth/androidpublisher',
                'aud' => $tokenUri, 'iat' => time(), 'exp' => time() + 3600,
            ], (string) $account['private_key'], 'RS256');
            $response = $this->http->asForm()->timeout(20)->post($tokenUri, ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $assertion]);
            if ($response->failed() || ! is_string($response->json('access_token'))) {
                throw new RuntimeException('Google sign-in failed: '.mb_substr((string) $response->json('error_description', $response->body()), 0, 160));
            }

            return (string) $response->json('access_token');
        };

        return $cache ? Cache::remember('google_play_token:'.md5((string) $account['client_email']), 3000, $fetch) : $fetch();
    }

    /** @return array<string, mixed> */
    private function credentials(): array
    {
        return $this->integrations->credentials('google_play');
    }
}
