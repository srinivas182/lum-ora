<?php

declare(strict_types=1);

namespace App\Domain\Wallet;

use App\Models\Lesson;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The family lesson wallet (Sprint 17, S17-3): an append-only ledger per
 * paying grown-up. The balance is the sum of the entries; booking a lesson
 * holds its price (a negative entry) and a refund adds it back. Money only
 * leaves the family for the teacher when a lesson is released (17B).
 */
final class FamilyWallet
{
    public function balance(User $user): int
    {
        return (int) DB::table('wallet_entries')->where('user_id', $user->id)->sum('amount_cents');
    }

    /** Holds a lesson's price; refuses if the wallet is short. */
    public function hold(User $payer, Lesson $lesson): void
    {
        if ($lesson->price_cents === 0) { // a volunteer mentor's session (Sprint 20B): nothing to hold
            return;
        }
        DB::transaction(function () use ($payer, $lesson): void {
            DB::table('users')->where('id', $payer->id)->lockForUpdate()->first();
            $balance = $this->balance($payer);
            if ($balance < $lesson->price_cents) {
                throw ValidationException::withMessages(['wallet' => sprintf('The lesson costs R%s and the lesson wallet has R%s. Top up the wallet first.', number_format($lesson->price_cents / 100, 2, '.', ' '), number_format($balance / 100, 2, '.', ' '))]);
            }
            $this->add($payer, -$lesson->price_cents, 'hold', $lesson->id, null, 'Lesson booked');
            $lesson->forceFill(['paid' => true, 'payer_user_id' => $payer->id])->save();
        });
    }

    /** Returns a held lesson price to the wallet (once). */
    public function refund(Lesson $lesson, string $note): void
    {
        if (! $lesson->paid || $lesson->payer_user_id === null) {
            return;
        }
        DB::transaction(function () use ($lesson, $note): void {
            $this->add(User::query()->findOrFail($lesson->payer_user_id), $lesson->price_cents, 'refund', $lesson->id, null, $note);
            $lesson->forceFill(['paid' => false])->save();
        });
    }

    public function add(User $user, int $cents, string $kind, ?int $lessonId, ?int $topupId, ?string $note): void
    {
        DB::table('wallet_entries')->insert(['user_id' => $user->id, 'amount_cents' => $cents, 'kind' => $kind, 'lesson_id' => $lessonId, 'topup_id' => $topupId, 'note' => $note, 'created_at' => now()]);
    }

    /** @return array{balance_cents: int, entries: list<array<string, mixed>>} */
    public function statement(User $user): array
    {
        return ['balance_cents' => $this->balance($user), 'entries' => DB::table('wallet_entries')->where('user_id', $user->id)->orderByDesc('id')->limit(50)
            ->get(['amount_cents', 'kind', 'note', 'created_at'])->map(fn (object $e): array => ['amount_cents' => (int) $e->amount_cents, 'kind' => (string) $e->kind, 'note' => $e->note, 'at' => (string) $e->created_at])->all()];
    }
}
