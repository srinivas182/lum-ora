<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Billing\Contracts\PaymentGateway;
use App\Domain\Billing\Gateways\PeachGateway;
use App\Domain\Growth\Referrals;
use App\Domain\Notifications\Notifier;
use App\Domain\Platform\PlatformSettings;
use App\Domain\Wallet\TopUps;
use App\Models\BillingEvent;
use App\Models\LearnerProfile;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Subscriptions bought on the website (Sprint 2 spec, D1, D2, D5).
 *
 * - Upgrade: a new checkout; when it is paid, the old plan ends at once and
 *   its unused days are refunded.
 * - Downgrade: from the next renewal (the gateway charges the new price then).
 * - Cancel: no more renewals; access to the end of the paid month.
 * - Refund: the first payment within the refund window by the parent;
 *   anything else by HQ. All audited.
 * - Failed renewal: grace period with reminders, then back to Standard.
 * - Gateway events are idempotent (stored once per gateway event key).
 */
final class BillingService
{
    public function __construct(
        private readonly Gateways $gateways,
        private readonly PlanService $plans,
        private readonly EntitlementService $entitlements,
        private readonly PlatformSettings $settings,
        private readonly BillingNotifier $notifier,
    ) {}

    /** The web subscription that currently gives the learner a paid plan, if any. */
    public function currentPaid(LearnerProfile $learner): ?Subscription
    {
        $current = $this->entitlements->current($learner);

        return $current !== null && $current->source !== SubscriptionSource::HqGrant ? $current : null;
    }

    public function startCheckout(LearnerProfile $learner, Plan $plan, User $payer, string $gateway, int $months = 1): CheckoutRedirect
    {
        if ($plan->is_free || ! $plan->active) {
            throw new BillingException('Choose a paid plan.', 'invalid_plan');
        }
        if (! in_array($gateway, $this->gateways->available(), true)) {
            throw new BillingException('That payment method is not available right now.', 'gateway_unavailable');
        }

        $prepaid = $this->gateways->get($gateway)->billing() === PaymentGateway::PREPAID;
        if (! $prepaid) {
            $months = 1;
        } elseif (! in_array($months, Gateways::PREPAID_MONTHS, true)) {
            throw new BillingException('Choose 1, 3 or 12 months.', 'invalid_months');
        }

        $current = $this->currentPaid($learner);
        if ($current !== null && $current->isFamily()) {
            throw new BillingException("{$learner->first_name} is on your family plan. Take them off the family plan first.", 'family_plan');
        }
        // Paying again for the same prepaid plan extends it from its end date (Sprint 6E).
        $extends = $prepaid && $current !== null && $current->source === SubscriptionSource::Web && $current->plan_id === $plan->id
            && $current->status === SubscriptionStatus::Active && $current->cancel_at_period_end;
        if ($current !== null && $current->source !== SubscriptionSource::Web) {
            throw new BillingException("{$learner->first_name}'s plan was bought in an app store. Change it there.", 'store_subscription');
        }
        if (! $extends && $current !== null && $current->plan_id === $plan->id && $current->status === SubscriptionStatus::Active && ! $current->cancel_at_period_end) {
            throw new BillingException("{$learner->first_name} is already on {$plan->name}.", 'already_on_plan');
        }
        if ($current !== null && $plan->sort < $current->plan->sort && $current->status === SubscriptionStatus::Active) {
            throw new BillingException('To move to a smaller plan, choose “Change from next month”.', 'use_downgrade');
        }

        // Checkouts that were never finished.
        Subscription::query()->where('learner_profile_id', $learner->id)->where('status', SubscriptionStatus::Pending->value)
            ->update(['status' => SubscriptionStatus::Expired->value]);

        $subscription = Subscription::create([
            'learner_profile_id' => $learner->id,
            'payer_user_id' => $payer->id,
            'plan_id' => $plan->id,
            'source' => SubscriptionSource::Web,
            'gateway' => $gateway,
            'status' => SubscriptionStatus::Pending,
            'price_cents' => $plan->price_cents,
            'gateway_meta' => ($extends ? ['extends' => $current->id] : ($current !== null ? ['replaces' => $current->id] : [])) + ($prepaid ? ['months' => $months] : []),
        ]);

        $back = url("/parent/children/{$learner->uuid}?tab=plan&checkout={$subscription->id}");
        $redirect = $this->gateways->get($gateway)->checkout(new CheckoutRequest(
            $subscription, $plan, $payer, $learner, $plan->price_cents * $months, $back, $back.'&cancelled=1', url("/api/v1/webhooks/{$gateway}"), $months,
        ));

        activity('billing')->performedOn($learner)->causedBy($payer)->withProperties(['plan' => $plan->key, 'gateway' => $gateway, 'subscription' => $subscription->id, 'months' => $months])
            ->event('checkout_started')->log("Checkout started: {$plan->name}");

        return $redirect;
    }

    /**
     * Applies verified gateway events once each.
     *
     * @param  list<GatewayEvent>  $events
     * @param  array<string, mixed>  $payload
     */
    public function handle(string $gateway, array $events, array $payload): void
    {
        foreach ($events as $event) {
            DB::transaction(function () use ($gateway, $event, $payload): void {
                $record = BillingEvent::query()->lockForUpdate()->firstOrCreate(
                    ['gateway' => $gateway, 'event_key' => mb_substr($event->eventKey, 0, 191)],
                    ['type' => $event->type, 'payload' => $payload],
                );
                if ($record->processed_at !== null) {
                    return;
                }

                if (isset($event->meta['topup_id'])) { // Sprint 17B: lesson wallet top-ups
                    app(TopUps::class)->settle($gateway, (int) $event->meta['topup_id'], $event);
                    $record->forceFill(['processed_at' => now()])->save();

                    return;
                }
                $subscription = $this->find($gateway, $event);
                if ($subscription !== null) {
                    match ($event->type) {
                        GatewayEvent::SUBSCRIPTION_LINKED => $this->linked($subscription, $event),
                        GatewayEvent::PAYMENT_SUCCEEDED => $this->paid($subscription, $event),
                        GatewayEvent::PAYMENT_FAILED => $this->failed($subscription),
                        GatewayEvent::SUBSCRIPTION_CANCELLED => $this->cancelledAtGateway($subscription),
                        default => null,
                    };
                }

                $record->forceFill(['processed_at' => now()])->save();
            });
        }
    }

    public function cancel(Subscription $subscription, User $by): void
    {
        if (! in_array($subscription->status, [SubscriptionStatus::Active, SubscriptionStatus::PastDue], true) || $subscription->cancel_at_period_end) {
            throw new BillingException('This plan is not renewing.', 'not_active');
        }

        $this->gatewayCancel($subscription);
        $subscription->forceFill([
            'status' => SubscriptionStatus::Cancelled,
            'cancel_at_period_end' => true,
            'cancelled_at' => now(),
            'downgrade_to_plan_id' => null,
        ])->save();

        activity('billing')->performedOn($subscription->learner)->causedBy($by)->withProperties(['subscription' => $subscription->id, 'until' => $subscription->current_period_end?->toDateString()])
            ->event('subscription_cancelled')->log('Plan cancelled; access until the end of the paid month');
    }

    /** Moves to a smaller paid plan from the next renewal. (For Standard, cancel instead.) */
    public function scheduleDowngrade(Subscription $subscription, Plan $plan, User $by): void
    {
        if ($plan->is_free) {
            $this->cancel($subscription, $by);

            return;
        }
        if ($subscription->status !== SubscriptionStatus::Active || $plan->sort >= $subscription->plan->sort) {
            throw new BillingException('Choose a smaller plan.', 'invalid_plan');
        }

        $this->gateways->get((string) $subscription->gateway)->changePlan($subscription, $plan, $plan->price_cents);
        $subscription->forceFill(['downgrade_to_plan_id' => $plan->id])->save();

        activity('billing')->performedOn($subscription->learner)->causedBy($by)->withProperties(['to' => $plan->key, 'from_date' => $subscription->current_period_end?->toDateString()])
            ->event('downgrade_scheduled')->log("Moving to {$plan->name} from the next renewal");
    }

    /** Can the parent refund this payment themselves? (First payment, within the window, not refunded.) */
    public function selfRefundable(Payment $payment): bool
    {
        $first = $payment->subscription->payments()->orderBy('id')->value('id') === $payment->id;

        return $first
            && $payment->status === 'paid'
            && $payment->paid_at !== null
            && $payment->paid_at->gt(now()->subDays($this->settings->int('refund_window_days')));
    }

    public function refund(Payment $payment, User $by, ?int $amountCents, string $reason, bool $selfService): void
    {
        $remaining = $payment->amount_cents - $payment->refunded_cents;
        $amount = $selfService ? $remaining : min($remaining, $amountCents ?? $remaining);

        if ($selfService && ! $this->selfRefundable($payment)) {
            throw new BillingException('This payment can no longer be refunded here. Contact Lumora support.', 'refund_window_closed');
        }
        if ($amount <= 0) {
            throw new BillingException('Nothing left to refund on this payment.', 'nothing_to_refund');
        }

        $subscription = $payment->subscription;
        $reference = $this->gateways->get($payment->gateway)->refund($payment, $amount, $reason);

        DB::transaction(function () use ($payment, $amount, $subscription, $selfService): void {
            $payment->forceFill([
                'refunded_cents' => $payment->refunded_cents + $amount,
                'status' => $payment->refunded_cents + $amount >= $payment->amount_cents ? 'refunded' : 'partially_refunded',
            ])->save();

            // A full self-service refund of the first month ends the plan now.
            if ($selfService) {
                $this->gatewayCancel($subscription);
                $subscription->forceFill(['status' => SubscriptionStatus::Expired, 'current_period_end' => now(), 'cancelled_at' => now()])->save();
            }
        });

        activity('billing')->performedOn($subscription->learner)->causedBy($by)
            ->withProperties(['payment' => $payment->receipt_number, 'amount_cents' => $amount, 'reason' => $reason, 'self_service' => $selfService, 'gateway_reference' => $reference])
            ->event('payment_refunded')->log('Payment refunded');
        app(Referrals::class)->refunded($payment); // Sprint 24B: a refunded first payment loses the referral rewards.

        $this->notifier->send($subscription->payer, 'Your Lumora refund', 'We have refunded R'.number_format($amount / 100, 2).' for receipt '.$payment->receipt_number.'. It can take a few working days to show on your statement.', 'billing_refund');
    }

    /**
     * Daily housekeeping: missed renewals, grace reminders and expiry, unfinished
     * checkouts, and price changes reaching existing subscribers.
     */
    public function sweep(): void
    {
        $graceDays = $this->settings->int('payment_grace_days');

        // A renewal that never arrived (two days' slack for gateway delays).
        Subscription::query()->with('plan')->where('status', SubscriptionStatus::Active->value)->whereIn('source', [SubscriptionSource::Web->value])
            ->where('cancel_at_period_end', false)->where('current_period_end', '<', now()->subDays(2))->get()
            ->each(fn (Subscription $s) => $this->failed($s));

        // Sprint 6E: prepaid plans end on their date, with reminders 7 days and 1 day before.
        Subscription::query()->with(['plan', 'learner'])->where('status', SubscriptionStatus::Active->value)->where('source', SubscriptionSource::Web->value)
            ->where('cancel_at_period_end', true)->whereNotNull('gateway_meta->months')->get()->each(function (Subscription $s): void {
                if ($s->current_period_end === null || $s->payer === null) {
                    return;
                }
                if ($s->current_period_end->isPast()) {
                    $s->forceFill(['status' => SubscriptionStatus::Expired])->save();
                    $this->notifier->send($s->payer, 'Your Lumora plan has ended', "{$s->learner->first_name}'s {$s->plan->name} plan has ended and they are now on Standard. Progress and avatar are safe; pay again any time to continue.", 'billing_expired');

                    return;
                }
                $days = (int) ceil(now()->diffInHours($s->current_period_end) / 24);
                $sent = (array) data_get($s->gateway_meta, 'prepaid_reminders', []);
                foreach ([7, 1] as $when) {
                    if ($days <= $when && ! in_array($when, $sent, true)) {
                        $this->notifier->send($s->payer, "{$s->learner->first_name}'s Lumora plan ends soon", "{$s->learner->first_name}'s {$s->plan->name} plan ends on {$s->current_period_end->format('j M')}. Pay for 1, 3 or 12 more months to keep it going: ".url("/parent/children/{$s->learner->uuid}?tab=plan"), 'billing_reminder');
                        $s->forceFill(['gateway_meta' => array_merge((array) $s->gateway_meta, ['prepaid_reminders' => [...$sent, $when]])])->save();
                        break;
                    }
                }
            });

        // Sprint 6E: Peach checkouts whose parent never came back to Lumora.
        Subscription::query()->where('status', SubscriptionStatus::Pending->value)->where('gateway', 'peach')->whereNotNull('gateway_meta->peach_checkout')
            ->where('created_at', '>', now()->subDay())->get()->each(function (Subscription $s): void {
                try {
                    $this->confirmPeach($s, (string) data_get($s->gateway_meta, 'peach_checkout'));
                } catch (Throwable $e) {
                    report($e);
                }
            });

        // Reminders on days 1, 3 and 6 of grace, then back to Standard.
        Subscription::query()->with(['plan', 'learner'])->where('status', SubscriptionStatus::PastDue->value)->get()->each(function (Subscription $s) use ($graceDays): void {
            if ($s->grace_until === null || $s->grace_until->isPast()) {
                $s->forceFill(['status' => SubscriptionStatus::Expired])->save();
                $this->notifier->send($s->payer, 'Your Lumora plan has ended', "{$s->learner->first_name} is now on the free Standard plan. Progress and avatar are safe; choose a plan again any time.", 'billing_expired');

                return;
            }
            $day = (int) $s->grace_until->copy()->subDays($graceDays)->startOfDay()->diffInDays(now()->startOfDay()) + 1;
            $sent = (array) data_get($s->gateway_meta, 'reminders', []);
            if (in_array($day, [1, 3, 6], true) && ! in_array($day, $sent, true)) {
                $this->notifier->send($s->payer, 'Payment for Lumora did not go through', "We could not take payment for {$s->learner->first_name}'s {$s->plan->name} plan. Please update your card on the payment page. {$s->learner->first_name} keeps {$s->plan->name} until {$s->grace_until->format('j M')}.", 'billing_reminder');
                $s->forceFill(['gateway_meta' => array_merge((array) $s->gateway_meta, ['reminders' => [...$sent, $day]])])->save();
            }
        });

        Subscription::query()->where('status', SubscriptionStatus::Pending->value)->where('created_at', '<', now()->subDay())
            ->update(['status' => SubscriptionStatus::Expired->value]);

        // Price changes after the notice period: tell subscribers once, then move the gateway amount.
        Subscription::query()->with(['plan', 'learner'])->where('status', SubscriptionStatus::Active->value)->where('source', SubscriptionSource::Web->value)
            ->whereNull('downgrade_to_plan_id')->get()->each(function (Subscription $s): void {
                $plan = $s->plan;
                if ($plan->pending_price_cents === null || $plan->pending_price_effective_at === null || $plan->pending_price_cents === $s->price_cents) {
                    return;
                }
                $noticeKey = 'price_notice_'.$plan->pending_price_effective_at->toDateString();
                if (! data_get($s->gateway_meta, $noticeKey)) {
                    $this->notifier->send($s->payer, 'Lumora price change', "From {$plan->pending_price_effective_at->format('j M Y')}, {$plan->name} will cost {$plan->priceDisplay($plan->pending_price_cents)} a month. You can change or cancel the plan any time before then.", 'billing_price_notice');
                    $s->forceFill(['gateway_meta' => array_merge((array) $s->gateway_meta, [$noticeKey => now()->toIso8601String()])])->save();
                }
                if ($plan->pending_price_effective_at->isPast()) {
                    try {
                        $this->gateways->get((string) $s->gateway)->changePlan($s, $plan, $plan->pending_price_cents);
                        $s->forceFill(['price_cents' => $plan->pending_price_cents])->save();
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });
    }

    /** Reads a Peach checkout's result on the server and applies it (return page and sweep). */
    public function confirmPeach(Subscription $subscription, string $checkoutId): void
    {
        $gateway = $this->gateways->get('peach');
        if ($gateway instanceof PeachGateway) {
            $this->handle('peach', $gateway->confirm($subscription, $checkoutId), ['checkout' => $checkoutId]);
        }
    }

    /**
     * Sprint 6E: renewals that Lumora charges itself (Peach card-on-file).
     * Due plans are charged once per period; plans in grace are retried once a day.
     *
     * @return int how many charges were attempted
     */
    public function chargeRenewals(): int
    {
        $attempted = 0;
        foreach ($this->gateways->available() as $key) {
            $gateway = $this->gateways->get($key);
            if (! $gateway instanceof PeachGateway) {
                continue;
            }
            Subscription::query()->with('plan')->where('gateway', $key)->where('source', SubscriptionSource::Web->value)->where('cancel_at_period_end', false)
                ->where(fn ($q) => $q->where(fn ($a) => $a->where('status', SubscriptionStatus::Active->value)->where('current_period_end', '<=', now()))
                    ->orWhere(fn ($p) => $p->where('status', SubscriptionStatus::PastDue->value)->where('grace_until', '>', now())))
                ->get()->each(function (Subscription $s) use ($gateway, &$attempted): void {
                    $period = $s->current_period_end?->toDateString();
                    $meta = (array) $s->gateway_meta;
                    if (($meta['charged_for'] ?? null) === $period || ($meta['last_attempt'] ?? null) === now()->toDateString()) {
                        return;
                    }
                    $amount = $s->downgrade_to_plan_id !== null ? (int) Plan::query()->whereKey($s->downgrade_to_plan_id)->value('price_cents') : $this->plans->renewalPrice($s);
                    $s->forceFill(['gateway_meta' => array_merge($meta, ['last_attempt' => now()->toDateString()])])->save();
                    $event = $gateway->charge($s, $amount);
                    $attempted++;
                    if ($event->type === GatewayEvent::PAYMENT_SUCCEEDED) {
                        $s->forceFill(['gateway_meta' => array_merge((array) $s->gateway_meta, ['charged_for' => $period])])->save();
                    }
                    $this->handle('peach', [$event], ['renewal' => $s->id, 'period' => $period]);
                });
        }

        return $attempted;
    }

    private function find(string $gateway, GatewayEvent $event): ?Subscription
    {
        if ($event->subscriptionId !== null) {
            return Subscription::query()->with('plan')->where('gateway', $gateway)->find($event->subscriptionId);
        }

        return $event->gatewayReference !== null
            ? Subscription::query()->with('plan')->where('gateway', $gateway)->where('gateway_reference', $event->gatewayReference)->first()
            : null;
    }

    private function linked(Subscription $subscription, GatewayEvent $event): void
    {
        $subscription->forceFill([
            'gateway_reference' => $event->gatewayReference ?? $subscription->gateway_reference,
            'gateway_meta' => array_merge((array) $subscription->gateway_meta, array_filter($event->meta, fn ($v) => $v !== null)),
        ])->save();
    }

    private function paid(Subscription $subscription, GatewayEvent $event): void
    {
        $first = $subscription->status === SubscriptionStatus::Pending;
        $months = max(1, (int) data_get($subscription->gateway_meta, 'months', 1));
        $prepaid = data_get($subscription->gateway_meta, 'months') !== null;
        $expected = $first ? $subscription->price_cents * $months : $this->plans->renewalPrice($subscription);
        if ($subscription->downgrade_to_plan_id !== null && ! $first) {
            $expected = (int) Plan::query()->whereKey($subscription->downgrade_to_plan_id)->value('price_cents');
        }

        // Amount check: never activate on less than the price.
        if ($event->amountCents < $expected) {
            activity('security')->withProperties(['subscription' => $subscription->id, 'expected' => $expected, 'received' => $event->amountCents, 'gateway' => $subscription->gateway])
                ->event('payment_amount_mismatch')->log('Payment amount lower than expected; not applied');

            return;
        }

        // Paying again for a prepaid plan: add the months to the plan already running (Sprint 6E).
        $extendsId = data_get($subscription->gateway_meta, 'extends');
        $target = $first && is_numeric($extendsId) ? Subscription::query()->with('plan')->find((int) $extendsId) : null;
        if ($target !== null && $target->givesAccess()) {
            $subscription->forceFill(['status' => SubscriptionStatus::Expired, 'gateway_meta' => array_merge((array) $subscription->gateway_meta, ['merged_into' => $target->id])])->save();
            $payment = $this->recordPayment($target, $event);
            $from = Carbon::parse($target->current_period_end ?? now())->max(now());
            $target->forceFill(['current_period_end' => $from->copy()->addMonthsNoOverflow($months), 'gateway_meta' => array_merge((array) $target->gateway_meta, ['prepaid_reminders' => []])])->save();
            activity('billing')->performedOn($target->learner)->withProperties(['receipt' => $payment->receipt_number, 'months' => $months, 'until' => $target->current_period_end?->toDateString()])
                ->event('prepaid_extended')->log("Plan extended by {$months} months");
            $this->sendReceipt($target, $payment);

            return;
        }

        $payment = $this->recordPayment($subscription, $event);

        $start = $first ? now() : Carbon::parse($subscription->current_period_end ?? now())->max(now()->subDays(2));
        $changes = [
            'status' => SubscriptionStatus::Active,
            'current_period_start' => $start,
            'current_period_end' => $start->copy()->addMonthsNoOverflow($first ? $months : 1),
            // Prepaid plans don't renew: they end unless the family pays again.
            'cancel_at_period_end' => $prepaid,
            'grace_until' => null,
            'gateway_reference' => $event->gatewayReference ?? $subscription->gateway_reference,
            'gateway_meta' => array_merge((array) $subscription->gateway_meta, array_filter($event->meta, fn ($v) => $v !== null)),
        ];
        if (! $first && $subscription->downgrade_to_plan_id !== null) {
            $changes += ['plan_id' => $subscription->downgrade_to_plan_id, 'price_cents' => $expected, 'downgrade_to_plan_id' => null];
        } elseif (! $first) {
            $changes['price_cents'] = $expected;
        }
        $subscription->forceFill($changes)->save();

        $learner = $subscription->learner;
        activity('billing')->performedOn($learner)->withProperties(['receipt' => $payment->receipt_number, 'amount_cents' => $payment->amount_cents, 'first' => $first])
            ->event($first ? 'subscription_started' : 'subscription_renewed')->log($first ? 'Plan started' : 'Plan renewed');

        // Gateway calls and messages only once the payment is safely recorded.
        if ($first && $subscription->isFamily()) {
            app(FamilyPlans::class)->activate($subscription);
        }
        DB::afterCommit(function () use ($first, $subscription, $payment): void {
            if ($first) {
                // Sprint 24B: a referred family's first payment rewards both sides.
                app(Referrals::class)->firstPayment($payment);
                $this->replaceUpgradedPlan($subscription);
                // Sprint 23B: each child's own website plan ends now, with its unused days refunded.
                foreach ((array) data_get($subscription->gateway_meta, 'replaces_many', []) as $oldId) {
                    $old = is_numeric($oldId) ? Subscription::query()->find((int) $oldId) : null;
                    if ($old !== null) {
                        $this->endWithCredit($old, 'Unused days after moving to a family plan');
                    }
                }
            }
        });
        $this->sendReceipt($subscription, $payment);
    }

    private function recordPayment(Subscription $subscription, GatewayEvent $event): Payment
    {
        $vat = $this->settings->vatRegistered() ? (int) round($event->amountCents * 15 / 115) : 0;
        $payment = Payment::create([
            'subscription_id' => $subscription->id,
            'amount_cents' => $event->amountCents,
            'vat_cents' => $vat,
            'status' => 'paid',
            'gateway' => (string) $subscription->gateway,
            'gateway_payment_id' => $event->gatewayPaymentId,
            'paid_at' => now(),
        ]);
        $payment->forceFill(['receipt_number' => sprintf('LUM-%s-%06d', now()->format('Y'), $payment->id)])->save();

        return $payment;
    }

    /** Sprint 6D: receipts through the notifications service (e-mail, and WhatsApp with an approved template), after commit. */
    private function sendReceipt(Subscription $subscription, Payment $payment): void
    {
        DB::afterCommit(function () use ($subscription, $payment): void {
            $learner = $subscription->learner;
            if ($subscription->payer !== null && $subscription->isFamily()) {
                $amount = 'R'.number_format($payment->amount_cents / 100, 2);
                $names = app(FamilyPlans::class)->memberNames($subscription);
                app(Notifier::class)->send($subscription->payer, 'payment_receipt', [
                    'title' => 'Your Lumora receipt '.$payment->receipt_number,
                    'body' => "Thank you! We received {$amount} for your {$subscription->plan->name} family plan ({$names}). Download your receipt: ".url('/parent?tab=family'),
                    'url' => '/parent?tab=family',
                    'params' => [(string) $payment->receipt_number, $amount, $names, $subscription->plan->name.' family', url('/parent?tab=family')],
                ]);

                return;
            }
            if ($subscription->payer !== null) {
                $amount = 'R'.number_format($payment->amount_cents / 100, 2);
                $link = url("/parent/children/{$learner->uuid}?tab=plan");
                app(Notifier::class)->send($subscription->payer, 'payment_receipt', [
                    'title' => 'Your Lumora receipt '.$payment->receipt_number,
                    'body' => "Thank you! We received {$amount} for {$learner->first_name}'s {$subscription->plan->name} plan. Download your receipt: {$link}",
                    'url' => "/parent/children/{$learner->uuid}?tab=plan",
                    // Template: {{1}} receipt number, {{2}} amount, {{3}} child, {{4}} plan, {{5}} link to the PDF.
                    'params' => [(string) $payment->receipt_number, $amount, $learner->first_name, $subscription->plan->name, $link],
                ]);
            }
        });
    }

    /** After an upgrade is paid: end the old plan now and refund its unused days. */
    private function replaceUpgradedPlan(Subscription $new): void
    {
        $oldId = data_get($new->gateway_meta, 'replaces');
        $old = is_numeric($oldId) ? Subscription::query()->find((int) $oldId) : null;
        if ($old !== null) {
            $this->endWithCredit($old, 'Unused days after upgrade');
        }
    }

    /** Ends a plan now and refunds its unused days to the card it was paid with (upgrades, Sprint 23B family moves). */
    public function endWithCredit(Subscription $old, string $reason): void
    {
        if (! $old->givesAccess()) {
            return;
        }

        $this->gatewayCancel($old);
        $lastPayment = $old->payments()->where('status', 'paid')->latest('id')->first();
        // Prepaid plans can cover several months: credit against the real period (Sprint 6E).
        $periodEnd = $old->current_period_end?->copy();
        $old->forceFill(['status' => SubscriptionStatus::Expired, 'current_period_end' => now(), 'cancelled_at' => now()])->save();

        if ($lastPayment !== null && $old->current_period_start !== null) {
            $periodEnd ??= $old->current_period_start->copy()->addMonthNoOverflow();
            $periodDays = max(1, (int) $old->current_period_start->diffInDays($periodEnd));
            $unusedDays = max(0, $periodDays - (int) $old->current_period_start->diffInDays(now()));
            $credit = (int) floor($lastPayment->amount_cents * $unusedDays / $periodDays);
            if ($credit > 0) {
                try {
                    $this->gateways->get($lastPayment->gateway)->refund($lastPayment, $credit, $reason);
                    $lastPayment->forceFill(['refunded_cents' => $lastPayment->refunded_cents + $credit, 'status' => 'partially_refunded'])->save();
                    activity('billing')->performedOn($old->learner)->withProperties(['amount_cents' => $credit, 'receipt' => $lastPayment->receipt_number])->event('upgrade_credit')->log('Unused days refunded after upgrade');
                } catch (Throwable $e) {
                    report($e);
                    activity('billing')->performedOn($old->learner)->withProperties(['amount_cents' => $credit])->event('upgrade_credit_failed')->log('Upgrade credit could not be refunded automatically; HQ to follow up');
                }
            }
        }
    }

    private function failed(Subscription $subscription): void
    {
        if ($subscription->status === SubscriptionStatus::PastDue) {
            return;
        }
        $subscription->forceFill([
            'status' => SubscriptionStatus::PastDue,
            'grace_until' => now()->addDays($this->settings->int('payment_grace_days')),
        ])->save();

        activity('billing')->performedOn($subscription->learner)->withProperties(['subscription' => $subscription->id])->event('payment_failed')->log('Renewal payment failed; grace period started');
    }

    private function cancelledAtGateway(Subscription $subscription): void
    {
        if ($subscription->status === SubscriptionStatus::Active) {
            $subscription->forceFill(['status' => SubscriptionStatus::Cancelled, 'cancel_at_period_end' => true, 'cancelled_at' => now()])->save();
        }
    }

    private function gatewayCancel(Subscription $subscription): void
    {
        if ($subscription->gateway === null || $subscription->gateway_reference === null) {
            return;
        }
        try {
            $this->gateways->get($subscription->gateway)->cancel($subscription);
        } catch (Throwable $e) {
            report($e);
            activity('billing')->performedOn($subscription->learner)->withProperties(['subscription' => $subscription->id])->event('gateway_cancel_failed')->log('Gateway cancellation failed; HQ to check the gateway dashboard');
        }
    }
}
