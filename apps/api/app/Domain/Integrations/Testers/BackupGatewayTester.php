<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Testers;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Integrations\Contracts\ConnectionTester;
use App\Domain\Integrations\ProviderDefinition;
use App\Models\IntegrationSetting;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use Throwable;

/**
 * Live, read-only checks for the backup gateways (Yoco, Ozow, Peach). They take
 * once-off payments later; for now HQ can prove the keys work.
 *
 * - Yoco: list registered webhooks (secret key).
 * - Ozow: look up a transaction reference that does not exist (API key).
 * - Peach: query a merchant transaction ID that does not exist (entity ID + token).
 * A rejected key answers 401/403; anything else means the keys were accepted.
 */
final class BackupGatewayTester implements ConnectionTester
{
    private const PROBE = 'lumora-connection-test';

    public function __construct(private readonly HttpFactory $http) {}

    public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult
    {
        $missing = array_values(array_filter($provider->requiredKeys(), fn (string $k): bool => trim((string) ($credentials[$k] ?? '')) === ''));
        if ($missing !== []) {
            return ConnectionTestResult::fail('Missing: '.implode(', ', $missing).'.');
        }
        $c = array_map(fn ($v): string => trim((string) $v), $credentials);
        $live = IntegrationSetting::query()->where('provider', $provider->key)->value('mode') === 'live';

        try {
            $response = match ($provider->key) {
                'yoco' => $this->http->withToken($c['secret_key'])->acceptJson()->timeout(15)->get('https://payments.yoco.com/api/webhooks'),
                'ozow' => $this->http->withHeaders(['ApiKey' => $c['api_key']])->acceptJson()->timeout(15)
                    ->get(($live ? 'https://api.ozow.com' : 'https://stagingapi.ozow.com').'/GetTransactionByReference', ['siteCode' => $c['site_code'], 'transactionReference' => self::PROBE]),
                'peach' => $this->http->withToken($c['access_token'])->acceptJson()->timeout(15)
                    ->get(($live ? 'https://card.peachpayments.com' : 'https://sandbox-card.peachpayments.com').'/v1/query', ['entityId' => $c['entity_id'], 'merchantTransactionId' => self::PROBE]),
                default => null,
            };
        } catch (Throwable) {
            return ConnectionTestResult::fail("Could not reach {$provider->name}.");
        }

        if (! $response instanceof Response) {
            return ConnectionTestResult::fail("No live test for {$provider->name}.");
        }
        if (in_array($response->status(), [401, 403], true) || $this->peachAuthFailed($provider->key, $response)) {
            return ConnectionTestResult::fail("{$provider->name} rejected the keys (HTTP {$response->status()}).");
        }
        if ($response->serverError()) {
            return ConnectionTestResult::fail("{$provider->name} is not responding properly (HTTP {$response->status()}). Try again later.");
        }

        return ConnectionTestResult::ok("Connected to {$provider->name}".($live ? '' : ' (test environment)').'.');
    }

    /** Peach reports bad credentials as result code 800.900.x even on HTTP 400. */
    private function peachAuthFailed(string $provider, Response $response): bool
    {
        return $provider === 'peach' && str_starts_with((string) $response->json('result.code'), '800.900.');
    }
}
