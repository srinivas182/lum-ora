<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateways;

use App\Domain\Billing\CheckoutRedirect;
use App\Domain\Billing\CheckoutRequest;
use App\Domain\Billing\Contracts\PaymentGateway;
use App\Domain\Billing\GatewayEvent;
use App\Domain\Billing\InvalidWebhook;
use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Integrations\Contracts\ConnectionTester;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Integrations\ProviderDefinition;
use App\Models\IntegrationSetting;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

/**
 * PayFast recurring billing (South Africa's most-used gateway).
 *
 * - Checkout: a signed form POSTed to PayFast's hosted page with
 *   subscription_type=1 (monthly, until cancelled). A passphrase is required.
 * - ITN webhook: four checks before anything is trusted — signature,
 *   source host (PayFast's own servers), amount, and confirmation back to
 *   PayFast's validate endpoint.
 * - API (cancel, update amount, refund, ping): signed headers on api.payfast.co.za;
 *   sandbox calls add ?testing=true.
 */
final class PayFastGateway implements ConnectionTester, PaymentGateway
{
    /** Checkout fields in PayFast's documented order (the signature depends on it). */
    private const FIELD_ORDER = [
        'merchant_id', 'merchant_key', 'return_url', 'cancel_url', 'notify_url',
        'name_first', 'name_last', 'email_address', 'cell_number',
        'm_payment_id', 'amount', 'item_name', 'item_description',
        'custom_int1', 'custom_int2', 'custom_int3', 'custom_int4', 'custom_int5',
        'custom_str1', 'custom_str2', 'custom_str3', 'custom_str4', 'custom_str5',
        'email_confirmation', 'confirmation_address', 'payment_method',
        'subscription_type', 'billing_date', 'recurring_amount', 'frequency', 'cycles',
        'subscription_notify_email', 'subscription_notify_webhook', 'subscription_notify_buyer',
    ];

    /** PayFast's ITN servers (checked by DNS so PayFast can change IPs). */
    public const ITN_HOSTS = ['www.payfast.co.za', 'sandbox.payfast.co.za', 'w1w.payfast.co.za', 'w2w.payfast.co.za'];

    /** Monthly in PayFast's frequency codes. */
    private const MONTHLY = 3;

    public function __construct(private readonly IntegrationManager $integrations, private readonly HttpFactory $http) {}

    public function key(): string
    {
        return 'payfast';
    }

    public function billing(): string
    {
        return self::RENEWS_AT_GATEWAY;
    }

    public function checkout(CheckoutRequest $request): CheckoutRedirect
    {
        $c = $this->credentials();
        if (($c['passphrase'] ?? '') === '') {
            throw new RuntimeException('PayFast needs a passphrase for subscriptions. Add it in HQ → Integrations.');
        }

        [$first, $last] = array_pad(explode(' ', trim($request->payer->name), 2), 2, '');
        $amount = number_format($request->amountCents / 100, 2, '.', '');

        $fields = array_filter([
            'merchant_id' => $c['merchant_id'],
            'merchant_key' => $c['merchant_key'],
            'return_url' => $request->returnUrl,
            'cancel_url' => $request->cancelUrl,
            'notify_url' => $request->notifyUrl,
            'name_first' => mb_substr($first, 0, 100),
            'name_last' => mb_substr($last, 0, 100),
            'email_address' => (string) $request->payer->email,
            'm_payment_id' => 'sub-'.$request->subscription->id,
            'amount' => $amount,
            'item_name' => $request->itemName(),
            'custom_int1' => (string) $request->subscription->id,
            'subscription_type' => '1',
            'billing_date' => now()->toDateString(),
            'recurring_amount' => number_format($request->subscription->price_cents / 100, 2, '.', ''),
            'frequency' => (string) self::MONTHLY,
            'cycles' => '0',
        ], fn (string $v): bool => $v !== '');

        $fields['signature'] = self::checkoutSignature($fields, (string) $c['passphrase']);

        return new CheckoutRedirect($this->siteUrl('/eng/process'), 'POST', $fields);
    }

    public function events(Request $request): array
    {
        $c = $this->credentials();
        /** @var array<string, string> $data */
        $data = array_map('strval', $request->post());

        // 1. Signature over the posted fields, in the order received.
        $signature = $data['signature'] ?? '';
        unset($data['signature']);
        if (! hash_equals(self::itnSignature($data, (string) ($c['passphrase'] ?? '')), $signature)) {
            throw new InvalidWebhook('PayFast ITN signature mismatch.');
        }

        // 2. Source: one of PayFast's servers.
        if (config('lumora.payfast_verify_source') && ! $this->fromPayFast((string) $request->ip())) {
            throw new InvalidWebhook('PayFast ITN from an unknown host.');
        }

        // 3. Amount: checked by BillingService against what the subscription should pay.
        // 4. Server confirmation.
        $confirm = $this->http->asForm()->timeout(15)->post($this->siteUrl('/eng/query/validate'), $data);
        if (trim($confirm->body()) !== 'VALID') {
            throw new InvalidWebhook('PayFast did not confirm the ITN.');
        }

        $subscriptionId = isset($data['custom_int1']) ? (int) $data['custom_int1'] : null;
        $status = $data['payment_status'] ?? '';
        $token = $data['token'] ?? null;
        $paymentId = $data['pf_payment_id'] ?? null;

        return match ($status) {
            'COMPLETE' => [
                new GatewayEvent(GatewayEvent::SUBSCRIPTION_LINKED, 'link-'.($token ?? $paymentId), $subscriptionId, $token, meta: ['token' => $token]),
                new GatewayEvent(GatewayEvent::PAYMENT_SUCCEEDED, 'pay-'.$paymentId, $subscriptionId, $token, $paymentId, self::cents($data['amount_gross'] ?? '0')),
            ],
            'FAILED' => [new GatewayEvent(GatewayEvent::PAYMENT_FAILED, 'fail-'.($paymentId ?? $token), $subscriptionId, $token, $paymentId)],
            'CANCELLED' => [new GatewayEvent(GatewayEvent::SUBSCRIPTION_CANCELLED, 'cancel-'.$token, $subscriptionId, $token)],
            default => [],
        };
    }

    public function cancel(Subscription $subscription): void
    {
        $this->api('PUT', "/subscriptions/{$subscription->gateway_reference}/cancel")->throw();
    }

    public function refund(Payment $payment, int $amountCents, string $reason): string
    {
        $response = $this->api('POST', "/refunds/{$payment->gateway_payment_id}", [
            'amount' => $amountCents,
            'reason' => mb_substr($reason, 0, 255),
            'notify_buyer' => 1,
        ])->throw();

        return (string) ($response->json('data.response.refund_id') ?? $response->json('data.response') ?? $payment->gateway_payment_id);
    }

    public function changePlan(Subscription $subscription, Plan $plan, int $amountCents): void
    {
        $this->api('PATCH', "/subscriptions/{$subscription->gateway_reference}/update", ['amount' => $amountCents])->throw();
    }

    public function updateCardUrl(Subscription $subscription, string $returnUrl): string
    {
        return $this->siteUrl('/eng/recurring/update/'.rawurlencode((string) $subscription->gateway_reference)).'?return='.rawurlencode($returnUrl);
    }

    public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult
    {
        foreach (['merchant_id', 'merchant_key', 'passphrase'] as $key) {
            if (trim((string) ($credentials[$key] ?? '')) === '') {
                return ConnectionTestResult::fail("Missing settings: {$key}. A passphrase is required for subscriptions.");
            }
        }

        try {
            $response = $this->api('GET', '/ping', [], $credentials);
        } catch (Throwable) {
            return ConnectionTestResult::fail('Could not reach PayFast.');
        }

        return $response->successful()
            ? ConnectionTestResult::ok('Connected to PayFast'.($this->sandbox() ? ' sandbox' : '').'.')
            : ConnectionTestResult::fail('PayFast rejected the merchant ID or passphrase (HTTP '.$response->status().').');
    }

    /**
     * Checkout signature: fields in PayFast's order, URL-encoded, then the passphrase.
     *
     * @param  array<string, string>  $fields
     */
    public static function checkoutSignature(array $fields, string $passphrase): string
    {
        $ordered = [];
        foreach (self::FIELD_ORDER as $name) {
            if (isset($fields[$name]) && $fields[$name] !== '') {
                $ordered[$name] = $fields[$name];
            }
        }

        return md5(self::encode($ordered, $passphrase));
    }

    /**
     * ITN signature: posted fields in the order received (minus "signature"), then the passphrase.
     *
     * @param  array<string, string>  $fields
     */
    public static function itnSignature(array $fields, string $passphrase): string
    {
        return md5(self::encode(array_filter($fields, fn (string $v): bool => $v !== ''), $passphrase));
    }

    /**
     * API signature: headers and body sorted by name, with the passphrase included, URL-encoded.
     *
     * @param  array<string, scalar>  $values
     */
    public static function apiSignature(array $values, string $passphrase): string
    {
        $values['passphrase'] = $passphrase;
        ksort($values);

        return md5(http_build_query(array_map(fn ($v): string => (string) $v, $values), '', '&', PHP_QUERY_RFC1738));
    }

    /** @param  array<string, string>  $fields */
    private static function encode(array $fields, string $passphrase): string
    {
        $pairs = [];
        foreach ($fields as $name => $value) {
            $pairs[] = $name.'='.urlencode(trim($value));
        }
        if ($passphrase !== '') {
            $pairs[] = 'passphrase='.urlencode(trim($passphrase));
        }

        return implode('&', $pairs);
    }

    /**
     * @param  array<string, scalar>  $body
     * @param  array<string, mixed>|null  $credentials
     */
    private function api(string $method, string $path, array $body = [], ?array $credentials = null): Response
    {
        $c = $credentials ?? $this->credentials();
        $headers = [
            'merchant-id' => (string) $c['merchant_id'],
            'version' => 'v1',
            'timestamp' => now()->format('Y-m-d\TH:i:sP'),
        ];
        $headers['signature'] = self::apiSignature($headers + $body, (string) ($c['passphrase'] ?? ''));

        $url = 'https://api.payfast.co.za'.$path.($this->sandbox() ? '?testing=true' : '');
        $request = $this->client()->withHeaders($headers);

        return match ($method) {
            'GET' => $request->get($url),
            'PUT' => $request->put($url, $body),
            'PATCH' => $request->patch($url, $body),
            default => $request->post($url, $body),
        };
    }

    private function client(): PendingRequest
    {
        return $this->http->acceptJson()->asJson()->timeout(20)->connectTimeout(5);
    }

    private function fromPayFast(string $ip): bool
    {
        foreach (self::ITN_HOSTS as $host) {
            $ips = gethostbynamel($host);
            if ($ips !== false && in_array($ip, $ips, true)) {
                return true;
            }
        }

        return false;
    }

    private function sandbox(): bool
    {
        return IntegrationSetting::query()->where('provider', 'payfast')->value('mode') !== 'live';
    }

    private function siteUrl(string $path): string
    {
        return ($this->sandbox() ? 'https://sandbox.payfast.co.za' : 'https://www.payfast.co.za').$path;
    }

    /** @return array<string, mixed> */
    private function credentials(): array
    {
        return $this->integrations->credentials('payfast');
    }

    private static function cents(string $rands): int
    {
        return (int) round(((float) $rands) * 100);
    }
}
