<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Billing\BillingException;
use App\Domain\Billing\BillingService;
use App\Domain\Billing\ReceiptPdf;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** HQ → Payments: find a payment by receipt number or parent, download receipts, refund (admins). */
final class HqPaymentsController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('hq.payments');
        $search = trim((string) $request->query('q', ''));

        $payments = Payment::query()->with(['subscription.plan', 'subscription.learner', 'subscription.payer'])
            ->whereNotNull('receipt_number')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('receipt_number', 'ilike', "%{$search}%")
                        ->orWhereHas('subscription.payer', fn ($p) => $p->where('email', 'ilike', "%{$search}%")->orWhere('phone', 'like', '%'.preg_replace('/\D/', '', $search).'%'));
                });
            })
            ->latest('id')->limit(50)->get()
            ->map(fn (Payment $p): array => [
                'id' => $p->id,
                'receipt_number' => $p->receipt_number,
                'paid_at' => $p->paid_at?->timezone('Africa/Johannesburg')->format('j M Y H:i'),
                'payer' => $p->subscription->payer?->name,
                'learner' => $p->subscription->learner->first_name,
                'plan' => $p->subscription->plan->name,
                'gateway' => $p->gateway,
                'amount_cents' => $p->amount_cents,
                'refunded_cents' => $p->refunded_cents,
                'status' => $p->status,
            ]);

        return Inertia::render('hq/Payments', ['payments' => $payments, 'q' => $search]);
    }

    public function refund(Request $request, Payment $payment, BillingService $billing): RedirectResponse
    {
        Gate::authorize('hq.refunds');
        $data = $request->validate([
            'amount_rand' => ['required', 'numeric', 'min:0.01'],
            'reason' => ['required', 'string', 'max:255'],
        ]);
        /** @var User $user */
        $user = $request->user();

        try {
            $billing->refund($payment, $user, (int) round(((float) $data['amount_rand']) * 100), $data['reason'], selfService: false);
        } catch (BillingException $e) {
            return back()->withErrors(['amount_rand' => $e->getMessage()]);
        }

        return back()->with('status', "Refund sent for {$payment->receipt_number}.");
    }

    public function receipt(Payment $payment, ReceiptPdf $pdf): HttpResponse
    {
        Gate::authorize('hq.payments');

        return response($pdf->render($payment), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$payment->receipt_number.'.pdf"',
        ]);
    }
}
