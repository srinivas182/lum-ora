<?php

declare(strict_types=1);

namespace App\Domain\Wallet;

use App\Domain\Billing\BillingException;
use App\Domain\Billing\CheckoutRedirect;
use App\Domain\Billing\Contracts\OneOffGateway;
use App\Domain\Billing\GatewayEvent;
use App\Domain\Billing\Gateways;
use App\Domain\Billing\OneOffCheckout;
use App\Domain\Notifications\Notifier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Lesson wallet top-ups (Sprint 17B, S17-3): a single payment through a
 * gateway that supports one (Yoco, Paystack), or an EFT that HQ records.
 * The wallet is credited only from the gateway's verified webhook, once,
 * for the amount the gateway says was paid.
 */
final class TopUps
{
    public const AMOUNTS = [10000, 20000, 50000, 100000];

    public const MIN_CENTS = 5000;

    public const MAX_CENTS = 500000;

    public function __construct(private readonly Gateways $gateways, private readonly FamilyWallet $wallet, private readonly Notifier $notifier) {}

    /** @return list<string> enabled gateways that take single payments */
    public function gateways(): array
    {
        return array_values(array_filter($this->gateways->available(), fn (string $k): bool => $this->gateways->get($k) instanceof OneOffGateway));
    }

    public function start(User $payer, int $cents, string $gateway, string $returnUrl): CheckoutRedirect
    {
        if ($cents < self::MIN_CENTS || $cents > self::MAX_CENTS) {
            throw ValidationException::withMessages(['amount' => 'Top up between R50 and R5 000.']);
        }
        if (! in_array($gateway, $this->gateways(), true)) {
            throw ValidationException::withMessages(['gateway' => 'That way to pay is not available for top-ups.']);
        }
        $g = $this->gateways->get($gateway);
        if (! $g instanceof OneOffGateway) {
            throw new BillingException('That way to pay is not available for top-ups.', 'gateway_unavailable');
        }
        $uuid = (string) Str::uuid();
        $id = DB::table('wallet_topups')->insertGetId(['uuid' => $uuid, 'user_id' => $payer->id, 'gateway' => $gateway, 'amount_cents' => $cents, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
        activity('billing')->causedBy($payer)->withProperties(['topup' => $id, 'gateway' => $gateway, 'amount' => $cents])->event('wallet_topup_started')->log('Lesson wallet top-up started');
        $sep = str_contains($returnUrl, '?') ? '&' : '?';

        return $g->oneOff(new OneOffCheckout($id, $payer, $cents, 'Lumora lesson wallet top-up', $returnUrl.$sep.'topup=done', $returnUrl.$sep.'topup=cancelled'));
    }

    /** From the gateway webhook: credits the wallet once with what was paid. */
    public function settle(string $gateway, int $topupId, GatewayEvent $event): void
    {
        $t = DB::table('wallet_topups')->where('id', $topupId)->where('gateway', $gateway)->lockForUpdate()->first();
        if ($t === null || $t->status !== 'pending') {
            return;
        }
        if ($event->type === GatewayEvent::PAYMENT_FAILED) {
            DB::table('wallet_topups')->where('id', $t->id)->update(['status' => 'failed', 'updated_at' => now()]);

            return;
        }
        if ($event->type !== GatewayEvent::PAYMENT_SUCCEEDED || $event->amountCents <= 0) {
            return;
        }
        DB::table('wallet_topups')->where('id', $t->id)->update(['status' => 'paid', 'payment_reference' => $event->gatewayPaymentId, 'paid_at' => now(), 'updated_at' => now(), 'amount_cents' => $event->amountCents]);
        $user = User::query()->findOrFail($t->user_id);
        $this->wallet->add($user, $event->amountCents, 'topup', null, (int) $t->id, 'Top-up ('.ucfirst($gateway).')');
        $this->notifier->send($user, 'lesson_update', ['title' => 'Lesson wallet topped up', 'body' => sprintf('R%s was added. The wallet now has R%s.', number_format($event->amountCents / 100, 2, '.', ' '), number_format($this->wallet->balance($user) / 100, 2, '.', ' ')), 'url' => '/parent']);
    }

    /** HQ records an EFT or other payment received outside the gateways. */
    public function manual(User $parent, int $cents, string $reference, User $by): void
    {
        if ($cents < 100 || $cents > 2000000) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount between R1 and R20 000.']);
        }
        DB::transaction(function () use ($parent, $cents, $reference, $by): void {
            $id = DB::table('wallet_topups')->insertGetId(['uuid' => (string) Str::uuid(), 'user_id' => $parent->id, 'gateway' => 'manual', 'amount_cents' => $cents, 'status' => 'paid',
                'payment_reference' => mb_substr($reference, 0, 120), 'added_by_user_id' => $by->id, 'paid_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            $this->wallet->add($parent, $cents, 'topup', null, $id, 'Payment received ('.mb_substr($reference, 0, 60).')');
        });
        activity('billing')->causedBy($by)->performedOn($parent)->withProperties(['amount' => $cents, 'reference' => $reference])->event('wallet_manual_topup')->log('Lesson wallet credited by HQ');
    }
}
