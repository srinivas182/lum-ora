<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Platform\PlatformSettings;
use App\Models\Payment;
use App\Support\SimplePdf;

/**
 * Receipt for a Lumora payment. When Lumora has a VAT number (HQ setting,
 * Sprint 2 spec D3) it is titled "Tax invoice" and shows VAT at 15% included
 * in the price, with the supplier's VAT number, as SARS requires.
 */
final class ReceiptPdf
{
    public function __construct(private readonly PlatformSettings $settings) {}

    public function render(Payment $payment): string
    {
        $payment->loadMissing('subscription.plan', 'subscription.learner', 'subscription.payer');
        $subscription = $payment->subscription;
        $vatNumber = $this->settings->text('vat_number');
        $taxInvoice = $vatNumber !== '' && $payment->vat_cents > 0;
        $rand = fn (int $cents): string => 'R'.number_format($cents / 100, 2, '.', ' ');

        $pdf = new SimplePdf(($taxInvoice ? 'Tax invoice ' : 'Receipt ').$payment->receipt_number);
        $pdf->band(90, 'FF8A65');
        $pdf->at(50, SimplePdf::HEIGHT - 52, 'Lumora', 26, true, 'FFFFFF');
        $pdf->at(50, SimplePdf::HEIGHT - 72, 'Learning for every age', 10, false, 'FFFFFF');
        $pdf->at(400, SimplePdf::HEIGHT - 52, $taxInvoice ? 'TAX INVOICE' : 'RECEIPT', 16, true, 'FFFFFF');
        $pdf->moveTo(SimplePdf::HEIGHT - 120);

        $business = $this->settings->text('business_name') ?: 'Lumora';
        $pdf->text($business, 11, true);
        foreach (array_filter([$this->settings->text('business_address'), $vatNumber !== '' ? "VAT number: {$vatNumber}" : '', $this->settings->text('support_email')]) as $line) {
            $pdf->text($line, 9);
        }
        $pdf->space(14);

        $pdf->row([[50, 'Receipt number', true], [200, (string) $payment->receipt_number]]);
        $pdf->row([[50, 'Date paid', true], [200, $payment->paid_at?->timezone('Africa/Johannesburg')->format('j F Y, H:i') ?? '']]);
        $pdf->row([[50, 'Paid by', true], [200, (string) data_get($subscription, 'payer.name', 'Parent')]]);
        $pdf->row([[50, 'Learner', true], [200, $subscription->learner->first_name]]);
        $pdf->row([[50, 'Payment method', true], [200, $payment->gateway === 'payfast' ? 'PayFast' : 'Paystack (card)']]);
        $pdf->space(14)->rule();

        $period = $subscription->current_period_start && $subscription->current_period_end
            ? ' ('.$subscription->current_period_start->format('j M').' to '.$subscription->current_period_end->format('j M Y').')' : '';
        $pdf->row([[50, 'Description', true], [0, 'Amount', true, 540]]);
        $pdf->row([[50, "Lumora {$subscription->plan->name}, monthly{$period}"], [0, $rand($payment->amount_cents), false, 540]]);
        $pdf->rule();
        if ($taxInvoice) {
            $pdf->row([[300, 'Amount excluding VAT'], [0, $rand($payment->amount_cents - $payment->vat_cents), false, 540]]);
            $pdf->row([[300, 'VAT at 15%'], [0, $rand($payment->vat_cents), false, 540]]);
        }
        $pdf->row([[300, 'Total paid', true], [0, $rand($payment->amount_cents), true, 540]], 12);
        if ($payment->refunded_cents > 0) {
            $pdf->row([[300, 'Refunded'], [0, '-'.$rand($payment->refunded_cents), false, 540]]);
        }
        $pdf->space(24);
        $pdf->text('Prices are in South African rand'.($taxInvoice ? ' and include VAT.' : '.'), 9, false, 50, '6B6B7B');
        $pdf->text('Cancel or change the plan any time in the Lumora parent portal. Thank you for learning with Lumora.', 9, false, 50, '6B6B7B');

        return $pdf->output();
    }
}
