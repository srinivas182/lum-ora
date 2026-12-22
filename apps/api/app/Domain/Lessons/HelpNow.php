<?php

declare(strict_types=1);

namespace App\Domain\Lessons;

use App\Domain\Learners\AgeWorld;
use App\Domain\Notifications\Notifier;
use App\Domain\Platform\PlatformSettings;
use App\Domain\Wallet\FamilyWallet;
use App\Models\HelpRequest;
use App\Models\LearnerProfile;
use App\Models\Lesson;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Help Now (Sprint 18A, S18-1): a learner asks, every on-duty teacher who
 * teaches that subject and grade is told, and the first to accept gets a
 * 15-minute session in the lesson room. Nobody accepts in 3 minutes → the
 * request lapses and nothing is charged. The price (HQ → Settings) is held
 * from the family wallet on acceptance; release and payouts are as for lessons.
 */
final class HelpNow
{
    public const MINUTES = 15;

    public const WAIT_MINUTES = 3;

    public const DUTY_HOURS = 4;

    public function __construct(
        private readonly PlatformSettings $settings,
        private readonly FamilyWallet $wallet,
        private readonly Notifier $notifier,
        private readonly LessonBooking $booking,
    ) {}

    public function priceCents(): int
    {
        return $this->settings->int('help_now_price') * 100;
    }

    /** On duty until 4 hours from now, or off. */
    public function setDuty(TeacherProfile $t, bool $on): ?string
    {
        $t->forceFill(['on_duty_until' => $on ? now()->addHours(self::DUTY_HOURS) : null])->save();

        return $t->on_duty_until?->toIso8601String();
    }

    public function onDuty(TeacherProfile $t): bool
    {
        return $t->status === 'approved' && $t->on_duty_until !== null && $t->on_duty_until->isFuture();
    }

    /** Ages 8+; under 13 only when the parent has switched Help Now on. */
    public function allowed(LearnerProfile $learner): bool
    {
        return $learner->world() !== AgeWorld::Little && ($learner->age() >= LessonBooking::APPROVAL_AGE || $learner->help_now_allowed);
    }

    /** How many on-duty teachers could take a request in this subject now. */
    public function available(LearnerProfile $learner, ?string $subjectCode = null): int
    {
        return $this->onDutyFor($learner, $subjectCode)->count();
    }

    /**
     * Subjects someone on duty can help with now, for this learner's grade.
     *
     * @return list<array{code: string, name: string}>
     */
    public function subjectsNow(LearnerProfile $learner): array
    {
        $codes = $this->onDutyFor($learner, null)->flatMap(fn (TeacherProfile $t): array => $t->subjects ?? [])->unique()->values()->all();

        return Subject::query()->whereIn('code', $codes)->orderBy('name')->get(['code', 'name'])->map(fn (Subject $s): array => ['code' => (string) $s->code, 'name' => (string) $s->name])->values()->all();
    }

    public function ask(LearnerProfile $learner, User $by, string $subjectCode, string $question, ?string $lumSummary): HelpRequest
    {
        if (! $this->allowed($learner)) {
            throw ValidationException::withMessages(['help' => 'Ask a grown-up to switch Help Now on for you.']);
        }
        $subject = Subject::query()->where('code', $subjectCode)->first() ?? throw ValidationException::withMessages(['subject' => 'Choose a subject.']);
        $payer = $learner->guardian ?? throw ValidationException::withMessages(['help' => 'A grown-up needs to set up the family account first.']);
        if ($this->wallet->balance($payer) < $this->priceCents()) {
            throw ValidationException::withMessages(['wallet' => sprintf('Help Now costs R%d and the lesson wallet is short. Ask a grown-up to top it up.', $this->priceCents() / 100)]);
        }
        $this->sweep();
        if (HelpRequest::query()->where('learner_profile_id', $learner->id)->where('status', 'open')->exists()) {
            throw ValidationException::withMessages(['help' => 'You already asked. A teacher will answer in a moment.']);
        }
        $teachers = $this->onDutyFor($learner, $subjectCode);
        if ($teachers->isEmpty()) {
            throw ValidationException::withMessages(['help' => 'No teacher is on duty for this subject right now. Try again later or book a lesson.']);
        }
        $req = HelpRequest::query()->create(['learner_profile_id' => $learner->id, 'requested_by_user_id' => $by->id, 'subject_id' => $subject->id,
            'question' => mb_substr($question, 0, 1000), 'lum_summary' => $lumSummary !== null && trim($lumSummary) !== '' ? mb_substr(trim($lumSummary), 0, 1500) : null,
            'status' => 'open', 'expires_at' => now()->addMinutes(self::WAIT_MINUTES)]);
        $grade = (string) $learner->grade?->code;
        foreach ($teachers as $t) {
            $this->notifier->send($t->user, 'help_request', ['title' => 'Help Now: '.$subject->name.', Grade '.$grade, 'body' => mb_substr($question, 0, 140), 'url' => '/teach']);
        }

        return $req;
    }

    /**
     * Open requests this teacher could take (they must be on duty).
     *
     * @return list<array<string, mixed>>
     */
    public function openFor(TeacherProfile $t): array
    {
        if (! $this->onDuty($t)) {
            return [];
        }
        $this->sweep();

        return HelpRequest::query()->with(['learner.grade', 'subject'])->where('status', 'open')->where('expires_at', '>', now())->orderBy('id')->get()
            ->filter(fn (HelpRequest $r): bool => $this->teaches($t, $r->subject->code, (string) $r->learner->grade?->code))
            ->map(fn (HelpRequest $r): array => ['uuid' => $r->uuid, 'subject' => $r->subject->name, 'grade' => (string) $r->learner->grade?->code, 'first_name' => $r->learner->first_name,
                'question' => $r->question, 'lum_summary' => $r->lum_summary, 'expires_at' => $r->expires_at->toIso8601String(), 'net_cents' => (int) round($this->priceCents() * (100 - $this->settings->int('teacher_commission_percent')) / 100)])
            ->values()->all();
    }

    /** First to accept gets it: the request row is locked so two teachers can't both win. */
    public function accept(TeacherProfile $t, HelpRequest $req): Lesson
    {
        if (! $this->onDuty($t)) {
            throw ValidationException::withMessages(['help' => 'Go on duty first.']);
        }
        $req->loadMissing(['learner.grade', 'subject']);
        if (! $this->teaches($t, $req->subject->code, (string) $req->learner->grade?->code)) {
            abort(404);
        }
        if (Lesson::query()->where('teacher_profile_id', $t->id)->where('status', 'confirmed')->where('starts_at', '<', now()->addMinutes(self::MINUTES))->where('starts_at', '>', now()->subHours(3))->get()->contains(fn (Lesson $l): bool => $l->endsAt()->isFuture())) {
            throw ValidationException::withMessages(['help' => 'You have a lesson now. Finish it first.']);
        }

        $lesson = DB::transaction(function () use ($t, $req): Lesson {
            $fresh = HelpRequest::query()->whereKey($req->id)->lockForUpdate()->firstOrFail();
            if ($fresh->status !== 'open' || $fresh->expires_at->isPast()) {
                throw ValidationException::withMessages(['help' => 'Another teacher took this one, or it has closed.']);
            }
            $learner = $req->learner;
            $lesson = Lesson::query()->create(['kind' => 'help_now', 'teacher_profile_id' => $t->id, 'learner_profile_id' => $learner->id, 'booked_by_user_id' => $fresh->requested_by_user_id,
                'payer_user_id' => $learner->guardian_user_id, 'subject_id' => $fresh->subject_id, 'starts_at' => now(), 'minutes' => self::MINUTES, 'price_cents' => $this->priceCents(),
                'commission_percent' => $this->settings->int('teacher_commission_percent'), 'status' => 'confirmed', 'note' => $fresh->question, 'lum_summary' => $fresh->lum_summary]);
            $payer = $learner->guardian;
            if ($payer === null) {
                throw ValidationException::withMessages(['help' => 'This family has no paying grown-up.']);
            }
            $this->wallet->hold($payer, $lesson);
            $fresh->forceFill(['status' => 'matched', 'lesson_id' => $lesson->id, 'matched_at' => now()])->save();

            return $lesson;
        });

        $learner = $req->learner;
        $this->notifier->send($learner, 'lesson_update', ['title' => (string) $t->display_name.' is ready to help', 'body' => 'Join the room now: '.$req->subject->name.'.', 'url' => '/learn/teachers']);
        if ($learner->guardian !== null) {
            $this->notifier->send($learner->guardian, 'lesson_update', ['title' => 'Help Now: '.$learner->first_name.' is with '.(string) $t->display_name, 'body' => sprintf('A 15-minute %s session. R%d is held from the lesson wallet.', $req->subject->name, $this->priceCents() / 100), 'url' => '/parent']);
        }

        return $lesson;
    }

    public function cancel(HelpRequest $req): void
    {
        HelpRequest::query()->whereKey($req->id)->where('status', 'open')->update(['status' => 'cancelled', 'updated_at' => now()]);
    }

    /** Lapses requests nobody took in time (nothing is charged). */
    public function sweep(): int
    {
        return HelpRequest::query()->where('status', 'open')->where('expires_at', '<=', now())->update(['status' => 'expired', 'updated_at' => now()]);
    }

    /** @return array<string, mixed> */
    public function view(HelpRequest $r): array
    {
        $r->loadMissing(['subject', 'lesson']);

        return ['uuid' => $r->uuid, 'status' => $r->status === 'open' && $r->expires_at->isPast() ? 'expired' : $r->status, 'subject' => $r->subject->name, 'question' => $r->question,
            'expires_at' => $r->expires_at->toIso8601String(), 'lesson' => $r->lesson !== null ? $this->booking->view($r->lesson) : null];
    }

    /** @return Collection<int, TeacherProfile> */
    private function onDutyFor(LearnerProfile $learner, ?string $subjectCode): Collection
    {
        $grade = (string) $learner->grade?->code;

        return TeacherProfile::query()->with('user')->where('status', 'approved')->where('kind', 'teacher')->where('on_duty_until', '>', now())->get()
            ->filter(fn (TeacherProfile $t): bool => $subjectCode === null ? in_array($grade, $t->grades ?? [], true) : $this->teaches($t, $subjectCode, $grade))->values();
    }

    private function teaches(TeacherProfile $t, string $subjectCode, string $grade): bool
    {
        return in_array($subjectCode, $t->subjects ?? [], true) && in_array($grade, $t->grades ?? [], true);
    }
}
