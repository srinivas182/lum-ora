<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateways;

use App\Domain\Billing\CheckoutRedirect;
use App\Domain\Billing\CheckoutRequest;
use App\Domain\Billing\GatewayEvent;
use App\Domain\Billing\InvalidWebhook;
use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Integrations\Contracts\ConnectionTester;
use App\Domain\Integrations\ProviderDefinition;
use App\Models\Payment;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

/**
 * PayU South Africa Redirect Payment Page (card and EFT, prepaid months, Sprint 6E).
 *
 * - SOAP API (ONE_ZERO) with a WS-Security username token: setTransaction
 *   returns a PayU reference, the parent pays at rpp.do?PayUReference=…
 * - Notifications (IPN, XML) are only a prompt: every result is confirmed
 *   with getTransaction (state, amount, merchant reference) on the server.
 * - Refunds: doTransaction CREDIT against the PayU reference.
 */
final class PayUGateway extends PrepaidGateway implements ConnectionTester
{
    public function key(): string
    {
        return 'payu';
    }

    public function checkout(CheckoutRequest $request): CheckoutRedirect
    {
        $c = $this->credentials();
        [$first, $last] = array_pad(explode(' ', trim($request->payer->name), 2), 2, '');
        $xml = $this->call('setTransaction', '<Api>ONE_ZERO</Api><Safekey>'.$this->x($c['safekey'] ?? '').'</Safekey><TransactionType>PAYMENT</TransactionType>'
            .'<AdditionalInformation><merchantReference>'.$this->x($this->reference($request->subscription)).'</merchantReference>'
            .'<returnUrl>'.$this->x($request->returnUrl).'</returnUrl><cancelUrl>'.$this->x($request->cancelUrl).'</cancelUrl><notificationUrl>'.$this->x($request->notifyUrl).'</notificationUrl>'
            .'<supportedPaymentMethods>CREDITCARD,EFT_PRO</supportedPaymentMethods><redirectChannel>responsive</redirectChannel><demoMode>false</demoMode></AdditionalInformation>'
            .'<Customer><email>'.$this->x((string) $request->payer->email).'</email><firstName>'.$this->x($first).'</firstName><lastName>'.$this->x($last).'</lastName><merchantUserId>'.$request->payer->id.'</merchantUserId></Customer>'
            .'<Basket><description>'.$this->x($request->itemName()).'</description><amountInCents>'.$request->amountCents.'</amountInCents><currencyCode>ZAR</currencyCode></Basket>');
        $reference = self::tag($xml, 'payUReference');
        if (self::tag($xml, 'successful') !== 'true' || $reference === null) {
            throw new RuntimeException('PayU did not start the payment: '.(self::tag($xml, 'displayMessage') ?? 'no reference'));
        }

        return new CheckoutRedirect($this->host().'/rpp.do?PayUReference='.rawurlencode($reference));
    }

    public function events(Request $request): array
    {
        $body = $request->getContent();
        $reference = self::tag($body, 'PayUReference') ?? self::tag($body, 'payUReference') ?? (is_string($request->input('PayUReference')) ? $request->input('PayUReference') : null);
        if ($reference === null || preg_match('/^[A-Za-z0-9-]{6,40}$/', $reference) !== 1) {
            throw new InvalidWebhook('PayU notice without a reference.');
        }
        // Never trust the notice itself: ask PayU.
        try {
            $xml = $this->call('getTransaction', '<Api>ONE_ZERO</Api><Safekey>'.$this->x($this->credentials()['safekey'] ?? '').'</Safekey><AdditionalInformation><payUReference>'.$this->x($reference).'</payUReference></AdditionalInformation>');
        } catch (Throwable) {
            throw new InvalidWebhook('PayU could not confirm the transaction.');
        }
        $merchantReference = (string) self::tag($xml, 'merchantReference');
        $subscription = $this->subscriptionFromReference($merchantReference);
        $state = (string) self::tag($xml, 'transactionState');

        return match ($state) {
            'SUCCESSFUL' => [new GatewayEvent(GatewayEvent::PAYMENT_SUCCEEDED, 'payu-'.$reference, $subscription, null, $reference, (int) self::tag($xml, 'amountInCents'), ['payu_reference' => $reference, 'merchant_reference' => $merchantReference])],
            'FAILURE', 'FAILED', 'EXPIRED', 'TIMEOUT' => [new GatewayEvent(GatewayEvent::PAYMENT_FAILED, 'payu-'.$reference.'-'.$state, $subscription)],
            default => [],
        };
    }

    public function refund(Payment $payment, int $amountCents, string $reason): string
    {
        $xml = $this->call('doTransaction', '<Api>ONE_ZERO</Api><Safekey>'.$this->x($this->credentials()['safekey'] ?? '').'</Safekey><TransactionType>CREDIT</TransactionType>'
            .'<AdditionalInformation><merchantReference>'.$this->x('lum-refund-'.$payment->id.'-'.now()->format('YmdHis')).'</merchantReference><payUReference>'.$this->x((string) $payment->gateway_payment_id).'</payUReference><notes>'.$this->x(mb_substr($reason, 0, 100)).'</notes></AdditionalInformation>'
            .'<Basket><description>Lumora refund</description><amountInCents>'.$amountCents.'</amountInCents><currencyCode>ZAR</currencyCode></Basket>');
        if (self::tag($xml, 'successful') !== 'true') {
            throw new RuntimeException('PayU refused the refund: '.(self::tag($xml, 'displayMessage') ?? 'unknown reason'));
        }

        return (string) (self::tag($xml, 'payUReference') ?? $payment->gateway_payment_id);
    }

    public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult
    {
        foreach (['safekey', 'username', 'password'] as $k) {
            if (trim((string) ($credentials[$k] ?? '')) === '') {
                return ConnectionTestResult::fail("Missing settings: {$k}.");
            }
        }
        try {
            $xml = $this->call('getTransaction', '<Api>ONE_ZERO</Api><Safekey>'.$this->x((string) $credentials['safekey']).'</Safekey><AdditionalInformation><merchantReference>lumora-connection-test</merchantReference></AdditionalInformation>', $credentials);
        } catch (Throwable $e) {
            return ConnectionTestResult::fail(str_contains($e->getMessage(), '401') || str_contains($e->getMessage(), 'Security') ? 'PayU rejected the SOAP username or password.' : 'Could not reach PayU.');
        }
        $message = (string) (self::tag($xml, 'displayMessage') ?? self::tag($xml, 'resultMessage') ?? '');

        return stripos($message, 'safekey') !== false
            ? ConnectionTestResult::fail('PayU does not recognise the SafeKey.')
            : ConnectionTestResult::ok('Connected to PayU'.($this->live() ? '' : ' (staging)').'.');
    }

    /**
     * One SOAP call; returns the response XML.
     *
     * @param  array<string, mixed>|null  $credentials
     */
    private function call(string $method, string $inner, ?array $credentials = null): string
    {
        $c = $credentials !== null ? array_map(fn ($v): string => trim((string) $v), $credentials) : $this->credentials();
        $envelope = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<SOAP-ENV:Envelope xmlns:SOAP-ENV="http://schemas.xmlsoap.org/soap/envelope/" xmlns:ns1="http://soap.api.controller.web.payjar.com/">'
            .'<SOAP-ENV:Header><wsse:Security SOAP-ENV:mustUnderstand="1" xmlns:wsse="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-wssecurity-secext-1.0.xsd">'
            .'<wsse:UsernameToken><wsse:Username>'.$this->x($c['username'] ?? '').'</wsse:Username>'
            .'<wsse:Password Type="http://docs.oasis-open.org/wss/2004/01/oasis-200401-wss-username-token-profile-1.0#PasswordText">'.$this->x($c['password'] ?? '').'</wsse:Password>'
            .'</wsse:UsernameToken></wsse:Security></SOAP-ENV:Header>'
            ."<SOAP-ENV:Body><ns1:{$method}>{$inner}</ns1:{$method}></SOAP-ENV:Body></SOAP-ENV:Envelope>";

        return $this->http->withBody($envelope, 'text/xml; charset=utf-8')->withHeaders(['SOAPAction' => ''])->timeout(25)->connectTimeout(5)
            ->post($this->host().'/service/PayUAPI')->throw()->body();
    }

    private function host(): string
    {
        return $this->live() ? 'https://secure.payu.co.za' : 'https://staging.payu.co.za';
    }

    private function x(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /** The text of the first element with this local name, ignoring namespaces. */
    public static function tag(string $xml, string $name): ?string
    {
        return preg_match('/<(?:[A-Za-z0-9_]+:)?'.preg_quote($name, '/').'>([^<]*)</', $xml, $m) === 1 ? html_entity_decode($m[1], ENT_XML1 | ENT_QUOTES, 'UTF-8') : null;
    }
}
