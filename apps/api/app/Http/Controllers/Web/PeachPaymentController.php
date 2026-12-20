<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domain\Billing\BillingService;
use App\Domain\Billing\Gateways;
use App\Domain\Billing\Gateways\PeachGateway;
use App\Domain\Billing\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\Subscription;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The Peach Payments card page and its return (Sprint 6E). Only the parent
 * who started the checkout can open it; the result is always read from
 * Peach on the server.
 */
final class PeachPaymentController extends Controller
{
    public function show(Request $request, string $checkout, Gateways $gateways): View
    {
        $subscription = $this->subscription($request, $checkout);
        $gateway = $gateways->get('peach');
        abort_unless($gateway instanceof PeachGateway, 404);
        $renewal = $subscription->status !== SubscriptionStatus::Pending;
        $return = (string) data_get($subscription->gateway_meta, 'peach_return', url('/parent'));

        return view('pay.peach', [
            'widget' => $gateway->widgetUrl($checkout),
            'result' => url("/pay/peach/{$checkout}/done"),
            'cancel' => $return.(str_contains($return, '?') ? '&' : '?').'cancelled=1',
            'title' => "Lumora {$subscription->plan->name} for {$subscription->learner->first_name}",
            'amount' => $subscription->plan->priceDisplay($subscription->price_cents).' a month',
            'note' => $renewal
                ? 'This pays the next month now with a new card. Future months use this card.'
                : 'Your card is saved securely with Peach Payments for monthly renewals. You can cancel any time in Lumora.',
        ]);
    }

    public function done(Request $request, string $checkout, BillingService $billing): RedirectResponse
    {
        $subscription = $this->subscription($request, $checkout);
        $billing->confirmPeach($subscription, $checkout);
        $return = (string) data_get($subscription->gateway_meta, 'peach_return', url('/parent'));

        return redirect()->to($return);
    }

    private function subscription(Request $request, string $checkout): Subscription
    {
        abort_unless(preg_match('/^[A-Za-z0-9._-]{8,64}$/', $checkout) === 1, 404);

        return Subscription::query()->with(['plan', 'learner'])->where('gateway', 'peach')->where('gateway_meta->peach_checkout', $checkout)
            ->where('payer_user_id', $request->user()?->id)->firstOrFail();
    }
}
