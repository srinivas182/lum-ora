<?php

declare(strict_types=1);

namespace App\Domain\Discovery;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Integrations\Contracts\ConnectionTester;
use App\Domain\Integrations\IntegrationCategory;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Integrations\ProviderDefinition;
use Illuminate\Http\Client\Factory as HttpFactory;
use RuntimeException;
use Throwable;

/**
 * Makes one picture with the image provider chosen in HQ → Integrations
 * (Sprint 7B). OpenAI (`/v1/images/generations`, `b64_json`) or Google
 * Gemini image models (`generateContent`; the image comes back as an inline
 * part). Also the providers' connection test: it checks the key and model
 * without paying for a picture.
 */
final class ImageGenerator implements ConnectionTester
{
    public const DEFAULT_MODELS = ['openai_images' => 'gpt-image-1', 'gemini_images' => 'gemini-2.5-flash-image'];

    public function __construct(private readonly HttpFactory $http, private readonly IntegrationManager $integrations) {}

    public function provider(): ?string
    {
        return $this->integrations->primary(IntegrationCategory::Images)?->provider;
    }

    /** @return array{bytes: string, mime: string, provider: string, model: string} */
    public function generate(string $prompt): array
    {
        $provider = $this->provider() ?? throw new RuntimeException('No image provider is connected.');
        $c = $this->integrations->credentials($provider);
        $model = $this->model($provider, $c);

        if ($provider === 'openai_images') {
            $r = $this->http->withToken((string) ($c['api_key'] ?? ''))->acceptJson()->timeout(120)
                ->post('https://api.openai.com/v1/images/generations', ['model' => $model, 'prompt' => $prompt, 'size' => '1024x1024', 'quality' => 'low', 'output_format' => 'webp', 'n' => 1]);
            $b64 = $r->successful() ? $r->json('data.0.b64_json') : null;
            $mime = 'image/webp';
        } else {
            $r = $this->http->withHeaders(['x-goog-api-key' => (string) ($c['api_key'] ?? '')])->acceptJson()->timeout(120)
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                    'contents' => [['parts' => [['text' => $prompt]]]],
                    'generationConfig' => ['responseModalities' => ['IMAGE'], 'imageConfig' => ['aspectRatio' => '1:1']],
                ]);
            [$b64, $mime] = $r->successful() ? $this->findImage((array) $r->json()) : [null, 'image/png'];
        }
        if (! is_string($b64) || $b64 === '') {
            throw new RuntimeException("The image provider returned no picture (HTTP {$r->status()}).");
        }
        $bytes = base64_decode($b64, true);
        if ($bytes === false || strlen($bytes) < 100) {
            throw new RuntimeException('The image provider returned an unreadable picture.');
        }

        return ['bytes' => $bytes, 'mime' => $mime, 'provider' => $provider, 'model' => $model];
    }

    public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult
    {
        $model = $this->model($provider->key, $credentials);
        try {
            $r = $provider->key === 'openai_images'
                ? $this->http->withToken((string) ($credentials['api_key'] ?? ''))->acceptJson()->timeout(15)->get("https://api.openai.com/v1/models/{$model}")
                : $this->http->withHeaders(['x-goog-api-key' => (string) ($credentials['api_key'] ?? '')])->acceptJson()->timeout(15)->get("https://generativelanguage.googleapis.com/v1beta/models/{$model}");
        } catch (Throwable) {
            return ConnectionTestResult::fail('Could not reach the image provider.');
        }
        if ($r->status() === 401 || $r->status() === 403) {
            return ConnectionTestResult::fail('The API key was refused.');
        }
        if ($r->failed()) {
            return ConnectionTestResult::fail("The model “{$model}” was not found for this key (HTTP {$r->status()}).");
        }

        return ConnectionTestResult::ok("Connected. Pictures will use {$model}.");
    }

    /** @param  array<string, mixed>  $c */
    private function model(string $provider, array $c): string
    {
        $model = trim((string) ($c['model'] ?? ''));

        return preg_match('/^[a-z0-9.\-_]{2,60}$/i', $model) === 1 ? $model : (self::DEFAULT_MODELS[$provider] ?? 'gpt-image-1');
    }

    /**
     * The first inline image anywhere in a Gemini response (field names vary
     * between camelCase and snake_case across API versions).
     *
     * @param  array<mixed>  $node
     * @return array{0: string|null, 1: string}
     */
    private function findImage(array $node): array
    {
        $mime = $node['mimeType'] ?? $node['mime_type'] ?? null;
        if (is_string($mime) && str_starts_with($mime, 'image/') && is_string($node['data'] ?? null)) {
            return [$node['data'], $mime];
        }
        foreach ($node as $child) {
            if (is_array($child)) {
                [$data, $m] = $this->findImage($child);
                if ($data !== null) {
                    return [$data, $m];
                }
            }
        }

        return [null, 'image/png'];
    }
}
