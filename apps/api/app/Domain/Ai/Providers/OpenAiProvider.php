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

/** OpenAI Chat Completions (files and images as content parts). Model set in HQ. */
final class OpenAiProvider implements AiProvider, ConnectionTester
{
    public const DEFAULT_MODEL = 'gpt-6.1-terra';

    public function __construct(private readonly HttpFactory $http) {}

    public function key(): string
    {
        return 'openai';
    }

    public function complete(AiRequest $request, array $credentials): AiResponse
    {
        $model = trim((string) ($credentials['model'] ?? '')) ?: self::DEFAULT_MODEL;
        $messages = [['role' => 'system', 'content' => $request->system]];
        $last = count($request->messages) - 1;
        foreach ($request->messages as $i => $m) {
            if ($i === $last && $m['role'] === 'user' && $request->attachments !== []) {
                $parts = [];
                foreach ($request->attachments as $a) {
                    $uri = "data:{$a['mime']};base64,{$a['data']}";
                    $parts[] = str_starts_with($a['mime'], 'image/')
                        ? ['type' => 'image_url', 'image_url' => ['url' => $uri]]
                        : ['type' => 'file', 'file' => ['filename' => $a['name'] ?? 'document.pdf', 'file_data' => $uri]];
                }
                $parts[] = ['type' => 'text', 'text' => $m['content']];
                $messages[] = ['role' => 'user', 'content' => $parts];

                continue;
            }
            $messages[] = $m;
        }

        $body = ['model' => $model, 'messages' => $messages, 'max_completion_tokens' => $request->maxTokens];
        if ($request->json) {
            $body['response_format'] = ['type' => 'json_object'];
        }
        $response = $this->http->withToken((string) ($credentials['api_key'] ?? ''))->acceptJson()->timeout(120)
            ->post('https://api.openai.com/v1/chat/completions', $body);
        if ($response->failed()) {
            throw new AiException('OpenAI error '.$response->status().': '.mb_substr((string) $response->json('error.message', $response->body()), 0, 200));
        }

        return new AiResponse((string) $response->json('choices.0.message.content', ''), 'openai', $model, (int) $response->json('usage.prompt_tokens', 0), (int) $response->json('usage.completion_tokens', 0));
    }

    public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult
    {
        try {
            $r = $this->complete(AiRequest::single('connection_test', 'You are a connection test.', 'Reply with the word OK.', maxTokens: 20), $credentials);
        } catch (Throwable $e) {
            return ConnectionTestResult::fail(mb_substr($e->getMessage(), 0, 200));
        }

        return ConnectionTestResult::ok("Connected to OpenAI ({$r->model}).");
    }
}
