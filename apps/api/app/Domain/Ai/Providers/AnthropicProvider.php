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

/** Anthropic Messages API (PDF documents and images as content blocks). */
final class AnthropicProvider implements AiProvider, ConnectionTester
{
    public const DEFAULT_MODEL = 'claude-sonnet-5-5';

    public function __construct(private readonly HttpFactory $http) {}

    public function key(): string
    {
        return 'anthropic';
    }

    public function complete(AiRequest $request, array $credentials): AiResponse
    {
        $model = trim((string) ($credentials['model'] ?? '')) ?: self::DEFAULT_MODEL;
        $messages = [];
        $last = count($request->messages) - 1;
        foreach ($request->messages as $i => $m) {
            $content = [];
            if ($i === $last && $m['role'] === 'user') {
                foreach ($request->attachments as $a) {
                    $content[] = str_starts_with($a['mime'], 'image/')
                        ? ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $a['mime'], 'data' => $a['data']]]
                        : ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => $a['mime'], 'data' => $a['data']]];
                }
            }
            $content[] = ['type' => 'text', 'text' => $m['content']];
            $messages[] = ['role' => $m['role'], 'content' => $content];
        }

        $response = $this->http->withHeaders([
            'x-api-key' => (string) ($credentials['api_key'] ?? ''),
            'anthropic-version' => '2023-06-01',
        ])->acceptJson()->timeout(120)->post('https://api.anthropic.com/v1/messages', [
            'model' => $model,
            'max_tokens' => $request->maxTokens,
            'system' => $request->system.($request->json ? "\n\nReply with one JSON object only." : ''),
            'messages' => $messages,
        ]);
        if ($response->failed()) {
            throw new AiException('Anthropic error '.$response->status().': '.mb_substr((string) $response->json('error.message', $response->body()), 0, 200));
        }

        $text = collect((array) $response->json('content'))->where('type', 'text')->pluck('text')->implode('');

        return new AiResponse($text, 'anthropic', $model, (int) $response->json('usage.input_tokens', 0), (int) $response->json('usage.output_tokens', 0));
    }

    public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult
    {
        try {
            $r = $this->complete(AiRequest::single('connection_test', 'You are a connection test.', 'Reply with the word OK.', maxTokens: 10), $credentials);
        } catch (Throwable $e) {
            return ConnectionTestResult::fail(mb_substr($e->getMessage(), 0, 200));
        }

        return ConnectionTestResult::ok("Connected to Anthropic ({$r->model}).");
    }
}
