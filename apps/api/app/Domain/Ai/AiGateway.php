<?php

declare(strict_types=1);

namespace App\Domain\Ai;

use App\Domain\Ai\Providers\AnthropicProvider;
use App\Domain\Ai\Providers\GeminiProvider;
use App\Domain\Ai\Providers\OpenAiProvider;
use App\Domain\Integrations\IntegrationCategory;
use App\Domain\Integrations\IntegrationManager;
use App\Models\IntegrationSetting;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Every AI call in Lumora goes through here (curriculum builder, content
 * engine, Lum AI): the primary AI provider from HQ → Integrations, falling
 * back to the next enabled one. Usage and cost are recorded per call; no
 * learner identifiers are ever sent to a provider.
 */
final class AiGateway
{
    /** @var array<string, class-string<AiProvider>> */
    public const PROVIDERS = [
        'anthropic' => AnthropicProvider::class,
        'openai' => OpenAiProvider::class,
        'gemini' => GeminiProvider::class,
    ];

    public function __construct(private readonly IntegrationManager $integrations, private readonly Container $container) {}

    public function available(): bool
    {
        return $this->integrations->primary(IntegrationCategory::Ai) !== null;
    }

    /** @throws AiException when no provider is configured or all fail */
    public function complete(AiRequest $request): AiResponse
    {
        $settings = IntegrationSetting::query()->where('category', IntegrationCategory::Ai->value)->where('enabled', true)
            ->orderByRaw('CASE WHEN provider = ? THEN 0 ELSE 1 END', [$request->preferProvider ?? ''])
            ->orderByDesc('is_primary')->orderBy('id')->get();
        if ($settings->isEmpty()) {
            throw new AiException('No AI provider is set up. Add one in HQ → Integrations → AI.');
        }

        $last = null;
        foreach ($settings as $setting) {
            $class = self::PROVIDERS[$setting->provider] ?? null;
            if ($class === null) {
                continue;
            }
            try {
                /** @var AiProvider $provider */
                $provider = $this->container->make($class);
                $response = $provider->complete($request, $setting->credentials ?? []);
                $this->record($request, $response);

                return $response;
            } catch (Throwable $e) {
                $last = $e;
                report($e);
            }
        }

        throw new AiException('The AI service is not available right now.', 0, $last);
    }

    private function record(AiRequest $request, AiResponse $response): void
    {
        [$in, $out] = config("lumora.ai_prices.{$response->model}", config('lumora.ai_prices.default'));
        DB::table('ai_usage')->insert([
            'purpose' => mb_substr($request->purpose, 0, 40),
            'provider' => $response->provider,
            'model' => mb_substr($response->model, 0, 60),
            'learner_profile_id' => $request->learnerId,
            'input_tokens' => $response->inputTokens,
            'output_tokens' => $response->outputTokens,
            // Micro-dollars (USD per 1M tokens × tokens).
            'cost_micro_usd' => (int) round($response->inputTokens * (float) $in + $response->outputTokens * (float) $out),
            'created_at' => now(),
        ]);
    }
}
