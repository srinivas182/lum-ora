<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateways;

use App\Domain\Billing\CheckoutRedirect;
use App\Domain\Billing\CheckoutRequest;
use App\Domain\Billing\Contracts\OneOffGateway;
use App\Domain\Billing\Contracts\PaymentGateway;
use App\Domain\Billing\GatewayEvent;
use App\Domain\Billing\InvalidWebhook;
use App\Domain\Billing\OneOffCheckout;
use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Integrations\Contracts\ConnectionTester;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Integrations\ProviderDefinition;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

/**
 * Paystack subscriptions (card, ZAR).
 *
 * - A Paystack plan per Lumora plan and price, created on first use and remembered.
 * - Checkout: transaction/initialize with the plan, so Paystack creates the
 *   subscription after the first card payment.
 * - Webhooks: HMAC-SHA512 of the raw body with the secret key (x-paystack-signature).
 * - Renewal amount changes: disable the old subscription and create one on the
 *   new plan with the saved card authorisation, starting at the next renewal.
 */
final class PaystackGateway implements ConnectionTester, OneOffGateway, PaymentGateway
{
    private const API = 'https://api.paystack.co';

    public function __construct(private readonly IntegrationManager $integrations, private readonly HttpFactory $http) {}

    public function key(): string
    {
        return 'paystack';
    }

    public function billing(): string
    {
        return self::RENEWS_AT_GATEWAY;
    }

    public function checkout(CheckoutRequest $request): CheckoutRedirect
    {
        if ($request->payer->email === null) {
            throw new RuntimeException('Paystack needs an email address for receipts. Add one in Account & security, or choose PayFast.');
        }

        $response = $this->client()->post(self::API.'/transaction/initialize', [
            'email' => $request->payer->email,
            'amount' => $request->amountCents,
            'currency' => 'ZAR',
            'plan' => $this->planCode($request->plan, $request->subscription->price_cents),
            'callback_url' => $request->returnUrl,
            'reference' => 'lum-sub-'.$request->subscription->id.'-'.now()->format('YmdHis'),
            'metadata' => ['subscription_id' => $request->subscription->id, 'cancel_action' => $request->cancelUrl],
        ])->throw();

        return new CheckoutRedirect((string) $response->json('data.authorization_url'));
    }

    public function oneOff(OneOffCheckout $checkout): CheckoutRedirect
    {
        if ($checkout->payer->email === null) {
            throw new RuntimeException('Paystack needs an email address for receipts. Add one in Account & security, or choose another way to pay.');
        }
        $response = $this->client()->post(self::API.'/transaction/initialize', [
            'email' => $checkout->payer->email, 'amount' => $checkout->amountCents, 'currency' => 'ZAR', 'callback_url' => $checkout->returnUrl,
            'reference' => $checkout->reference(), 'metadata' => ['topup_id' => $checkout->topupId, 'cancel_action' => $checkout->cancelUrl],
        ])->throw();

        return new CheckoutRedirect((string) $response->json('data.authorization_url'));
    }

    public function events(Request $request): array
    {
        $secret = (string) ($this->credentials()['secret_key'] ?? '');
        $expected = hash_hmac('sha512', $request->getContent(), $secret);
        if ($secret === '' || ! hash_equals($expected, (string) $request->header('x-paystack-signature'))) {
            throw new InvalidWebhook('Paystack signature mismatch.');
        }

        $event = (string) $request->input('event');
        $data = (array) $request->input('data', []);
        $topup = data_get($data, 'metadata.topup_id');
        if (is_numeric($topup)) { // Sprint 17B: a lesson wallet top-up
            return $event === 'charge.success'
                ? [new GatewayEvent(GatewayEvent::PAYMENT_SUCCEEDED, 'charge-'.data_get($data, 'id'), null, null, (string) data_get($data, 'reference'), (int) data_get($data, 'amount', 0), ['topup_id' => (int) $topup])]
                : [];
        }
        $subscriptionId = $this->ourSubscriptionId($data);
        $code = data_get($data, 'subscription_code') ?? data_get($data, 'subscription.subscription_code');

        return match ($event) {
            'charge.success' => [new GatewayEvent(
                GatewayEvent::PAYMENT_SUCCEEDED,
                'charge-'.data_get($data, 'id'),
                $subscriptionId,
                is_string($code) ? $code : null,
                (string) data_get($data, 'reference'),
                (int) data_get($data, 'amount', 0),
                ['authorization_code' => data_get($data, 'authorization.authorization_code'), 'customer_code' => data_get($data, 'customer.customer_code')],
            )],
            'subscription.create' => [new GatewayEvent(
                GatewayEvent::SUBSCRIPTION_LINKED,
                'sub-'.$code,
                $subscriptionId,
                is_string($code) ? $code : null,
                meta: ['email_token' => data_get($data, 'email_token'), 'customer_code' => data_get($data, 'customer.customer_code'), 'authorization_code' => data_get($data, 'authorization.authorization_code')],
            )],
            'invoice.payment_failed' => [new GatewayEvent(GatewayEvent::PAYMENT_FAILED, 'invoice-'.data_get($data, 'invoice_code', data_get($data, 'id')), $subscriptionId, is_string($code) ? $code : null)],
            'subscription.disable', 'subscription.not_renew' => [new GatewayEvent(GatewayEvent::SUBSCRIPTION_CANCELLED, $event.'-'.$code, $subscriptionId, is_string($code) ? $code : null)],
            default => [],
        };
    }

    public function cancel(Subscription $subscription): void
    {
        $this->client()->post(self::API.'/subscription/disable', [
            'code' => $subscription->gateway_reference,
            'token' => data_get($subscription->gateway_meta, 'email_token'),
        ])->throw();
    }

    public function refund(Payment $payment, int $amountCents, string $reason): string
    {
        $response = $this->client()->post(self::API.'/refund', [
            'transaction' => $payment->gateway_payment_id,
            'amount' => $amountCents,
            'merchant_note' => mb_substr($reason, 0, 255),
        ])->throw();

        return (string) $response->json('data.id', $payment->gateway_payment_id);
    }

    public function changePlan(Subscription $subscription, Plan $plan, int $amountCents): void
    {
        $customer = data_get($subscription->gateway_meta, 'customer_code');
        $authorization = data_get($subscription->gateway_meta, 'authorization_code');
        if (! is_string($customer) || ! is_string($authorization)) {
            throw new RuntimeException('Paystack subscription is missing its customer or card authorisation.');
        }

        $this->cancel($subscription);
        $response = $this->client()->post(self::API.'/subscription', [
            'customer' => $customer,
            'plan' => $this->planCode($plan, $amountCents),
            'authorization' => $authorization,
            'start_date' => $subscription->current_period_end?->toIso8601String(),
        ])->throw();

        $subscription->forceFill([
            'gateway_reference' => $response->json('data.subscription_code'),
            'gateway_meta' => array_merge((array) $subscription->gateway_meta, ['email_token' => $response->json('data.email_token')]),
        ])->save();
    }

    public function updateCardUrl(Subscription $subscription, string $returnUrl): string
    {
        $response = $this->client()->get(self::API.'/subscription/'.rawurlencode((string) $subscription->gateway_reference).'/manage/link')->throw();

        return (string) $response->json('data.link');
    }

    public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult
    {
        $secret = trim((string) ($credentials['secret_key'] ?? ''));
        if ($secret === '') {
            return ConnectionTestResult::fail('Missing settings: secret_key.');
        }

        try {
            $response = $this->http->withToken($secret)->acceptJson()->timeout(15)->get(self::API.'/balance');
        } catch (Throwable) {
            return ConnectionTestResult::fail('Could not reach Paystack.');
        }

        if ($response->failed()) {
            return ConnectionTestResult::fail('Paystack rejected the secret key (HTTP '.$response->status().').');
        }

        return ConnectionTestResult::ok('Connected to Paystack'.(str_starts_with($secret, 'sk_test_') ? ' (test keys)' : ' (live keys)').'.');
    }

    /** Paystack plan code for a Lumora plan at a price (created once, then remembered). */
    private function planCode(Plan $plan, int $amountCents): string
    {
        return Cache::rememberForever("paystack-plan:{$plan->key}:{$amountCents}", function () use ($plan, $amountCents): string {
            $response = $this->client()->post(self::API.'/plan', [
                'name' => "Lumora {$plan->name} R".number_format($amountCents / 100, 2, '.', ''),
                'interval' => 'monthly',
                'amount' => $amountCents,
                'currency' => 'ZAR',
                'send_invoices' => false,
                'send_sms' => false,
            ])->throw();

            return (string) $response->json('data.plan_code');
        });
    }

    /** @param  array<string, mixed>  $data */
    private function ourSubscriptionId(array $data): ?int
    {
        $id = data_get($data, 'metadata.subscription_id');
        if (is_numeric($id)) {
            return (int) $id;
        }

        // Renewals and subscription events carry the Paystack subscription code instead.
        $code = data_get($data, 'subscription_code') ?? data_get($data, 'subscription.subscription_code');
        if (is_string($code)) {
            return Subscription::query()->where('gateway', 'paystack')->where('gateway_reference', $code)->value('id');
        }

        return null;
    }

    private function client(): PendingRequest
    {
        return $this->http->withToken((string) ($this->credentials()['secret_key'] ?? ''))->acceptJson()->asJson()->timeout(20)->connectTimeout(5);
    }

    /** @return array<string, mixed> */
    private function credentials(): array
    {
        return $this->integrations->credentials('paystack');
    }
}
