<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateways;

use App\Domain\Billing\BillingException;
use App\Domain\Billing\Contracts\PaymentGateway;
use App\Domain\Integrations\IntegrationManager;
use App\Models\IntegrationSetting;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Http\Client\Factory as HttpFactory;

/**
 * Shared behaviour for "pay once for 1, 3 or 12 months" gateways (Sprint 6E):
 * no stored card and nothing to cancel or re-price at the gateway. Lumora
 * reminds the parent before the end; paying again extends the plan.
 */
abstract class PrepaidGateway implements PaymentGateway
{
    public function __construct(protected readonly IntegrationManager $integrations, protected readonly HttpFactory $http) {}

    public function billing(): string
    {
        return self::PREPAID;
    }

    public function cancel(Subscription $subscription): void
    {
        // Nothing renews at the gateway.
    }

    public function changePlan(Subscription $subscription, Plan $plan, int $amountCents): void
    {
        // The next purchase uses the plan's price at that time.
    }

    public function updateCardUrl(Subscription $subscription, string $returnUrl): string
    {
        throw new BillingException('This plan was paid once and does not use a saved card. Pay again before it ends to keep it.', 'prepaid');
    }

    /** @return array<string, string> */
    protected function credentials(): array
    {
        return array_map(fn ($v): string => trim((string) $v), $this->integrations->credentials($this->key()));
    }

    protected function live(): bool
    {
        return IntegrationSetting::query()->where('provider', $this->key())->value('mode') === 'live';
    }

    /** Our subscription id from a merchant reference like "lum-sub-42-20261220101500". */
    protected function subscriptionFromReference(string $reference): ?int
    {
        return preg_match('/^lum-sub-(\d+)-/', $reference, $m) === 1 ? (int) $m[1] : null;
    }

    protected function reference(Subscription $subscription): string
    {
        return 'lum-sub-'.$subscription->id.'-'.now()->format('YmdHis');
    }
}
