<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Billing\Contracts\PaymentGateway;
use App\Domain\Billing\Gateways\PayFastGateway;
use App\Domain\Billing\Gateways\PaystackGateway;
use App\Models\IntegrationSetting;
use Illuminate\Contracts\Container\Container;

/**
 * The gateways that can run Lumora subscriptions (Sprint 2 spec, D2), and
 * which of them HQ has enabled. PayFast is offered first.
 */
final class Gateways
{
    /** @var array<string, class-string<PaymentGateway>> */
    public const SUBSCRIPTION_GATEWAYS = [
        'payfast' => PayFastGateway::class,
        'paystack' => PaystackGateway::class,
    ];

    public function __construct(private readonly Container $container) {}

    public function get(string $key): PaymentGateway
    {
        $class = self::SUBSCRIPTION_GATEWAYS[$key] ?? throw new BillingException('That payment method is not available.', 'gateway_unavailable');

        return $this->container->make($class);
    }

    /**
     * Enabled gateways in offer order: PayFast first, then Paystack.
     *
     * @return list<string>
     */
    public function available(): array
    {
        $enabled = IntegrationSetting::query()->whereIn('provider', array_keys(self::SUBSCRIPTION_GATEWAYS))->where('enabled', true)->pluck('provider')->all();

        return array_values(array_filter(array_keys(self::SUBSCRIPTION_GATEWAYS), fn (string $key): bool => in_array($key, $enabled, true)));
    }
}
