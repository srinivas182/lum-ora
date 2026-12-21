<?php

declare(strict_types=1);

namespace App\Domain\Safety;

use App\Domain\Ai\AiRoutes;
use App\Domain\Platform\PlatformSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * HQ insights v1 (Sprint 11D): sign-ups, activity, paid conversion and AI
 * costs, all counts and sums (no personal details).
 */
final class HqInsights
{
    public function __construct(private readonly PlatformSettings $settings) {}

    /** @return array<string, mixed> */
    public function overview(): array
    {
        $weeks = [];
        $start = Carbon::now()->startOfWeek()->subWeeks(11);
        for ($i = 0; $i < 12; $i++) {
            $from = $start->copy()->addWeeks($i);
            $to = $from->copy()->addWeek();
            $weeks[] = [
                'week' => $from->toDateString(),
                'families' => DB::table('users')->join('model_has_roles', 'model_has_roles.model_id', '=', 'users.id')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                    ->where('roles.name', 'parent')->where('model_has_roles.model_type', 'App\\Models\\User')->whereBetween('users.created_at', [$from, $to])->count(),
                'learners' => DB::table('learner_profiles')->whereBetween('created_at', [$from, $to])->count(),
            ];
        }
        $today = Carbon::now('Africa/Johannesburg')->toDateString();
        $active = fn (int $days): int => DB::table('learning_days')->where('date', '>', Carbon::now('Africa/Johannesburg')->subDays($days)->toDateString())->where('date', '<=', $today)->distinct()->count('learner_profile_id');
        $learners = DB::table('learner_profiles')->whereNull('deleted_at')->count();
        $paid = DB::table('subscriptions')->join('plans', 'plans.id', '=', 'subscriptions.plan_id')->whereIn('subscriptions.status', ['active', 'past_due', 'cancelled'])
            ->where('subscriptions.source', '!=', 'hq_grant')->where('plans.is_free', false)->where(fn ($q) => $q->whereNull('subscriptions.current_period_end')->orWhere('subscriptions.current_period_end', '>', now()))
            ->select('plans.key', 'plans.name', DB::raw('count(distinct subscriptions.learner_profile_id) as n'))->groupBy('plans.key', 'plans.name')->get();
        $paidTotal = (int) $paid->sum('n');

        $month = Carbon::now()->startOfMonth();
        $usage = DB::table('ai_usage')->where('created_at', '>=', $month)->select('purpose', 'provider', DB::raw('sum(cost_micro_usd) as cost'), DB::raw('count(*) as calls'))->groupBy('purpose', 'provider')->get();
        $usd = fn (float|int $micro): float => round($micro / 1_000_000, 2);
        $byGroup = $usage->groupBy(fn (object $r): string => AiRoutes::group((string) $r->purpose))
            ->map(fn ($rows, string $g): array => ['label' => AiRoutes::GROUPS[$g]['label'] ?? $g, 'usd' => $usd((int) $rows->sum('cost')), 'calls' => (int) $rows->sum('calls')])->sortByDesc('usd')->values()->all();
        $byProvider = $usage->groupBy('provider')->map(fn ($rows, string $p): array => ['provider' => $p, 'usd' => $usd((int) $rows->sum('cost'))])->sortByDesc('usd')->values()->all();
        $spent = $usd((int) $usage->sum('cost'));
        $budget = $this->settings->int('ai_monthly_budget_usd');

        return [
            'weeks' => $weeks,
            'active' => ['d7' => $active(7), 'd30' => $active(30), 'learners' => $learners],
            'conversion' => ['paid' => $paidTotal, 'learners' => $learners, 'rate' => $learners > 0 ? round($paidTotal / $learners, 3) : 0,
                'plans' => $paid->map(fn (object $p): array => ['key' => (string) $p->key, 'name' => (string) $p->name, 'learners' => (int) $p->n])->values()->all()],
            'ai' => ['spent' => $spent, 'budget' => $budget, 'share' => $budget > 0 ? round($spent / $budget, 3) : 0, 'groups' => $byGroup, 'providers' => $byProvider,
                'projected' => round($spent / max(1, Carbon::now()->day) * Carbon::now()->daysInMonth, 2)],
            'safety' => ['open' => DB::table('safety_cases')->whereIn('status', ['open', 'in_review'])->count(), 'urgent' => DB::table('safety_cases')->whereIn('status', ['open', 'in_review'])->where('priority', 'urgent')->count()],
        ];
    }
}
