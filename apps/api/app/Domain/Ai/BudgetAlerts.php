<?php

declare(strict_types=1);

namespace App\Domain\Ai;

use App\Domain\Access\Role;
use App\Domain\Billing\BillingNotifier;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

/** Tells HQ admins once a month when AI spend reaches 80% and 100% of the budget (Sprint 5D). */
final class BudgetAlerts
{
    public function __construct(private readonly AiRoutes $routes, private readonly BillingNotifier $notifier) {}

    public function check(): void
    {
        $budget = $this->routes->budgetUsd();
        if ($budget <= 0) {
            return;
        }
        $spent = $this->routes->monthSpendUsd();
        foreach ([100, 80] as $level) {
            if ($spent < $budget * $level / 100) {
                continue;
            }
            if (! Cache::add('ai_budget_alert:'.now()->format('Y-m').":{$level}", true, now()->endOfMonth())) {
                return;
            }
            $text = $level === 100
                ? sprintf('Lumora has used its AI budget for %s (US$%.2f of US$%d). Lum AI has moved to the fallback model and bulk content generation is paused. Change the budget in HQ → Settings.', now()->format('F'), $spent, $budget)
                : sprintf('Lumora has used 80%% of this month’s AI budget (US$%.2f of US$%d). See HQ → AI.', $spent, $budget);
            foreach (User::role(Role::HqAdmin->value)->get() as $admin) {
                $this->notifier->send($admin, "AI budget {$level}% used", $text, 'ai_budget');
            }
            activity('ai')->event("budget_{$level}")->withProperties(['spent' => round($spent, 2), 'budget' => $budget])->log("AI spend reached {$level}% of the monthly budget");

            return;
        }
    }
}
