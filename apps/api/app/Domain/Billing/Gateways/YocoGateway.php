<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateways;

use App\Domain\Billing\BillingException;
use App\Domain\Billing\CheckoutRedirect;
use App\Domain\Billing\CheckoutRequest;
use App\Domain\Billing\Contracts\OneOffGateway;
use App\Domain\Billing\GatewayEvent;
use App\Domain\Billing\InvalidWebhook;
use App\Domain\Billing\OneOffCheckout;
use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Integrations\Contracts\ConnectionTester;
use App\Domain\Integrations\ProviderDefinition;
use App\Models\IntegrationSetting;
use App\Models\Payment;
use Illuminate\Http\Request;
use Throwable;

/**
 * Yoco Checkout API (card, prepaid months, Sprint 6E).
 *
 * - Checkout: POST /api/checkouts with the amount in cents and our
 *   subscription in metadata; the parent pays on Yoco's hosted page.
 * - Webhooks: Standard Webhooks (webhook-id, webhook-timestamp,
 *   webhook-signature = v1,base64(HMAC-SHA256(id.timestamp.body))) with the
 *   whsec_ secret, accepted within 3 minutes. "Test connection" registers the
 *   webhook and stores its secret, so HQ never copies it by hand.
 * - Refunds: full refunds only (Yoco does not take partial refunds).
 */
final class YocoGateway extends PrepaidGateway implements ConnectionTester, OneOffGateway
{
    private const API = 'https://payments.yoco.com/api';

    public function key(): string
    {
        return 'yoco';
    }

    public function checkout(CheckoutRequest $request): CheckoutRedirect
    {
        $response = $this->http->withToken($this->credentials()['secret_key'] ?? '')->acceptJson()->asJson()->timeout(20)
            ->withHeaders(['Idempotency-Key' => 'lum-sub-'.$request->subscription->id])
            ->post(self::API.'/checkouts', [
                'amount' => $request->amountCents,
                'currency' => 'ZAR',
                'successUrl' => $request->returnUrl,
                'cancelUrl' => $request->cancelUrl,
                'failureUrl' => $request->cancelUrl,
                'metadata' => ['subscription_id' => (string) $request->subscription->id, 'months' => (string) $request->months, 'description' => $request->itemName()],
            ])->throw();

        return new CheckoutRedirect((string) $response->json('redirectUrl'));
    }

    public function oneOff(OneOffCheckout $checkout): CheckoutRedirect
    {
        $response = $this->http->withToken($this->credentials()['secret_key'] ?? '')->acceptJson()->asJson()->timeout(20)
            ->withHeaders(['Idempotency-Key' => 'lum-top-'.$checkout->topupId])
            ->post(self::API.'/checkouts', [
                'amount' => $checkout->amountCents, 'currency' => 'ZAR',
                'successUrl' => $checkout->returnUrl, 'cancelUrl' => $checkout->cancelUrl, 'failureUrl' => $checkout->cancelUrl,
                'metadata' => ['topup_id' => (string) $checkout->topupId, 'description' => $checkout->description],
            ])->throw();

        return new CheckoutRedirect((string) $response->json('redirectUrl'));
    }

    public function events(Request $request): array
    {
        $this->verify($request);
        $type = (string) $request->input('type');
        $payload = (array) $request->input('payload', []);
        $subscription = data_get($payload, 'metadata.subscription_id');
        $checkout = (string) data_get($payload, 'metadata.checkoutId', data_get($payload, 'id', ''));
        $topup = data_get($payload, 'metadata.topup_id');
        if (is_numeric($topup)) { // Sprint 17B: a lesson wallet top-up
            return $type === 'payment.succeeded'
                ? [new GatewayEvent(GatewayEvent::PAYMENT_SUCCEEDED, 'yoco-'.$request->input('id'), null, null, (string) data_get($payload, 'id'), (int) data_get($payload, 'amount', 0), ['topup_id' => (int) $topup])]
                : ($type === 'payment.failed' ? [new GatewayEvent(GatewayEvent::PAYMENT_FAILED, 'yoco-'.$request->input('id'), null, meta: ['topup_id' => (int) $topup])] : []);
        }

        return match ($type) {
            'payment.succeeded' => [new GatewayEvent(GatewayEvent::PAYMENT_SUCCEEDED, 'yoco-'.$request->input('id'), is_numeric($subscription) ? (int) $subscription : null,
                null, $checkout, (int) data_get($payload, 'amount', 0), ['checkout_id' => $checkout, 'yoco_payment_id' => data_get($payload, 'id')])],
            'payment.failed' => [new GatewayEvent(GatewayEvent::PAYMENT_FAILED, 'yoco-'.$request->input('id'), is_numeric($subscription) ? (int) $subscription : null)],
            default => [],
        };
    }

    public function refund(Payment $payment, int $amountCents, string $reason): string
    {
        if ($amountCents < $payment->amount_cents - $payment->refunded_cents) {
            throw new BillingException('Yoco refunds the whole payment only. Refund the full amount, or settle the difference another way.', 'partial_refund_unsupported');
        }
        $response = $this->http->withToken($this->credentials()['secret_key'] ?? '')->acceptJson()->asJson()->timeout(20)
            ->withHeaders(['Idempotency-Key' => 'lum-refund-'.$payment->id])
            ->post(self::API.'/checkouts/'.rawurlencode((string) $payment->gateway_payment_id).'/refund', ['reason' => mb_substr($reason, 0, 120)])->throw();

        return (string) ($response->json('refundId') ?? $response->json('id') ?? $payment->gateway_payment_id);
    }

    public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult
    {
        $secret = trim((string) ($credentials['secret_key'] ?? ''));
        if ($secret === '') {
            return ConnectionTestResult::fail('Missing settings: secret_key.');
        }
        try {
            $list = $this->http->withToken($secret)->acceptJson()->timeout(15)->get(self::API.'/webhooks');
            if (in_array($list->status(), [401, 403], true)) {
                return ConnectionTestResult::fail('Yoco rejected the secret key.');
            }
            if (trim((string) ($credentials['webhook_secret'] ?? '')) === '') {
                $hook = $this->http->withToken($secret)->acceptJson()->asJson()->timeout(15)->post(self::API.'/webhooks', ['name' => 'lumora', 'url' => url('/api/v1/webhooks/yoco')]);
                $whsec = (string) $hook->json('secret');
                if ($hook->failed() || $whsec === '') {
                    return ConnectionTestResult::fail('Yoco accepted the key but did not register the payment webhook (HTTP '.$hook->status().').');
                }
                $setting = IntegrationSetting::query()->where('provider', 'yoco')->first();
                if ($setting !== null) {
                    $setting->forceFill(['credentials' => array_merge((array) $setting->credentials, ['webhook_secret' => $whsec])])->save();
                }

                return ConnectionTestResult::ok('Connected to Yoco'.(str_starts_with($secret, 'sk_test_') ? ' (test keys)' : '').' and registered the payment webhook.');
            }
        } catch (Throwable) {
            return ConnectionTestResult::fail('Could not reach Yoco.');
        }

        return ConnectionTestResult::ok('Connected to Yoco'.(str_starts_with($secret, 'sk_test_') ? ' (test keys)' : '').'.');
    }

    /** Standard Webhooks verification. */
    private function verify(Request $request): void
    {
        $secret = (string) ($this->credentials()['webhook_secret'] ?? '');
        $id = (string) $request->header('webhook-id');
        $timestamp = (string) $request->header('webhook-timestamp');
        if ($secret === '' || $id === '' || ! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 180) {
            throw new InvalidWebhook('Yoco webhook missing headers, secret or too old.');
        }
        $key = base64_decode(str_starts_with($secret, 'whsec_') ? substr($secret, 6) : $secret, true);
        $expected = base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.".$request->getContent(), (string) $key, true));
        foreach (explode(' ', (string) $request->header('webhook-signature')) as $candidate) {
            [, $signature] = array_pad(explode(',', $candidate, 2), 2, '');
            if ($signature !== '' && hash_equals($expected, $signature)) {
                return;
            }
        }
        throw new InvalidWebhook('Yoco signature mismatch.');
    }
}
