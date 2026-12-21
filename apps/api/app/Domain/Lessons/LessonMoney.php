<?php

declare(strict_types=1);

namespace App\Domain\Lessons;

use App\Domain\Notifications\Notifier;
use App\Domain\Progress\LearningDays;
use App\Domain\Wallet\FamilyWallet;
use App\Models\Lesson;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Lesson money after the lesson (Sprint 17B, S17-3, S17-4).
 *
 * A finished lesson opens a 48-hour dispute window. With no dispute it is
 * released: the teacher earns the price less the commission fixed at
 * booking. HQ settles disputes by refunding the family's wallet or
 * releasing. On the 1st, last month's released lessons become one payout
 * per teacher, which HQ pays by EFT and marks paid with the bank reference.
 */
final class LessonMoney
{
    public const DISPUTE_HOURS = 48;

    public function __construct(private readonly FamilyWallet $wallet, private readonly Notifier $notifier) {}

    public function net(Lesson $l): int
    {
        return $l->price_cents - $this->commission($l);
    }

    public function commission(Lesson $l): int
    {
        return intdiv($l->price_cents * $l->commission_percent, 100);
    }

    /**
     * Hourly: finished lessons open their dispute window; quiet windows release.
     *
     * @return array{completed: int, released: int}
     */
    public function sweep(): array
    {
        $completed = 0;
        foreach (Lesson::query()->where('status', 'confirmed')->where('starts_at', '<', now()->subMinutes(240))->get() as $l) {
            if ($l->endsAt()->isFuture()) {
                continue;
            }
            // A teacher who never joined a lesson the learner joined is a no-show (from Sprint 17C): refund.
            if ($l->learner_joined_at !== null && $l->teacher_joined_at === null) {
                $this->wallet->refund($l, 'Teacher did not join');
                $l->forceFill(['status' => 'refunded', 'resolution' => 'no_show', 'ended_at' => $l->endsAt()])->save();

                continue;
            }
            $l->forceFill(['status' => 'completed', 'ended_at' => $l->ended_at ?? $l->endsAt(), 'dispute_until' => $l->endsAt()->addHours(self::DISPUTE_HOURS)])->save();
            $completed++;
        }
        $released = 0;
        foreach (Lesson::query()->where('status', 'completed')->whereNull('disputed_at')->where('dispute_until', '<', now())->get() as $l) {
            $this->release($l, null);
            $released++;
        }

        return ['completed' => $completed, 'released' => $released];
    }

    public function dispute(Lesson $l, User $by, string $reason): void
    {
        if ($l->status !== 'completed' || $l->dispute_until === null || $l->dispute_until->isPast()) {
            throw ValidationException::withMessages(['lesson' => 'This lesson can no longer be questioned.']);
        }
        $l->forceFill(['status' => 'disputed', 'disputed_at' => now(), 'dispute_reason' => mb_substr($reason, 0, 1000)])->save();
        activity('lessons')->causedBy($by)->performedOn($l)->event('lesson_disputed')->log('Lesson disputed');
        $this->notifier->send($l->teacher->user, 'lesson_update', ['title' => 'A lesson is being reviewed', 'body' => 'The family raised a question about a lesson. Lumora will look at it and let you know.', 'url' => '/teach']);
    }

    /** HQ: refund the family, or release to the teacher. */
    public function resolve(Lesson $l, string $outcome, string $note, User $by): void
    {
        if ($l->status !== 'disputed') {
            throw ValidationException::withMessages(['lesson' => 'Only disputed lessons can be settled.']);
        }
        if ($outcome === 'refund') {
            $this->wallet->refund($l, 'Refunded after review');
            $l->forceFill(['status' => 'refunded', 'resolution' => 'refund', 'resolution_note' => mb_substr($note, 0, 500)])->save();
        } else {
            $l->forceFill(['resolution' => 'release', 'resolution_note' => mb_substr($note, 0, 500)])->save();
            $this->release($l, $by);
        }
        activity('lessons')->causedBy($by)->performedOn($l)->withProperties(['outcome' => $outcome])->event('lesson_dispute_resolved')->log('Lesson dispute settled');
        if ($l->payer_user_id !== null && ($payer = User::query()->find($l->payer_user_id)) !== null) {
            $this->notifier->send($payer, 'lesson_update', ['title' => 'Your lesson question is settled', 'body' => $outcome === 'refund' ? 'The lesson price is back in the lesson wallet.' : 'Lumora reviewed the lesson and it stands. '.$note, 'url' => '/parent']);
        }
    }

    /** Builds payouts for one month (default: last month) from released lessons. */
    public function buildPayouts(?string $month = null): int
    {
        $month ??= now(LearningDays::ZONE)->subMonthNoOverflow()->format('Y-m');
        $until = Carbon::createFromFormat('Y-m', $month, LearningDays::ZONE)?->startOfMonth()->addMonth()->utc() ?? now();
        $made = 0;
        $byTeacher = Lesson::query()->where('status', 'released')->whereNull('payout_id')->where('released_at', '<', $until)->get()->groupBy('teacher_profile_id');
        foreach ($byTeacher as $teacherId => $lessons) {
            DB::transaction(function () use ($teacherId, $lessons, $month, &$made): void {
                $gross = (int) $lessons->sum('price_cents');
                $commission = (int) $lessons->sum(fn (Lesson $l): int => $this->commission($l));
                $existing = DB::table('teacher_payouts')->where('teacher_profile_id', $teacherId)->where('month', $month)->first();
                if ($existing !== null && $existing->status === 'paid') {
                    return; // late releases roll into next month's payout
                }
                $id = $existing !== null ? (int) $existing->id : DB::table('teacher_payouts')->insertGetId(['teacher_profile_id' => $teacherId, 'month' => $month, 'lessons' => 0, 'gross_cents' => 0, 'commission_cents' => 0, 'net_cents' => 0, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now()]);
                DB::table('teacher_payouts')->where('id', $id)->update(['lessons' => DB::raw('lessons + '.$lessons->count()), 'gross_cents' => DB::raw("gross_cents + {$gross}"),
                    'commission_cents' => DB::raw("commission_cents + {$commission}"), 'net_cents' => DB::raw('net_cents + '.($gross - $commission)), 'updated_at' => now()]);
                Lesson::query()->whereIn('id', $lessons->pluck('id'))->update(['payout_id' => $id]);
                $made++;
            });
        }

        return $made;
    }

    public function markPaid(int $payoutId, string $reference, User $by): void
    {
        $p = DB::table('teacher_payouts')->where('id', $payoutId)->first() ?? abort(404);
        if ($p->status === 'paid') {
            throw ValidationException::withMessages(['payout' => 'This payout is already marked paid.']);
        }
        DB::table('teacher_payouts')->where('id', $payoutId)->update(['status' => 'paid', 'bank_reference' => mb_substr($reference, 0, 60), 'paid_by_user_id' => $by->id, 'paid_at' => now(), 'updated_at' => now()]);
        activity('billing')->causedBy($by)->withProperties(['payout' => $payoutId, 'net' => $p->net_cents])->event('teacher_payout_paid')->log('Teacher payout marked paid');
        $teacher = TeacherProfile::query()->findOrFail($p->teacher_profile_id);
        $this->notifier->send($teacher->user, 'lesson_update', ['title' => 'Your Lumora payout is on its way', 'body' => sprintf('R%s for %s (%d lessons). Bank reference %s.', number_format($p->net_cents / 100, 2, '.', ' '), $p->month, $p->lessons, $reference), 'url' => '/teach']);
    }

    /** @return list<array<string, mixed>> payouts for HQ, with bank details only as last 4 digits */
    public function payouts(?string $month): array
    {
        $q = DB::table('teacher_payouts')->join('teacher_profiles', 'teacher_profiles.id', '=', 'teacher_payouts.teacher_profile_id')
            ->leftJoin('teacher_bank_accounts', 'teacher_bank_accounts.teacher_profile_id', '=', 'teacher_payouts.teacher_profile_id')->orderByDesc('teacher_payouts.month')->orderBy('teacher_profiles.display_name');
        if ($month !== null) {
            $q->where('teacher_payouts.month', $month);
        }

        return $q->limit(500)->get(['teacher_payouts.*', 'teacher_profiles.display_name', 'teacher_bank_accounts.bank', 'teacher_bank_accounts.last4', 'teacher_bank_accounts.holder'])
            ->map(fn (object $p): array => ['id' => (int) $p->id, 'teacher' => (string) $p->display_name, 'month' => (string) $p->month, 'lessons' => (int) $p->lessons, 'gross_cents' => (int) $p->gross_cents,
                'commission_cents' => (int) $p->commission_cents, 'net_cents' => (int) $p->net_cents, 'status' => (string) $p->status, 'bank_reference' => $p->bank_reference,
                'paid_at' => $p->paid_at !== null ? substr((string) $p->paid_at, 0, 10) : null, 'bank' => $p->bank !== null ? "{$p->bank} ···{$p->last4}" : null])->all();
    }

    /** CSV for the bank, with full account numbers, for one month's unpaid payouts. */
    public function csv(string $month, User $by): string
    {
        $rows = DB::table('teacher_payouts')->join('teacher_profiles', 'teacher_profiles.id', '=', 'teacher_payouts.teacher_profile_id')
            ->leftJoin('teacher_bank_accounts', 'teacher_bank_accounts.teacher_profile_id', '=', 'teacher_payouts.teacher_profile_id')
            ->where('teacher_payouts.month', $month)->where('teacher_payouts.status', 'pending')->get();
        $out = fopen('php://temp', 'w+') ?: throw new \RuntimeException('Could not build the file.');
        fputcsv($out, ['payout_id', 'teacher', 'account_holder', 'bank', 'branch_code', 'account_type', 'account_number', 'amount', 'reference'], escape: '');
        foreach ($rows as $r) {
            $number = $r->account_number_encrypted !== null ? Crypt::decryptString((string) $r->account_number_encrypted) : '';
            fputcsv($out, array_map(fn ($v): string => preg_match('/^[=+\-@]/', (string) $v) === 1 ? "'".$v : (string) $v,
                [$r->id, $r->display_name, $r->holder ?? 'MISSING BANK DETAILS', $r->bank ?? '', $r->branch_code ?? '', $r->account_type ?? '', $number, number_format($r->net_cents / 100, 2, '.', ''), "Lumora {$month}"]), escape: '');
        }
        rewind($out);
        activity('billing')->causedBy($by)->withProperties(['month' => $month, 'rows' => $rows->count()])->event('teacher_payouts_exported')->log('Teacher payouts exported for the bank');

        return (string) stream_get_contents($out);
    }

    /** @param  array<string, mixed>  $data */
    public function saveBank(TeacherProfile $t, array $data): void
    {
        $v = Validator::make($data, [
            'holder' => ['required', 'string', 'max:120'],
            'bank' => ['required', 'string', 'max:60'],
            'branch_code' => ['required', 'regex:/^[0-9]{6}$/'],
            'account_type' => ['required', 'in:cheque,savings,transmission'],
            'account_number' => ['required', 'regex:/^[0-9]{6,16}$/'],
        ], ['branch_code.regex' => 'Enter the 6-digit branch code.', 'account_number.regex' => 'Enter the account number (numbers only).'])->validate();
        DB::table('teacher_bank_accounts')->updateOrInsert(['teacher_profile_id' => $t->id], ['holder' => $v['holder'], 'bank' => $v['bank'], 'branch_code' => $v['branch_code'], 'account_type' => $v['account_type'],
            'account_number_encrypted' => Crypt::encryptString($v['account_number']), 'last4' => substr($v['account_number'], -4), 'updated_at' => now(), 'created_at' => now()]);
        activity('teachers')->causedBy($t->user)->performedOn($t)->event('teacher_bank_saved')->log('Teacher bank details saved');
    }

    /** @return array<string, mixed> */
    public function earnings(TeacherProfile $t): array
    {
        $bank = DB::table('teacher_bank_accounts')->where('teacher_profile_id', $t->id)->first();
        $pending = Lesson::query()->where('teacher_profile_id', $t->id)->whereIn('status', ['completed', 'disputed'])->get();
        $released = Lesson::query()->where('teacher_profile_id', $t->id)->where('status', 'released')->whereNull('payout_id')->get();

        return [
            'bank' => $bank === null ? null : ['holder' => $bank->holder, 'bank' => $bank->bank, 'branch_code' => $bank->branch_code, 'account_type' => $bank->account_type, 'last4' => $bank->last4],
            'waiting_cents' => (int) $pending->sum(fn (Lesson $l): int => $this->net($l)),
            'released_cents' => (int) $released->sum(fn (Lesson $l): int => $this->net($l)),
            'payouts' => DB::table('teacher_payouts')->where('teacher_profile_id', $t->id)->orderByDesc('month')->limit(24)->get()
                ->map(fn (object $p): array => ['month' => $p->month, 'lessons' => (int) $p->lessons, 'net_cents' => (int) $p->net_cents, 'status' => $p->status, 'paid_at' => $p->paid_at !== null ? substr((string) $p->paid_at, 0, 10) : null])->all(),
        ];
    }

    private function release(Lesson $l, ?User $by): void
    {
        $l->forceFill(['status' => 'released', 'released_at' => now()])->save();
        activity('lessons')->causedBy($by)->performedOn($l)->withProperties(['net' => $this->net($l)])->event('lesson_released')->log('Lesson released to the teacher');
    }
}
