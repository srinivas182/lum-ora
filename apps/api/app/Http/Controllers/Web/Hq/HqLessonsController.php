<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Lessons\LessonBooking;
use App\Domain\Lessons\LessonMoney;
use App\Domain\Lessons\LessonReviews;
use App\Domain\Lessons\LessonRoom;
use App\Domain\Progress\LearningDays;
use App\Domain\Wallet\TopUps;
use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ → Lessons (Sprint 17B): disputed lessons to settle, monthly teacher
 * payouts (build, export for the bank, mark paid) and payments received by
 * EFT credited to a family's lesson wallet. Finance (admin) only.
 */
final class HqLessonsController extends Controller
{
    public function __construct(private readonly LessonMoney $money, private readonly LessonBooking $booking) {}

    public function index(Request $request): Response
    {
        Gate::authorize('hq.payments');
        $month = $request->query('month');

        return Inertia::render('hq/Lessons', [
            'disputes' => Lesson::query()->with(['teacher', 'learner', 'subject'])->where('status', 'disputed')->orderBy('disputed_at')->get()
                ->map(fn (Lesson $l): array => $this->booking->view($l) + ['recording_url' => app(LessonRoom::class)->recordingUrl($l), 'dispute_reason' => $l->dispute_reason, 'disputed_at' => $l->disputed_at?->toDateTimeString()]),
            'payouts' => $this->money->payouts(is_string($month) && preg_match('/^\d{4}-\d{2}$/', $month) === 1 ? $month : null),
            'reviews' => app(LessonReviews::class)->pending(),
            'months' => DB::table('teacher_payouts')->distinct()->orderByDesc('month')->limit(24)->pluck('month'),
            'month' => $month,
            'totals' => [
                'held_cents' => (int) Lesson::query()->whereIn('status', ['confirmed', 'completed', 'disputed'])->where('paid', true)->sum('price_cents'),
                'to_pay_cents' => (int) DB::table('teacher_payouts')->where('status', 'pending')->sum('net_cents'),
                'this_month' => now(LearningDays::ZONE)->format('Y-m'),
            ],
        ]);
    }

    public function resolve(Request $request, Lesson $lesson): RedirectResponse
    {
        Gate::authorize('hq.payments');
        $data = $request->validate(['outcome' => ['required', 'in:refund,release'], 'note' => ['required', 'string', 'max:500']]);
        $this->money->resolve($lesson, $data['outcome'], $data['note'], $this->staff($request));

        return back()->with('status', $data['outcome'] === 'refund' ? 'Refunded to the family’s lesson wallet.' : 'Released to the teacher.');
    }

    public function build(Request $request): RedirectResponse
    {
        Gate::authorize('hq.payments');
        $month = (string) $request->validate(['month' => ['required', 'regex:/^\d{4}-\d{2}$/']])['month'];
        $n = $this->money->buildPayouts($month);

        return back()->with('status', "{$n} payout(s) built for {$month}.");
    }

    public function export(Request $request, string $month): HttpResponse
    {
        Gate::authorize('hq.payments');
        abort_unless(preg_match('/^\d{4}-\d{2}$/', $month) === 1, 404);

        return response($this->money->csv($month, $this->staff($request)), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"lumora-teacher-payouts-{$month}.csv\"", 'Cache-Control' => 'no-store, private']);
    }

    public function paid(Request $request, int $payout): RedirectResponse
    {
        Gate::authorize('hq.payments');
        $this->money->markPaid($payout, (string) $request->validate(['reference' => ['required', 'string', 'max:60']])['reference'], $this->staff($request));

        return back()->with('status', 'Marked paid and the teacher has been told.');
    }

    /** Sprint 18A: approve or hide a review comment (stars always count). */
    public function review(Request $request, int $review, LessonReviews $reviews): RedirectResponse
    {
        $by = $request->user();
        abort_unless($by instanceof User, 401);
        $reviews->decide($review, (bool) $request->validate(['approve' => ['required', 'boolean']])['approve'], $by);

        return back()->with('status', 'Review updated.');
    }

    public function credit(Request $request, TopUps $topups): RedirectResponse
    {
        Gate::authorize('hq.payments');
        $data = $request->validate(['contact' => ['required', 'string', 'max:191'], 'amount' => ['required', 'numeric', 'min:1'], 'reference' => ['required', 'string', 'max:120']]);
        $parent = User::query()->where('email', $data['contact'])->orWhere('phone', $data['contact'])->first();
        abort_if($parent === null || ! $parent->hasRole('parent'), 422, 'No parent account with that e-mail or phone number.');
        $topups->manual($parent, (int) round((float) $data['amount'] * 100), $data['reference'], $this->staff($request));

        return back()->with('status', "Added R{$data['amount']} to {$parent->name}’s lesson wallet.");
    }

    private function staff(Request $request): User
    {
        $u = $request->user();
        abort_unless($u instanceof User, 403);

        return $u;
    }
}
