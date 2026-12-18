<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Testers;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Integrations\Contracts\ConnectionTester;
use App\Domain\Integrations\ProviderDefinition;
use Illuminate\Http\Client\Factory as HttpFactory;
use Throwable;

/** Lists Azure's voices for the region and checks that isiZulu (zu-ZA) voices are there. */
final class AzureSpeechTester implements ConnectionTester
{
    public function __construct(private readonly HttpFactory $http) {}

    public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult
    {
        $key = trim((string) ($credentials['key'] ?? ''));
        $region = trim((string) ($credentials['region'] ?? '')) ?: 'southafricanorth';
        if ($key === '' || ! preg_match('/^[a-z0-9]+$/', $region)) {
            return ConnectionTestResult::fail('Add the key and a region such as southafricanorth.');
        }

        try {
            $response = $this->http->withHeaders(['Ocp-Apim-Subscription-Key' => $key])->timeout(15)
                ->get("https://{$region}.tts.speech.microsoft.com/cognitiveservices/voices/list");
        } catch (Throwable) {
            return ConnectionTestResult::fail('Could not reach Azure Speech in '.$region.'.');
        }
        if ($response->failed()) {
            return ConnectionTestResult::fail('Azure rejected the key for '.$region.' (HTTP '.$response->status().').');
        }

        $voices = collect((array) $response->json());
        $zulu = $voices->where('Locale', 'zu-ZA')->count();
        $english = $voices->where('Locale', 'en-ZA')->count();

        return $zulu > 0
            ? ConnectionTestResult::ok("Connected. {$zulu} isiZulu and {$english} South African English voices available.")
            : ConnectionTestResult::fail('Connected, but no isiZulu (zu-ZA) voices in this region.');
    }
}
