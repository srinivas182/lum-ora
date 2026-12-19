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

    public function __construct(private readonly IntegrationManager $integrations, private readonly Container $container, private readonly AiRoutes $routes) {}

    public function available(): bool
    {
        return $this->integrations->primary(IntegrationCategory::Ai) !== null;
    }

    /**
     * Tries, in order: a provider the caller prefers (the content review's
     * second opinion), the HQ route for this kind of work (primary then
     * fallback, cheaper first for Lum AI once the budget is used), then any
     * other enabled provider.
     *
     * @throws AiException when no provider is configured or all fail
     */
    public function complete(AiRequest $request): AiResponse
    {
        $settings = IntegrationSetting::query()->where('category', IntegrationCategory::Ai->value)->where('enabled', true)
            ->orderByDesc('is_primary')->orderBy('id')->get()->keyBy('provider');
        if ($settings->isEmpty()) {
            throw new AiException('No AI provider is set up. Add one in HQ → Integrations → AI.');
        }

        $steps = [];
        if ($request->preferProvider !== null) {
            $steps[] = ['provider' => $request->preferProvider, 'model' => null];
        }
        array_push($steps, ...$this->routes->plan($request->purpose));
        foreach ($settings->keys() as $provider) {
            $steps[] = ['provider' => (string) $provider, 'model' => null];
        }

        $last = null;
        $tried = [];
        foreach ($steps as $step) {
            $key = $step['provider'].'|'.($step['model'] ?? '');
            $setting = $settings->get($step['provider']);
            $class = self::PROVIDERS[$step['provider']] ?? null;
            if ($setting === null || $class === null || isset($tried[$key])) {
                continue;
            }
            $tried[$key] = true;
            try {
                /** @var AiProvider $provider */
                $provider = $this->container->make($class);
                $credentials = $setting->credentials ?? [];
                if ($step['model'] !== null) {
                    $credentials['model'] = $step['model'];
                }
                $response = $provider->complete($request, $credentials);

                return $this->record($request, $response);
            } catch (Throwable $e) {
                $last = $e;
                report($e);
            }
        }

        throw new AiException('The AI service is not available right now.', 0, $last);
    }

    /**
     * Enabled AI providers, primary first.
     *
     * @return list<string>
     */
    public function providers(): array
    {
        return IntegrationSetting::query()->where('category', IntegrationCategory::Ai->value)->where('enabled', true)
            ->orderByDesc('is_primary')->orderBy('id')->pluck('provider')
            ->filter(fn (string $p): bool => isset(self::PROVIDERS[$p]))->values()->all();
    }

    /** This calendar month's AI spend in US dollars. */
    public function monthSpendUsd(): float
    {
        return $this->routes->monthSpendUsd();
    }

    private function record(AiRequest $request, AiResponse $response): AiResponse
    {
        [$in, $out] = config("lumora.ai_prices.{$response->model}", config('lumora.ai_prices.default'));
        $cost = (int) round($response->inputTokens * (float) $in + $response->outputTokens * (float) $out);
        DB::table('ai_usage')->insert([
            'purpose' => mb_substr($request->purpose, 0, 40),
            'provider' => $response->provider,
            'model' => mb_substr($response->model, 0, 60),
            'learner_profile_id' => $request->learnerId,
            'input_tokens' => $response->inputTokens,
            'output_tokens' => $response->outputTokens,
            // Micro-dollars (USD per 1M tokens × tokens).
            'cost_micro_usd' => $cost,
            'created_at' => now(),
        ]);
        app(BudgetAlerts::class)->check();

        return new AiResponse($response->text, $response->provider, $response->model, $response->inputTokens, $response->outputTokens, $cost);
    }
}
