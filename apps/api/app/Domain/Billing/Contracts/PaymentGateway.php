<?php

declare(strict_types=1);

namespace App\Domain\Billing\Contracts;

use App\Domain\Billing\CheckoutRedirect;
use App\Domain\Billing\CheckoutRequest;
use App\Domain\Billing\GatewayEvent;
use App\Domain\Billing\InvalidWebhook;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Http\Request;

/**
 * A payment gateway for Lumora plans: monthly subscriptions (PayFast, Paystack,
 * Peach) or prepaid months (Yoco, Ozow, PayU, Sprint 6E).
 * Credentials come from HQ → Integrations at call time.
 */
interface PaymentGateway
{
    /** The gateway runs monthly renewals itself (PayFast, Paystack). */
    public const RENEWS_AT_GATEWAY = 'gateway';

    /** Lumora charges a card the gateway stored, each month (Peach). */
    public const RENEWS_BY_LUMORA = 'merchant';

    /** Paid once for a number of months, no stored card, no renewal (Yoco, Ozow, PayU). */
    public const PREPAID = 'prepaid';

    public function key(): string;

    /** How renewals work: one of the constants above (Sprint 6E). */
    public function billing(): string;

    /** Where to send the parent to pay the first month and authorise renewals. */
    public function checkout(CheckoutRequest $request): CheckoutRedirect;

    /**
     * Verifies a webhook (signature, source, amount) and translates it.
     *
     * @return list<GatewayEvent>
     *
     * @throws InvalidWebhook
     */
    public function events(Request $request): array;

    /** Stops future renewals at the gateway. */
    public function cancel(Subscription $subscription): void;

    /** Refunds part or all of a payment; returns the gateway's refund reference. */
    public function refund(Payment $payment, int $amountCents, string $reason): string;

    /** Moves future renewals to another plan's price (downgrades, price changes). */
    public function changePlan(Subscription $subscription, Plan $plan, int $amountCents): void;

    /** The gateway's own page where the parent replaces the card used for renewals. */
    public function updateCardUrl(Subscription $subscription, string $returnUrl): string;
}
