<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Billing;

use App\Domain\Billing\BillingException;
use App\Domain\Billing\BillingService;
use App\Domain\Billing\EntitlementService;
use App\Domain\Billing\Gateways;
use App\Domain\Billing\ReceiptPdf;
use App\Domain\Billing\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Support\ClientKind;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * A learner's plan, payments and receipts for the parent.
 *
 * Buying, changing and refunding happen on the website only (Sprint 2 spec,
 * D1). The app reads the plan and its features, with no prices or links.
 */
final class BillingController extends Controller
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly EntitlementService $entitlements,
        private readonly Gateways $gateways,
    ) {}

    public function show(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);
        $app = ClientKind::isApp($request);
        $current = $this->entitlements->current($learner);
        $plan = $current !== null ? $current->plan : Plan::standard();

        $data = [
            'plan' => $plan->toPublicArray(! $app),
            'subscription' => $current === null ? null : [
                'source' => $current->source->value,
                'status' => $current->status->value,
                'renews' => $current->status === SubscriptionStatus::Active && ! $current->cancel_at_period_end,
                'period_end' => $current->current_period_end?->toIso8601String(),
                'grace_until' => $current->grace_until?->toIso8601String(),
                'downgrade_to' => $current->downgrade_to_plan_id !== null ? Plan::query()->whereKey($current->downgrade_to_plan_id)->value('name') : null,
                'grant_reason' => $current->grant_reason,
                // Sprint 6E: paid once for some months (no renewal); paying again adds months.
                'prepaid' => data_get($current->gateway_meta, 'months') !== null,
                'gateway' => $current->gateway,
                // Sprint 23B: covered by the parent's family plan (managed in one place).
                'family' => $current->isFamily() ? ['seats' => (int) $current->family_seats] : null,
            ],
            // Sprint 3D: the app sells Premium and Platinum through the stores (prices come from the store).
            'manage_on_web' => $app && $current !== null && in_array($current->source->value, ['web', 'hq_grant'], true),
            'store' => $app ? [
                'managed_by' => $current !== null && in_array($current->source->value, ['apple', 'google'], true) ? $current->source->value : null,
                'products' => Plan::query()->where('active', true)->where('is_free', false)->orderBy('sort')->get()
                    ->filter(fn (Plan $p): bool => $p->apple_product_id !== null || $p->google_product_id !== null)
                    ->map(fn (Plan $p): array => ['plan' => $p->key, 'name' => $p->name, 'description' => $p->description, 'apple_product_id' => $p->apple_product_id, 'google_product_id' => $p->google_product_id, 'features' => $p->toPublicArray(false)['features'] ?? []])->values(),
            ] : null,
        ];

        if (! $app) {
            $data['gateways'] = $this->gateways->available();
            $data['gateway_modes'] = $this->gateways->modes();
            $data['prepaid_months'] = Gateways::PREPAID_MONTHS;
            $data['pending_price'] = $plan->pending_price_cents !== null && $current?->source->value === 'web'
                ? ['display' => $plan->priceDisplay($plan->pending_price_cents), 'from' => $plan->pending_price_effective_at?->toIso8601String()] : null;
            $data['payments'] = Payment::query()
                ->whereIn('subscription_id', Subscription::query()->where('learner_profile_id', $learner->id)->select('id'))
                ->whereNotNull('receipt_number')->latest('id')->limit(24)->get()
                ->map(fn (Payment $p): array => [
                    'id' => $p->id,
                    'receipt_number' => $p->receipt_number,
                    'paid_at' => $p->paid_at?->toIso8601String(),
                    'amount_display' => 'R'.number_format($p->amount_cents / 100, 2, '.', ' '),
                    'refunded_display' => $p->refunded_cents > 0 ? 'R'.number_format($p->refunded_cents / 100, 2, '.', ' ') : null,
                    'status' => $p->status,
                    'refundable' => $this->billing->selfRefundable($p),
                ])->values();
        }

        return response()->json(['data' => $data]);
    }

    public function checkout(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);
        $this->webOnly($request);
        $input = $request->validate([
            'plan' => ['required', 'string', Rule::exists('plans', 'key')->where('active', true)],
            'gateway' => ['required', 'string', Rule::in(array_keys(Gateways::SUBSCRIPTION_GATEWAYS))],
            'months' => ['sometimes', 'integer', Rule::in(Gateways::PREPAID_MONTHS)],
        ]);

        /** @var User $user */
        $user = $request->user();
        $plan = Plan::query()->where('key', $input['plan'])->firstOrFail();
        $redirect = $this->billing->startCheckout($learner, $plan, $user, $input['gateway'], (int) ($input['months'] ?? 1));

        return response()->json(['data' => $redirect->toArray()]);
    }

    /** Downgrade from the next renewal, or cancel (back to Standard at the end of the paid month). */
    public function change(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);
        $this->webOnly($request);
        $input = $request->validate(['plan' => ['required', 'string', Rule::exists('plans', 'key')]]);

        $current = $this->billing->currentPaid($learner);
        if ($current === null || $current->source->value !== 'web') {
            throw new BillingException('There is no website plan to change.', 'no_web_plan');
        }
        $this->notFamily($current);

        /** @var User $user */
        $user = $request->user();
        $this->billing->scheduleDowngrade($current, Plan::query()->where('key', $input['plan'])->firstOrFail(), $user);

        return $this->show($request, $learner);
    }

    public function cancel(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);
        $this->webOnly($request);
        $current = $this->billing->currentPaid($learner);
        if ($current === null || $current->source->value !== 'web') {
            throw new BillingException('There is no website plan to cancel.', 'no_web_plan');
        }
        $this->notFamily($current);

        /** @var User $user */
        $user = $request->user();
        $this->billing->cancel($current, $user);

        return $this->show($request, $learner);
    }

    /** A link to the gateway's page for replacing the card (for example after a failed renewal). */
    public function card(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);
        $this->webOnly($request);
        $current = $this->billing->currentPaid($learner);
        if ($current === null || $current->source->value !== 'web' || $current->gateway === null || $current->gateway_reference === null) {
            throw new BillingException('There is no website plan with a saved card.', 'no_web_plan');
        }

        $url = $this->gateways->get($current->gateway)->updateCardUrl($current, url("/parent/children/{$learner->uuid}?tab=plan"));

        return response()->json(['data' => ['url' => $url, 'method' => 'GET', 'fields' => []]]);
    }

    public function refund(Request $request, LearnerProfile $learner, Payment $payment): JsonResponse
    {
        Gate::authorize('manage', $learner);
        $this->webOnly($request);
        abort_unless($payment->subscription->learner_profile_id === $learner->id, 404);
        $input = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        /** @var User $user */
        $user = $request->user();
        $this->billing->refund($payment, $user, null, $input['reason'] ?? 'Parent asked for a refund', selfService: true);

        return $this->show($request, $learner);
    }

    public function receipt(LearnerProfile $learner, Payment $payment, ReceiptPdf $pdf): Response
    {
        Gate::authorize('manage', $learner);
        abort_unless($payment->subscription->learner_profile_id === $learner->id && $payment->receipt_number !== null, 404);

        return response($pdf->render($payment), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$payment->receipt_number.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    private function notFamily(Subscription $current): void
    {
        if ($current->isFamily()) {
            throw new BillingException('This child is on your family plan. Change it under Family plan.', 'family_plan');
        }
    }

    private function webOnly(Request $request): void
    {
        if (ClientKind::isApp($request)) {
            throw new BillingException('Plans are managed on the Lumora website.', 'manage_on_web', 403);
        }
    }
}
