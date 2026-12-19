<?php

declare(strict_types=1);

namespace App\Domain\Ai;

use App\Domain\Platform\PlatformSettings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Which provider and model does which AI work (Sprint 5D, §5.5). HQ sets a
 * primary and a fallback for each purpose; changes apply on the next call,
 * with no deploy. When the month's budget is used up, learner-facing work
 * (Lum AI) moves to the fallback, which should be the cheaper model. It is
 * never switched off.
 */
final class AiRoutes
{
    /** Purpose groups shown in HQ, with the request purposes they cover. */
    public const GROUPS = [
        'tutor' => ['label' => 'Lum AI tutor', 'learner_facing' => true],
        'photo' => ['label' => 'Lum AI photo reading', 'learner_facing' => true],
        'content' => ['label' => 'Content generation', 'learner_facing' => false],
        'review' => ['label' => 'Content review (second opinion)', 'learner_facing' => false],
        'curriculum' => ['label' => 'Curriculum reading', 'learner_facing' => false],
    ];

    public function __construct(private readonly PlatformSettings $settings) {}

    public static function group(string $purpose): string
    {
        return match (true) {
            $purpose === 'tutor_photo' => 'photo',
            str_starts_with($purpose, 'tutor') => 'tutor',
            $purpose === 'content_review' => 'review',
            str_starts_with($purpose, 'content') => 'content',
            str_starts_with($purpose, 'curriculum') => 'curriculum',
            default => 'content',
        };
    }

    /**
     * Provider/model pairs to try in order for a request purpose.
     *
     * @return list<array{provider: string, model: string|null}>
     */
    public function plan(string $purpose): array
    {
        $group = self::group($purpose);
        $route = $this->all()[$group] ?? null;
        $steps = [];
        if ($route !== null) {
            $primary = $route['primary_provider'] ? ['provider' => $route['primary_provider'], 'model' => $route['primary_model'] ?: null] : null;
            $fallback = $route['fallback_provider'] ? ['provider' => $route['fallback_provider'], 'model' => $route['fallback_model'] ?: null] : null;
            $cheapFirst = (self::GROUPS[$group]['learner_facing'] ?? false) && $this->overBudget();
            $steps = array_values(array_filter($cheapFirst ? [$fallback, $primary] : [$primary, $fallback]));
        }

        return $steps;
    }

    /** @return array<string, array{primary_provider: string|null, primary_model: string|null, fallback_provider: string|null, fallback_model: string|null}> */
    public function all(): array
    {
        return Cache::remember('ai_routes', 60, fn (): array => DB::table('ai_routes')->get()->keyBy('purpose')
            ->map(fn (object $r): array => ['primary_provider' => $r->primary_provider, 'primary_model' => $r->primary_model, 'fallback_provider' => $r->fallback_provider, 'fallback_model' => $r->fallback_model])->all());
    }

    /**
     * @param  array<string, array{primary_provider?: string|null, primary_model?: string|null, fallback_provider?: string|null, fallback_model?: string|null}>  $routes
     */
    public function save(array $routes, ?int $by): void
    {
        foreach ($routes as $purpose => $r) {
            DB::table('ai_routes')->updateOrInsert(['purpose' => $purpose], [
                'primary_provider' => $r['primary_provider'] ?? null, 'primary_model' => $r['primary_model'] ?? null,
                'fallback_provider' => $r['fallback_provider'] ?? null, 'fallback_model' => $r['fallback_model'] ?? null,
                'updated_by' => $by, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        Cache::forget('ai_routes');
    }

    public function budgetUsd(): int
    {
        return $this->settings->int('ai_monthly_budget_usd');
    }

    public function monthSpendUsd(): float
    {
        return (int) DB::table('ai_usage')->where('created_at', '>=', now()->startOfMonth())->sum('cost_micro_usd') / 1_000_000;
    }

    public function overBudget(): bool
    {
        $budget = $this->budgetUsd();

        return $budget > 0 && $this->monthSpendUsd() >= $budget;
    }
}
