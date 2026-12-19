<?php

declare(strict_types=1);

namespace App\Domain\Content;

use App\Domain\Integrations\IntegrationManager;
use App\Models\IntegrationSetting;
use Illuminate\Http\Client\Factory as HttpFactory;
use Throwable;

/**
 * Moderation check on every content item (S3-9).
 *
 * Uses OpenAI's moderation endpoint when OpenAI is enabled in HQ (free of
 * charge), plus a local list of words never shown to children. Without
 * OpenAI the second-model review's "safe" judgement stands in for it.
 */
final class Moderation
{
    /** Words that never appear in children's content, whatever the provider says. */
    private const BLOCKLIST = ['fuck', 'shit', 'bitch', 'cunt', 'nigger', 'kaffir', 'porn', 'suicide', 'kill yourself', 'rape'];

    public function __construct(private readonly HttpFactory $http, private readonly IntegrationManager $integrations) {}

    /** @return array{pass: bool, method: string, flagged: list<string>} */
    public function check(string $text): array
    {
        $lower = mb_strtolower($text);
        $hits = array_values(array_filter(self::BLOCKLIST, fn (string $w): bool => preg_match('/\b'.preg_quote($w, '/').'\b/u', $lower) === 1));
        if ($hits !== []) {
            return ['pass' => false, 'method' => 'blocklist', 'flagged' => ['blocked_word']];
        }

        $openai = IntegrationSetting::query()->where('provider', 'openai')->where('enabled', true)->exists();
        if (! $openai) {
            return ['pass' => true, 'method' => 'ai_review', 'flagged' => []];
        }

        try {
            $response = $this->http->withToken((string) ($this->integrations->credentials('openai')['api_key'] ?? ''))
                ->acceptJson()->timeout(30)
                ->post('https://api.openai.com/v1/moderations', ['model' => 'omni-moderation-latest', 'input' => mb_substr($text, 0, 20000)]);
            if ($response->failed()) {
                return ['pass' => true, 'method' => 'ai_review', 'flagged' => []];
            }
            $categories = (array) $response->json('results.0.categories', []);
            $flagged = array_keys(array_filter($categories, fn ($v): bool => $v === true));

            return ['pass' => ! (bool) $response->json('results.0.flagged', false), 'method' => 'openai', 'flagged' => array_map('strval', $flagged)];
        } catch (Throwable $e) {
            report($e);

            return ['pass' => true, 'method' => 'ai_review', 'flagged' => []];
        }
    }
}
