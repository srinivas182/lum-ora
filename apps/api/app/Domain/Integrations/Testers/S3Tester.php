<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Testers;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Integrations\Contracts\ConnectionTester;
use App\Domain\Integrations\ProviderDefinition;
use App\Support\AwsSigV4;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;
use Throwable;

/** Writes, reads back and deletes a small test object (S3 and S3-compatible hosts). */
final class S3Tester implements ConnectionTester
{
    public function __construct(private readonly HttpFactory $http, private readonly AwsSigV4 $signer) {}

    public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult
    {
        $key = trim((string) ($credentials['key'] ?? ''));
        $secret = trim((string) ($credentials['secret'] ?? ''));
        $region = trim((string) ($credentials['region'] ?? '')) ?: 'af-south-1';
        $bucket = trim((string) ($credentials['bucket'] ?? ''));
        $endpoint = rtrim(trim((string) ($credentials['endpoint'] ?? '')), '/');

        if ($key === '' || $secret === '' || $bucket === '' || ($provider->key === 's3_compatible' && $endpoint === '')) {
            return ConnectionTestResult::fail('Add the access key, secret, bucket'.($provider->key === 's3_compatible' ? ' and endpoint.' : '.'));
        }

        $base = $endpoint !== '' ? "{$endpoint}/{$bucket}" : "https://{$bucket}.s3.{$region}.amazonaws.com";
        $url = $base.'/lumora-connection-test/'.Str::lower(Str::random(12)).'.txt';
        $body = 'Lumora connection test '.now()->toIso8601String();

        try {
            $put = $this->call('PUT', $url, $region, $key, $secret, $body);
            if ($put->failed()) {
                return ConnectionTestResult::fail('Could not write to the bucket (HTTP '.$put->status().'). Check the key has PutObject on it.');
            }
            $get = $this->call('GET', $url, $region, $key, $secret);
            $this->call('DELETE', $url, $region, $key, $secret);
        } catch (Throwable) {
            return ConnectionTestResult::fail('Could not reach the storage host.');
        }

        return $get->successful() && $get->body() === $body
            ? ConnectionTestResult::ok("Connected. Wrote, read and deleted a test file in {$bucket}.")
            : ConnectionTestResult::fail('Wrote a test file but could not read it back (HTTP '.$get->status().').');
    }

    private function call(string $method, string $url, string $region, string $key, string $secret, string $body = ''): Response
    {
        $headers = $this->signer->sign($method, $url, $region, 's3', $key, $secret, $body, ['x-amz-content-sha256' => hash('sha256', $body)]);
        $request = $this->http->withHeaders($headers)->timeout(15);

        return match ($method) {
            'PUT' => $request->withBody($body, 'text/plain')->put($url),
            'DELETE' => $request->delete($url),
            default => $request->get($url),
        };
    }
}
