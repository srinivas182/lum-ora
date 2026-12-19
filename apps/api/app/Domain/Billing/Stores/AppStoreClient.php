<?php

declare(strict_types=1);

namespace App\Domain\Billing\Stores;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Integrations\Contracts\ConnectionTester;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Integrations\ProviderDefinition;
use Illuminate\Http\Client\Factory as HttpFactory;
use RuntimeException;
use Throwable;

/**
 * App Store Server API (StoreKit 2). Credentials from HQ → Integrations →
 * App Store: issuer ID, key ID, the .p8 in-app purchase key, bundle ID and
 * environment (sandbox or production).
 */
final class AppStoreClient implements ConnectionTester
{
    public function __construct(private readonly HttpFactory $http, private readonly IntegrationManager $integrations) {}

    /** @return array<string, mixed> the decoded signed transaction */
    public function transaction(string $transactionId): array
    {
        $response = $this->get('/inApps/v1/transactions/'.rawurlencode($transactionId));

        return Jwt::payload((string) ($response['signedTransactionInfo'] ?? ''));
    }

    /**
     * The latest state of a subscription group for an original transaction.
     *
     * @return array{status: int, transaction: array<string, mixed>, renewal: array<string, mixed>}|null
     */
    public function subscription(string $originalTransactionId): ?array
    {
        $response = $this->get('/inApps/v1/subscriptions/'.rawurlencode($originalTransactionId));
        foreach ((array) ($response['data'] ?? []) as $group) {
            foreach ((array) ($group['lastTransactions'] ?? []) as $last) {
                if (($last['originalTransactionId'] ?? null) === $originalTransactionId) {
                    return [
                        'status' => (int) ($last['status'] ?? 0),
                        'transaction' => Jwt::payload((string) ($last['signedTransactionInfo'] ?? '')),
                        'renewal' => isset($last['signedRenewalInfo']) ? Jwt::payload((string) $last['signedRenewalInfo']) : [],
                    ];
                }
            }
        }

        return null;
    }

    public function bundleId(): string
    {
        return (string) ($this->credentials()['bundle_id'] ?? '');
    }

    public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult
    {
        try {
            // Asks Apple to send a test notification to our webhook.
            $this->request($credentials, 'POST', '/inApps/v1/notifications/test');
        } catch (Throwable $e) {
            return ConnectionTestResult::fail(mb_substr($e->getMessage(), 0, 200));
        }

        return ConnectionTestResult::ok('Connected to the App Store Server API. Apple is sending a test notification.');
    }

    /** @return array<string, mixed> */
    private function get(string $path): array
    {
        return $this->request($this->credentials(), 'GET', $path);
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @return array<string, mixed>
     */
    private function request(array $credentials, string $method, string $path): array
    {
        foreach (['issuer_id', 'key_id', 'private_key', 'bundle_id'] as $f) {
            if (empty($credentials[$f])) {
                throw new RuntimeException('The App Store is not set up in HQ → Integrations.');
            }
        }
        $host = ($credentials['environment'] ?? 'production') === 'sandbox' ? 'https://api.storekit-sandbox.itunes.apple.com' : 'https://api.storekit.itunes.apple.com';
        $token = Jwt::sign(['kid' => (string) $credentials['key_id']], [
            'iss' => (string) $credentials['issuer_id'], 'iat' => time(), 'exp' => time() + 600,
            'aud' => 'appstoreconnect-v1', 'bid' => (string) $credentials['bundle_id'],
        ], (string) $credentials['private_key'], 'ES256');

        $response = $this->http->withToken($token)->acceptJson()->timeout(20)->send($method, $host.$path);
        if ($response->failed()) {
            throw new RuntimeException('App Store error '.$response->status().': '.mb_substr((string) $response->json('errorMessage', $response->body()), 0, 160));
        }

        return (array) ($response->json() ?? []);
    }

    /** @return array<string, mixed> */
    private function credentials(): array
    {
        return $this->integrations->credentials('app_store');
    }
}
