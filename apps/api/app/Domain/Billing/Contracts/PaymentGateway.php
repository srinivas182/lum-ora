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
 * A payment gateway that can run monthly subscriptions (PayFast, Paystack).
 * Credentials come from HQ → Integrations at call time.
 */
interface PaymentGateway
{
    public function key(): string;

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
