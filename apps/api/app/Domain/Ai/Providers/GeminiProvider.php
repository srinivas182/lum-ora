<?php

declare(strict_types=1);

namespace App\Domain\Ai\Providers;

use App\Domain\Ai\AiException;
use App\Domain\Ai\AiProvider;
use App\Domain\Ai\AiRequest;
use App\Domain\Ai\AiResponse;
use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Integrations\Contracts\ConnectionTester;
use App\Domain\Integrations\ProviderDefinition;
use Illuminate\Http\Client\Factory as HttpFactory;
use Throwable;

/**
 * Gemini generateContent (inline PDF and images). No sampling parameters are
 * sent: current Gemini models reject temperature, top_p and top_k.
 */
final class GeminiProvider implements AiProvider, ConnectionTester
{
    public const DEFAULT_MODEL = 'gemini-3.8-flash';

    public function __construct(private readonly HttpFactory $http) {}

    public function key(): string
    {
        return 'gemini';
    }

    public function complete(AiRequest $request, array $credentials): AiResponse
    {
        $model = trim((string) ($credentials['model'] ?? '')) ?: self::DEFAULT_MODEL;
        $contents = [];
        $last = count($request->messages) - 1;
        foreach ($request->messages as $i => $m) {
            $parts = [];
            if ($i === $last && $m['role'] === 'user') {
                foreach ($request->attachments as $a) {
                    $parts[] = ['inline_data' => ['mime_type' => $a['mime'], 'data' => $a['data']]];
                }
            }
            $parts[] = ['text' => $m['content']];
            $contents[] = ['role' => $m['role'] === 'assistant' ? 'model' : 'user', 'parts' => $parts];
        }

        $body = [
            'system_instruction' => ['parts' => [['text' => $request->system]]],
            'contents' => $contents,
            'generationConfig' => array_filter(['maxOutputTokens' => $request->maxTokens, 'responseMimeType' => $request->json ? 'application/json' : null]),
        ];
        $response = $this->http->withHeaders(['x-goog-api-key' => (string) ($credentials['api_key'] ?? '')])->acceptJson()->timeout(120)
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", $body);
        if ($response->failed()) {
            throw new AiException('Gemini error '.$response->status().': '.mb_substr((string) $response->json('error.message', $response->body()), 0, 200));
        }

        $text = collect((array) $response->json('candidates.0.content.parts'))->pluck('text')->filter()->implode('');

        return new AiResponse($text, 'gemini', $model, (int) $response->json('usageMetadata.promptTokenCount', 0), (int) $response->json('usageMetadata.candidatesTokenCount', 0));
    }

    public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult
    {
        try {
            $r = $this->complete(AiRequest::single('connection_test', 'You are a connection test.', 'Reply with the word OK.', maxTokens: 20), $credentials);
        } catch (Throwable $e) {
            return ConnectionTestResult::fail(mb_substr($e->getMessage(), 0, 200));
        }

        return ConnectionTestResult::ok("Connected to Gemini ({$r->model}).");
    }
}
