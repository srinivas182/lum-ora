<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateways;

use App\Domain\Billing\CheckoutRedirect;
use App\Domain\Billing\CheckoutRequest;
use App\Domain\Billing\Contracts\PaymentGateway;
use App\Domain\Billing\GatewayEvent;
use App\Domain\Billing\InvalidWebhook;
use App\Domain\Billing\PlanService;
use App\Domain\Integrations\IntegrationManager;
use App\Models\IntegrationSetting;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Peach Payments monthly card billing (Sprint 6E), card-on-file.
 *
 * - First month: a COPYandPAY checkout (3-D Secure) with createRegistration
 *   and standingInstruction INITIAL / RECURRING / CIT. The card form is Peach's
 *   widget on a Lumora page; Lumora never sees card numbers.
 * - The result is read on the server (GET /v1/checkouts/{id}/payment), never
 *   taken from the browser.
 * - Renewals: Lumora charges the stored registration each month
 *   (standingInstruction REPEATED / RECURRING / MIT) from a daily job.
 * - New card: the parent pays the next month now on a new checkout; the new
 *   registration replaces the old one.
 * - Refunds: paymentType RF against the payment.
 */
final class PeachGateway implements PaymentGateway
{
    /** Successful result codes (Peach/OPP "successfully processed" groups). */
    public const SUCCESS = '/^(000\.000\.|000\.100\.1|000\.[36])/';

    /** Pending or in review: wait for a later status check. */
    public const PENDING = '/^(000\.200|800\.400\.5|100\.400\.500|000\.400\.0[^3]|000\.400\.100)/';

    public function __construct(private readonly IntegrationManager $integrations, private readonly HttpFactory $http, private readonly PlanService $plans) {}

    public function key(): string
    {
        return 'peach';
    }

    public function billing(): string
    {
        return self::RENEWS_BY_LUMORA;
    }

    public function checkout(CheckoutRequest $request): CheckoutRedirect
    {
        $id = $this->prepare($request->subscription, $request->amountCents, (string) $request->payer->email, $request->returnUrl);

        return new CheckoutRedirect(url('/pay/peach/'.$id));
    }

    /**
     * Prepares a COPYandPAY checkout and remembers where to send the parent after it.
     */
    public function prepare(Subscription $subscription, int $amountCents, string $email, string $returnUrl): string
    {
        $c = $this->credentials();
        $response = $this->http->withToken($c['access_token'] ?? '')->asForm()->acceptJson()->timeout(20)->post($this->base().'/v1/checkouts', array_filter([
            'entityId' => $c['entity_id'] ?? '',
            'amount' => number_format($amountCents / 100, 2, '.', ''),
            'currency' => 'ZAR',
            'paymentType' => 'DB',
            'merchantTransactionId' => 'lum-sub-'.$subscription->id.'-'.now()->format('YmdHis'),
            'createRegistration' => 'true',
            'standingInstruction.mode' => 'INITIAL',
            'standingInstruction.type' => 'RECURRING',
            'standingInstruction.source' => 'CIT',
            'standingInstruction.recurringType' => 'SUBSCRIPTION',
            'standingInstruction.frequency' => '0030',
            'customer.email' => $email !== '' ? $email : null,
        ]));
        $id = (string) $response->json('id');
        if ($response->failed() || $id === '') {
            throw new RuntimeException('Peach did not start the checkout: '.$response->json('result.description', 'HTTP '.$response->status()));
        }
        $subscription->forceFill(['gateway_meta' => array_merge((array) $subscription->gateway_meta, ['peach_checkout' => $id, 'peach_return' => $returnUrl])])->save();

        return $id;
    }

    /** The Peach widget script for a checkout (used by the Lumora payment page). */
    public function widgetUrl(string $checkoutId): string
    {
        return $this->base().'/v1/paymentWidgets.js?checkoutId='.rawurlencode($checkoutId);
    }

    /** Peach doesn't post to Lumora: results are read with confirm(). */
    public function events(Request $request): array
    {
        throw new InvalidWebhook('Peach results are read from Peach, not received.');
    }

    /**
     * Reads a checkout's result from Peach on the server.
     *
     * @return list<GatewayEvent>
     */
    public function confirm(Subscription $subscription, string $checkoutId): array
    {
        $response = $this->http->withToken($this->credentials()['access_token'] ?? '')->acceptJson()->timeout(20)
            ->get($this->base().'/v1/checkouts/'.rawurlencode($checkoutId).'/payment', ['entityId' => $this->credentials()['entity_id'] ?? '']);
        $code = (string) $response->json('result.code');
        $paymentId = (string) $response->json('id');
        if (preg_match(self::SUCCESS, $code) === 1 && $paymentId !== '') {
            $registration = $response->json('registrationId');

            return [new GatewayEvent(GatewayEvent::PAYMENT_SUCCEEDED, 'peach-'.$paymentId, $subscription->id, is_string($registration) ? $registration : null, $paymentId,
                (int) round(((float) $response->json('amount', 0)) * 100), ['registration_id' => is_string($registration) ? $registration : null, 'card_last4' => $response->json('card.last4Digits')])];
        }
        if (preg_match(self::PENDING, $code) === 1 || $code === '') {
            return [];
        }

        return [new GatewayEvent(GatewayEvent::PAYMENT_FAILED, 'peach-checkout-'.$checkoutId, $subscription->id)];
    }

    /** Charges the stored card for a renewal (merchant-initiated). */
    public function charge(Subscription $subscription, int $amountCents): GatewayEvent
    {
        $c = $this->credentials();
        $registration = (string) data_get($subscription->gateway_meta, 'registration_id', $subscription->gateway_reference);
        if ($registration === '') {
            return new GatewayEvent(GatewayEvent::PAYMENT_FAILED, 'peach-noreg-'.$subscription->id.'-'.now()->toDateString(), $subscription->id);
        }
        $reference = 'lum-sub-'.$subscription->id.'-'.$subscription->current_period_end?->format('Ymd');
        $response = $this->http->withToken($c['access_token'] ?? '')->asForm()->acceptJson()->timeout(30)
            ->post($this->base().'/v1/registrations/'.rawurlencode($registration).'/payments', [
                'entityId' => ($c['recurring_entity_id'] ?? '') !== '' ? $c['recurring_entity_id'] : ($c['entity_id'] ?? ''),
                'amount' => number_format($amountCents / 100, 2, '.', ''),
                'currency' => 'ZAR',
                'paymentType' => 'DB',
                'merchantTransactionId' => $reference,
                'standingInstruction.mode' => 'REPEATED',
                'standingInstruction.type' => 'RECURRING',
                'standingInstruction.source' => 'MIT',
                'standingInstruction.recurringType' => 'SUBSCRIPTION',
            ]);
        $code = (string) $response->json('result.code');
        $paymentId = (string) $response->json('id');

        return preg_match(self::SUCCESS, $code) === 1 && $paymentId !== ''
            ? new GatewayEvent(GatewayEvent::PAYMENT_SUCCEEDED, 'peach-'.$paymentId, $subscription->id, $registration, $paymentId, (int) round(((float) $response->json('amount', 0)) * 100))
            : new GatewayEvent(GatewayEvent::PAYMENT_FAILED, 'peach-renewal-'.$reference.'-'.now()->toDateString(), $subscription->id, meta: ['peach_code' => $code]);
    }

    public function cancel(Subscription $subscription): void
    {
        // Lumora stops charging; Peach holds no schedule.
    }

    public function changePlan(Subscription $subscription, Plan $plan, int $amountCents): void
    {
        // Renewals are charged at the price Lumora asks for at the time.
    }

    public function updateCardUrl(Subscription $subscription, string $returnUrl): string
    {
        $id = $this->prepare($subscription, $this->plans->renewalPrice($subscription), (string) $subscription->payer?->email, $returnUrl);

        return url('/pay/peach/'.$id);
    }

    public function refund(Payment $payment, int $amountCents, string $reason): string
    {
        $c = $this->credentials();
        $response = $this->http->withToken($c['access_token'] ?? '')->asForm()->acceptJson()->timeout(20)->post($this->base().'/v1/payments/'.rawurlencode((string) $payment->gateway_payment_id), [
            'entityId' => $c['entity_id'] ?? '',
            'amount' => number_format($amountCents / 100, 2, '.', ''),
            'currency' => 'ZAR',
            'paymentType' => 'RF',
        ]);
        if (preg_match(self::SUCCESS, (string) $response->json('result.code')) !== 1) {
            throw new RuntimeException('Peach refused the refund: '.$response->json('result.description', 'HTTP '.$response->status()));
        }

        return (string) $response->json('id');
    }

    private function base(): string
    {
        return IntegrationSetting::query()->where('provider', 'peach')->value('mode') === 'live' ? 'https://card.peachpayments.com' : 'https://sandbox-card.peachpayments.com';
    }

    /** @return array<string, string> */
    private function credentials(): array
    {
        return array_map(fn ($v): string => trim((string) $v), $this->integrations->credentials('peach'));
    }
}
