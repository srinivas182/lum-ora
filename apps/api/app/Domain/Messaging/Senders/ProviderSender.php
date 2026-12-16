<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Senders;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Integrations\Contracts\ConnectionTester;
use App\Domain\Integrations\ProviderDefinition;
use App\Domain\Messaging\Contracts\MessageSender;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Throwable;

/**
 * Shared plumbing for provider senders. Each sender can also check its
 * credentials against the provider without sending a message, which powers
 * "Test connection" in HQ → Integrations.
 */
abstract class ProviderSender implements ConnectionTester, MessageSender
{
    public function __construct(protected readonly HttpFactory $http) {}

    /**
     * Calls a read-only provider endpoint that proves the credentials work.
     *
     * @param  array<string, mixed>  $credentials
     */
    abstract protected function checkCredentials(array $credentials): ConnectionTestResult;

    /** @param  array<string, mixed>  $credentials */
    public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult
    {
        $missing = array_values(array_filter(
            $provider->requiredKeys(),
            fn (string $key): bool => trim((string) ($credentials[$key] ?? '')) === '',
        ));
        if ($missing !== []) {
            return ConnectionTestResult::fail('Missing settings: '.implode(', ', $missing).'.');
        }

        try {
            return $this->checkCredentials($credentials);
        } catch (ConnectionException) {
            return ConnectionTestResult::fail("Could not reach {$provider->name}. Check the network and try again.");
        } catch (Throwable $e) {
            return ConnectionTestResult::fail("{$provider->name} test failed: ".class_basename($e));
        }
    }

    protected function client(): PendingRequest
    {
        return $this->http->timeout(15)->connectTimeout(5)->acceptJson();
    }

    /** @param  array<string, mixed>  $credentials */
    protected function value(array $credentials, string $key, string $default = ''): string
    {
        $value = trim((string) ($credentials[$key] ?? ''));

        return $value === '' ? $default : $value;
    }

    /** A short, safe error from a provider response (never the request body). */
    protected function errorFrom(Response $response): string
    {
        $json = $response->json();
        $detail = is_array($json)
            ? (data_get($json, 'error.message') ?? data_get($json, 'message') ?? data_get($json, 'error') ?? data_get($json, 'errors.0.description'))
            : null;

        return 'HTTP '.$response->status().(is_string($detail) ? ': '.mb_substr($detail, 0, 200) : '');
    }

    /** Digits only, as some SMS APIs want "27821234567" rather than "+27821234567". */
    protected function digits(string $e164): string
    {
        return ltrim($e164, '+');
    }
}
