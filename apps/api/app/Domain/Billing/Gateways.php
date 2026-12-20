<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Billing\Contracts\PaymentGateway;
use App\Domain\Billing\Gateways\OzowGateway;
use App\Domain\Billing\Gateways\PayFastGateway;
use App\Domain\Billing\Gateways\PaystackGateway;
use App\Domain\Billing\Gateways\PayUGateway;
use App\Domain\Billing\Gateways\PeachGateway;
use App\Domain\Billing\Gateways\YocoGateway;
use App\Models\IntegrationSetting;
use Illuminate\Contracts\Container\Container;

/**
 * The gateways that can run Lumora subscriptions (Sprint 2 spec, D2), and
 * which of them HQ has enabled. PayFast is offered first. Sprint 6E adds Peach
 * (monthly, Lumora charges the stored card) and Yoco, Ozow and PayU (prepaid months).
 */
final class Gateways
{
    /** @var array<string, class-string<PaymentGateway>> */
    public const SUBSCRIPTION_GATEWAYS = [
        'payfast' => PayFastGateway::class,
        'paystack' => PaystackGateway::class,
        // Sprint 6E: Peach monthly card billing, and prepaid months by card or instant EFT.
        'peach' => PeachGateway::class,
        'yoco' => YocoGateway::class,
        'ozow' => OzowGateway::class,
        'payu' => PayUGateway::class,
    ];

    /** Months a prepaid gateway can sell at once. */
    public const PREPAID_MONTHS = [1, 3, 12];

    public function __construct(private readonly Container $container) {}

    public function get(string $key): PaymentGateway
    {
        $class = self::SUBSCRIPTION_GATEWAYS[$key] ?? throw new BillingException('That payment method is not available.', 'gateway_unavailable');

        return $this->container->make($class);
    }

    /**
     * Enabled gateways in offer order: PayFast, Paystack, Peach, then the prepaid ones.
     *
     * @return list<string>
     */
    public function available(): array
    {
        $enabled = IntegrationSetting::query()->whereIn('provider', array_keys(self::SUBSCRIPTION_GATEWAYS))->where('enabled', true)->pluck('provider')->all();

        return array_values(array_filter(array_keys(self::SUBSCRIPTION_GATEWAYS), fn (string $key): bool => in_array($key, $enabled, true)));
    }

    /**
     * How each enabled gateway bills (gateway, merchant or prepaid).
     *
     * @return array<string, string>
     */
    public function modes(): array
    {
        $out = [];
        foreach ($this->available() as $key) {
            $out[$key] = $this->get($key)->billing();
        }

        return $out;
    }
}
