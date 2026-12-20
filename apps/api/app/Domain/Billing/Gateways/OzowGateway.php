<?php

declare(strict_types=1);

namespace App\Domain\Billing\Gateways;

use App\Domain\Billing\BillingException;
use App\Domain\Billing\CheckoutRedirect;
use App\Domain\Billing\CheckoutRequest;
use App\Domain\Billing\GatewayEvent;
use App\Domain\Billing\InvalidWebhook;
use App\Models\Payment;
use Illuminate\Http\Request;
use Throwable;

/**
 * Ozow instant EFT (prepaid months, Sprint 6E).
 *
 * - Checkout: an auto-submitted form to https://pay.ozow.com with a SHA-512
 *   HashCheck over the posted fields in Ozow's order, then the private key,
 *   lower-cased.
 * - Notification: verify Hash (SiteCode … StatusMessage + private key),
 *   ignore test notices in live mode, then confirm with
 *   GetTransactionByReference before trusting the status and amount.
 * - Refunds: made in the Ozow merchant portal (Ozow's refund API needs a
 *   separate OAuth client); Lumora says so rather than pretending.
 */
final class OzowGateway extends PrepaidGateway
{
    public function key(): string
    {
        return 'ozow';
    }

    public function checkout(CheckoutRequest $request): CheckoutRedirect
    {
        $c = $this->credentials();
        $fields = [
            'SiteCode' => $c['site_code'] ?? '',
            'CountryCode' => 'ZA',
            'CurrencyCode' => 'ZAR',
            'Amount' => number_format($request->amountCents / 100, 2, '.', ''),
            'TransactionReference' => $this->reference($request->subscription),
            'BankReference' => mb_substr('LUMORA '.$request->learner->first_name, 0, 20),
            'Optional1' => (string) $request->subscription->id,
            'Optional2' => (string) $request->months,
            'CancelUrl' => $request->cancelUrl,
            'ErrorUrl' => $request->cancelUrl,
            'SuccessUrl' => $request->returnUrl,
            'NotifyUrl' => $request->notifyUrl,
            'IsTest' => $this->live() ? 'false' : 'true',
        ];
        $fields['HashCheck'] = self::hash(array_values($fields), (string) ($c['private_key'] ?? ''));

        return new CheckoutRedirect('https://pay.ozow.com', 'POST', $fields);
    }

    public function events(Request $request): array
    {
        $c = $this->credentials();
        $order = ['SiteCode', 'TransactionId', 'TransactionReference', 'Amount', 'Status', 'Optional1', 'Optional2', 'Optional3', 'Optional4', 'Optional5', 'CurrencyCode', 'IsTest', 'StatusMessage'];
        $values = array_map(fn (string $k): string => (string) $request->input($k, ''), $order);
        $expected = self::hash($values, (string) ($c['private_key'] ?? ''));
        if (($c['private_key'] ?? '') === '' || ! hash_equals(ltrim($expected, '0'), ltrim(strtolower((string) $request->input('Hash')), '0'))) {
            throw new InvalidWebhook('Ozow hash mismatch.');
        }
        if ((string) $request->input('SiteCode') !== ($c['site_code'] ?? '')) {
            throw new InvalidWebhook('Ozow notice for another site.');
        }
        $isTest = strtolower((string) $request->input('IsTest')) === 'true';
        if ($isTest && $this->live()) {
            throw new InvalidWebhook('Ozow test notice in live mode.');
        }

        $reference = (string) $request->input('TransactionReference');
        $subscription = $this->subscriptionFromReference($reference);
        $status = (string) $request->input('Status');
        if ($status === 'Complete') {
            // Confirm with Ozow before trusting the notice.
            $confirmed = $this->confirmed($reference, (string) $request->input('TransactionId'));
            if ($confirmed === null) {
                throw new InvalidWebhook('Ozow could not confirm the transaction.');
            }

            return [new GatewayEvent(GatewayEvent::PAYMENT_SUCCEEDED, 'ozow-'.$request->input('TransactionId'), $subscription, null, (string) $request->input('TransactionId'),
                (int) round($confirmed * 100), ['ozow_reference' => $reference])];
        }

        return in_array($status, ['Cancelled', 'Error', 'Abandoned'], true)
            ? [new GatewayEvent(GatewayEvent::PAYMENT_FAILED, 'ozow-'.$request->input('TransactionId').'-'.$status, $subscription)]
            : [];
    }

    public function refund(Payment $payment, int $amountCents, string $reason): string
    {
        throw new BillingException('Ozow refunds are paid from the Ozow merchant portal (Transactions → Refund). Then note the refund in the audit log.', 'manual_refund');
    }

    /** The confirmed amount in rands, or null when Ozow does not report it complete. */
    private function confirmed(string $reference, string $transactionId): ?float
    {
        $c = $this->credentials();
        try {
            $response = $this->http->withHeaders(['ApiKey' => $c['api_key'] ?? ''])->acceptJson()->timeout(15)
                ->get(($this->live() ? 'https://api.ozow.com' : 'https://stagingapi.ozow.com').'/GetTransactionByReference', ['siteCode' => $c['site_code'] ?? '', 'transactionReference' => $reference]);
        } catch (Throwable) {
            return null;
        }
        $rows = $response->json();
        foreach (is_array($rows) ? (array_is_list($rows) ? $rows : [$rows]) : [] as $row) {
            if (is_array($row) && (string) ($row['transactionId'] ?? '') === $transactionId && ($row['status'] ?? '') === 'Complete') {
                return (float) ($row['amount'] ?? 0);
            }
        }

        return null;
    }

    /** @param  list<string>  $values */
    public static function hash(array $values, string $privateKey): string
    {
        return hash('sha512', strtolower(implode('', $values).$privateKey));
    }
}
