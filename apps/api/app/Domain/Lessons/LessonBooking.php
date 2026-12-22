<?php

declare(strict_types=1);

namespace App\Domain\Lessons;

use App\Domain\Family\Approvals;
use App\Domain\Notifications\Notifier;
use App\Domain\Platform\PlatformSettings;
use App\Domain\Progress\LearningDays;
use App\Domain\Wallet\FamilyWallet;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Lesson;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Ask a Teacher booking (Sprint 17A, S17-1 to S17-3).
 *
 * Approved teachers set weekly hours in South African time. Learners book
 * 30- or 60-minute lessons from free slots 12 hours to 4 weeks ahead. Under
 * 13 the booking becomes an approval request for the parent and the slot is
 * held for 24 hours; from 13 it is booked at once. Either way the lesson
 * price is held from the family lesson wallet before it is confirmed.
 */
final class LessonBooking
{
    public const MINUTES = [30, 60];

    public const MIN_LEAD_HOURS = 12;

    public const MAX_AHEAD_DAYS = 28;

    public const APPROVAL_AGE = 13;

    public const CANCEL_FREE_HOURS = 24;

    /** Statuses that occupy a slot. */
    public const BUSY = ['awaiting_parent', 'confirmed'];

    public function __construct(
        private readonly FamilyWallet $wallet,
        private readonly Notifier $notifier,
        private readonly PlatformSettings $settings,
    ) {}

    /**
     * @param  list<array{weekday: int, start: string, end: string}>  $windows  "16:00" style times
     */
    public function setAvailability(TeacherProfile $teacher, array $windows): void
    {
        Validator::make(['windows' => $windows], [
            'windows' => ['present', 'array', 'max:40'],
            'windows.*.weekday' => ['required', 'integer', 'between:1,7'],
            'windows.*.start' => ['required', 'date_format:H:i'],
            'windows.*.end' => ['required', 'date_format:H:i'],
        ])->validate();
        $rows = [];
        foreach ($windows as $i => $w) {
            $start = $this->minute($w['start']);
            $end = $this->minute($w['end']);
            if ($end - $start < 30 || $start % 30 !== 0 || $end % 30 !== 0) {
                throw ValidationException::withMessages(["windows.{$i}" => 'Use whole or half hours, at least 30 minutes long.']);
            }
            $rows[] = ['teacher_profile_id' => $teacher->id, 'weekday' => (int) $w['weekday'], 'start_minute' => $start, 'end_minute' => $end];
        }
        DB::transaction(function () use ($teacher, $rows): void {
            DB::table('teacher_availability')->where('teacher_profile_id', $teacher->id)->delete();
            DB::table('teacher_availability')->insert($rows);
        });
        activity('teachers')->causedBy($teacher->user)->performedOn($teacher)->withProperties(['windows' => count($rows)])->event('teacher_availability_saved')->log('Teacher hours saved');
    }

    /** @return list<array{weekday: int, start: string, end: string}> */
    public function availability(TeacherProfile $teacher): array
    {
        return DB::table('teacher_availability')->where('teacher_profile_id', $teacher->id)->orderBy('weekday')->orderBy('start_minute')->get()
            ->map(fn (object $r): array => ['weekday' => (int) $r->weekday, 'start' => $this->clock((int) $r->start_minute), 'end' => $this->clock((int) $r->end_minute)])->all();
    }

    /**
     * Free start times (ISO, SAST) for a lesson length over the next days.
     *
     * @return list<string>
     */
    public function slots(TeacherProfile $teacher, int $minutes, int $days = 14): array
    {
        $zone = LearningDays::ZONE;
        $earliest = now($zone)->addHours(self::MIN_LEAD_HOURS);
        $windows = DB::table('teacher_availability')->where('teacher_profile_id', $teacher->id)->get()->groupBy('weekday');
        $busy = Lesson::query()->where('teacher_profile_id', $teacher->id)->whereIn('status', self::BUSY)->where('starts_at', '>=', now()->subHour())
            ->get(['starts_at', 'minutes', 'status', 'hold_expires_at'])
            ->reject(fn (Lesson $l): bool => $l->status === 'awaiting_parent' && $l->hold_expires_at !== null && $l->hold_expires_at->isPast())
            ->map(fn (Lesson $l): array => [$l->starts_at->getTimestamp(), $l->starts_at->getTimestamp() + $l->minutes * 60])->all();
        $out = [];
        for ($d = 0; $d <= min($days, self::MAX_AHEAD_DAYS); $d++) {
            $day = now($zone)->startOfDay()->addDays($d);
            foreach ($windows[$day->isoWeekday()] ?? [] as $w) {
                for ($m = (int) $w->start_minute; $m + $minutes <= (int) $w->end_minute; $m += 30) {
                    $start = $day->copy()->addMinutes($m);
                    if ($start->lt($earliest)) {
                        continue;
                    }
                    $a = $start->getTimestamp();
                    $b = $a + $minutes * 60;
                    if (collect($busy)->contains(fn (array $x): bool => $a < $x[1] && $b > $x[0])) {
                        continue;
                    }
                    $out[] = $start->toIso8601String();
                }
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Approved teachers matching the filters, for a learner's grade by default.
     *
     * @param  array{subject?: string|null, language?: string|null, max_rate?: int|null, q?: string|null, any_grade?: bool}  $f
     * @return list<array<string, mixed>>
     */
    public function search(LearnerProfile $learner, array $f): array
    {
        $grade = Grade::query()->whereKey($learner->grade_id)->value('code');
        $q = TeacherProfile::query()->where('status', 'approved')->where('kind', 'teacher');
        if (! ($f['any_grade'] ?? false) && $grade !== null) {
            $q->whereJsonContains('grades', $grade);
        }
        if (($f['subject'] ?? null) !== null) {
            $q->whereJsonContains('subjects', $f['subject']);
        }
        if (($f['language'] ?? null) !== null) {
            $q->whereJsonContains('languages', $f['language']);
        }
        if (($f['max_rate'] ?? null) !== null) {
            $q->where('hourly_rate', '<=', $f['max_rate']);
        }
        $term = trim((string) ($f['q'] ?? ''));
        if ($term !== '') {
            $q->where(fn ($w) => $w->where('display_name', 'ilike', '%'.mb_substr($term, 0, 60).'%')->orWhere('bio', 'ilike', '%'.mb_substr($term, 0, 60).'%'));
        }
        $taught = Lesson::query()->whereIn('status', ['completed', 'released'])->selectRaw('teacher_profile_id, count(*) as n')->groupBy('teacher_profile_id')->pluck('n', 'teacher_profile_id');
        $rows = $q->limit(60)->get()->map(function (TeacherProfile $t) use ($taught): array {
            $next = $this->slots($t, 30, 7)[0] ?? null;

            return $this->card($t) + ['lessons_taught' => (int) ($taught[$t->id] ?? 0), 'next_free' => $next];
        })->all();
        usort($rows, fn (array $a, array $b): int => [$a['next_free'] === null, $a['next_free'] ?? '', $a['name']] <=> [$b['next_free'] === null, $b['next_free'] ?? '', $b['name']]);

        return $rows;
    }

    /** @return array<string, mixed> */
    public function card(TeacherProfile $t): array
    {
        $subjects = Subject::query()->whereIn('code', $t->subjects ?? [])->pluck('name', 'code');

        return ['id' => $t->id, 'name' => (string) $t->display_name, 'bio' => $t->bio, 'subjects' => collect($t->subjects ?? [])->map(fn (string $c): array => ['code' => $c, 'name' => (string) ($subjects[$c] ?? $c)])->values()->all(),
            'grades' => $t->grades ?? [], 'languages' => $t->languages ?? [], 'province' => $t->province, 'hourly_rate' => (int) $t->hourly_rate,
            'price_30' => $this->price($t, 30), 'price_60' => $this->price($t, 60), 'initials' => collect(explode(' ', (string) $t->display_name))->map(fn (string $p): string => mb_substr($p, 0, 1))->filter()->take(2)->implode(''),
            'rating' => app(LessonReviews::class)->summary($t), 'on_duty' => $t->on_duty_until !== null && $t->on_duty_until->isFuture()];
    }

    public function price(TeacherProfile $t, int $minutes): int
    {
        return intdiv((int) $t->hourly_rate * 100 * $minutes, 60);
    }

    public function book(LearnerProfile $learner, User $by, bool $byLearner, TeacherProfile $teacher, string $subjectCode, string $startsAt, int $minutes, ?string $note, ?string $lumSummary = null): Lesson
    {
        if ($teacher->status !== 'approved') {
            abort(404);
        }
        if (! in_array($minutes, self::MINUTES, true)) {
            throw ValidationException::withMessages(['minutes' => 'Choose 30 or 60 minutes.']);
        }
        if (! in_array($subjectCode, $teacher->subjects ?? [], true)) {
            throw ValidationException::withMessages(['subject' => 'This teacher doesn’t teach that subject.']);
        }
        $start = Carbon::parse($startsAt)->setTimezone(LearningDays::ZONE);
        if (! in_array($start->toIso8601String(), $this->slots($teacher, $minutes, self::MAX_AHEAD_DAYS), true)) {
            throw ValidationException::withMessages(['starts_at' => 'That time isn’t free any more. Choose another.']);
        }
        // Under 13, a booking made in the child's own session waits for the grown-up.
        $needsParent = $learner->age() < self::APPROVAL_AGE && $byLearner;

        return $this->place($learner, $by, $teacher, ['kind' => 'lesson', 'subject_id' => Subject::query()->where('code', $subjectCode)->value('id')], $start, $minutes, $note, $lumSummary, $needsParent);
    }

    /**
     * Creates the booking (a lesson, or a mentoring session from Sprint 20B), holds the price unless a grown-up must approve first.
     *
     * @param  array{kind: string, subject_id?: mixed, focus?: string|null}  $what
     */
    public function place(LearnerProfile $learner, User $by, TeacherProfile $teacher, array $what, Carbon $start, int $minutes, ?string $note, ?string $lumSummary, bool $needsParent): Lesson
    {
        $payer = $learner->guardian ?? throw ValidationException::withMessages(['wallet' => 'A grown-up needs to set up the lesson wallet first.']);
        $lesson = DB::transaction(function () use ($learner, $by, $teacher, $what, $start, $minutes, $note, $lumSummary, $payer, $needsParent): Lesson {
            DB::table('teacher_profiles')->where('id', $teacher->id)->lockForUpdate()->first();
            $lesson = Lesson::query()->create($what + [
                'teacher_profile_id' => $teacher->id, 'learner_profile_id' => $learner->id, 'booked_by_user_id' => $by->id, 'payer_user_id' => $payer->id,
                'starts_at' => $start->copy()->utc(), 'minutes' => $minutes,
                'price_cents' => $this->price($teacher, $minutes), 'commission_percent' => $this->settings->int('teacher_commission_percent'),
                'status' => $needsParent ? 'awaiting_parent' : 'confirmed', 'note' => $note !== null ? mb_substr($note, 0, 500) : null, 'lum_summary' => $lumSummary,
                'hold_expires_at' => $needsParent ? now()->addHours(24) : null,
            ]);
            if (! $needsParent) {
                $this->wallet->hold($payer, $lesson);
            }

            return $lesson;
        });

        $when = $this->when($lesson);
        activity('lessons')->causedBy($by)->performedOn($lesson)->withProperties(['teacher' => $teacher->id, 'status' => $lesson->status])->event('lesson_booked')->log('Lesson booked');
        if ($needsParent) {
            $approval = app(Approvals::class)->request($learner, $by, 'lesson', ['lesson' => $lesson->uuid]);
            $lesson->forceFill(['approval_uuid' => $approval->uuid])->save();
        } else {
            $this->confirmed($lesson, $when);
        }

        return $lesson->refresh();
    }

    /** Parent's answer to an under-13 booking request (from Approvals). */
    public function parentDecided(string $lessonUuid, User $parent, bool $approve): void
    {
        $lesson = Lesson::query()->where('uuid', $lessonUuid)->firstOrFail();
        if ($lesson->status !== 'awaiting_parent') {
            throw ValidationException::withMessages(['approval' => 'This lesson request has expired or was already answered.']);
        }
        if (! $approve) {
            $lesson->forceFill(['status' => 'cancelled', 'cancelled_by_user_id' => $parent->id, 'cancel_reason' => 'Not approved by a grown-up', 'cancelled_at' => now()])->save();

            return;
        }
        if ($lesson->hold_expires_at !== null && $lesson->hold_expires_at->isPast()) {
            throw ValidationException::withMessages(['approval' => 'This request expired. Ask your child to choose a new time.']);
        }
        $this->wallet->hold($parent, $lesson);
        $lesson->forceFill(['status' => 'confirmed', 'hold_expires_at' => null])->save();
        $this->confirmed($lesson, $this->when($lesson));
    }

    /**
     * Cancels a lesson. Learner side 24 hours or more ahead, or the teacher at
     * any time: the money goes back to the wallet. Learner side later than
     * that: the teacher is still paid (released after the lesson time).
     */
    public function cancel(Lesson $lesson, User $by, string $who, ?string $reason): void
    {
        if (! in_array($lesson->status, self::BUSY, true)) {
            throw ValidationException::withMessages(['lesson' => 'This lesson can’t be cancelled now.']);
        }
        if ($lesson->starts_at->isPast()) {
            throw ValidationException::withMessages(['lesson' => 'This lesson has already started.']);
        }
        $free = $who === 'teacher' || $lesson->status === 'awaiting_parent' || $lesson->starts_at->diffInHours(now(), true) >= self::CANCEL_FREE_HOURS;
        DB::transaction(function () use ($lesson, $by, $reason, $free, $who): void {
            $lesson->forceFill(['status' => 'cancelled', 'cancelled_by_user_id' => $by->id, 'cancel_reason' => $reason !== null ? mb_substr($reason, 0, 300) : null, 'cancelled_at' => now()])->save();
            if ($free) {
                $this->wallet->refund($lesson, $who === 'teacher' ? 'Teacher cancelled' : 'Lesson cancelled');
            } else {
                // Late cancellation: the lesson is treated as taught and released after its time (17B).
                $lesson->forceFill(['status' => 'completed', 'ended_at' => $lesson->endsAt(), 'dispute_until' => $lesson->endsAt()->addHours(48)])->save();
            }
        });
        activity('lessons')->causedBy($by)->performedOn($lesson)->withProperties(['who' => $who, 'refunded' => $free])->event('lesson_cancelled')->log('Lesson cancelled');
        $when = $this->when($lesson);
        $msg = ['title' => "Lesson cancelled: {$when}", 'body' => ($who === 'teacher' ? 'The teacher cancelled. ' : '').($free ? 'The money is back in the lesson wallet.' : 'This was less than 24 hours before, so the lesson is still paid.'), 'url' => '/parent'];
        if ($lesson->payer_user_id !== null && ($payer = User::query()->find($lesson->payer_user_id)) !== null) {
            $this->notifier->send($payer, 'lesson_update', $msg);
        }
        $this->notifier->send($lesson->learner, 'lesson_update', $msg + ['url' => '/learn/teachers']);
        if ($who !== 'teacher') {
            $this->notifier->send($lesson->teacher->user, 'lesson_update', ['title' => "Lesson cancelled: {$when}", 'body' => "{$lesson->learner->first_name}’s lesson was cancelled.", 'url' => '/teach']);
        }
    }

    /** Requests nobody answered in 24 hours lapse (scheduled). */
    public function sweep(): int
    {
        return Lesson::query()->where('status', 'awaiting_parent')->where('hold_expires_at', '<', now())
            ->update(['status' => 'cancelled', 'cancel_reason' => 'No answer from a grown-up within 24 hours', 'cancelled_at' => now(), 'updated_at' => now()]);
    }

    /** @return array<string, mixed> */
    public function view(Lesson $l): array
    {
        $l->loadMissing(['teacher', 'learner', 'subject']);
        $start = $l->starts_at->copy()->setTimezone(LearningDays::ZONE);

        return ['uuid' => $l->uuid, 'kind' => $l->kind ?? 'lesson', 'status' => $l->status, 'can_review' => app(LessonReviews::class)->canReview($l), 'starts_at' => $start->toIso8601String(), 'ends_at' => $l->endsAt()->setTimezone(LearningDays::ZONE)->toIso8601String(), 'minutes' => $l->minutes,
            'subject' => $l->topicLabel(), 'focus' => $l->focus, 'notes' => $l->notes !== null ? ['summary' => $l->notes->summary, 'next_steps' => $l->notes->next_steps, 'links' => $l->notes->links ?? [], 'written_at' => $l->notes->created_at->toIso8601String()] : null, 'teacher' => ['id' => $l->teacher->id, 'name' => (string) $l->teacher->display_name], 'learner' => ['uuid' => $l->learner->uuid, 'first_name' => $l->learner->first_name],
            'price_cents' => $l->price_cents, 'note' => $l->note, 'lum_summary' => $l->lum_summary, 'paid' => $l->paid,
            'can_cancel' => in_array($l->status, self::BUSY, true) && $l->starts_at->isFuture(), 'free_cancel' => $l->status === 'awaiting_parent' || $l->starts_at->diffInHours(now(), true) >= self::CANCEL_FREE_HOURS,
            'joinable_from' => $l->starts_at->copy()->subMinutes(10)->setTimezone(LearningDays::ZONE)->toIso8601String(), 'can_join' => $l->status === 'confirmed' && now()->gte($l->starts_at->copy()->subMinutes(10)) && now()->lt($l->endsAt()), 'has_recording' => $l->recording_status === 'ready',
            'dispute_until' => $l->dispute_until?->setTimezone(LearningDays::ZONE)->toIso8601String(), 'disputed' => $l->disputed_at !== null, 'cancel_reason' => $l->cancel_reason];
    }

    /** @return array{upcoming: list<array<string, mixed>>, past: list<array<string, mixed>>} */
    public function forLearner(LearnerProfile $learner): array
    {
        return $this->split(Lesson::query()->where('learner_profile_id', $learner->id));
    }

    /** @return array{upcoming: list<array<string, mixed>>, past: list<array<string, mixed>>} */
    public function forTeacher(TeacherProfile $teacher): array
    {
        return $this->split(Lesson::query()->where('teacher_profile_id', $teacher->id)->where('status', '!=', 'awaiting_parent'));
    }

    /**
     * @param  Builder<Lesson>  $q
     * @return array{upcoming: list<array<string, mixed>>, past: list<array<string, mixed>>}
     */
    private function split($q): array
    {
        $all = $q->with(['teacher', 'learner', 'subject', 'notes'])->where('starts_at', '>=', now()->subDays(120))->orderBy('starts_at')->limit(200)->get();
        $upcoming = $all->filter(fn (Lesson $l): bool => in_array($l->status, self::BUSY, true) && $l->endsAt()->isFuture());

        return ['upcoming' => $upcoming->map(fn (Lesson $l): array => $this->view($l))->values()->all(),
            'past' => $all->diff($upcoming)->sortByDesc('starts_at')->map(fn (Lesson $l): array => $this->view($l))->values()->all()];
    }

    private function confirmed(Lesson $lesson, string $when): void
    {
        $lesson->loadMissing(['teacher.user', 'learner', 'subject']);
        $price = 'R'.number_format($lesson->price_cents / 100, 2, '.', ' ');
        if ($lesson->payer_user_id !== null && ($payer = User::query()->find($lesson->payer_user_id)) !== null) {
            $money = $lesson->price_cents > 0 ? " {$price} is held from the lesson wallet." : ' It’s free: the mentor volunteers.';
            $this->notifier->send($payer, 'lesson_update', ['title' => "{$lesson->learner->first_name} booked ".($lesson->kind === 'mentoring' ? 'a mentoring session' : 'a lesson').": {$when}", 'body' => "{$lesson->topicLabel()} with {$lesson->teacher->display_name}.{$money}", 'url' => '/parent']);
        }
        $back = $lesson->kind === 'mentoring' ? '/learn/mentors' : '/learn/teachers';
        $this->notifier->send($lesson->learner, 'lesson_update', ['title' => ($lesson->kind === 'mentoring' ? 'Mentoring booked' : 'Lesson booked').": {$when}", 'body' => "{$lesson->topicLabel()} with {$lesson->teacher->display_name}.", 'url' => $back]);
        $this->notifier->send($lesson->teacher->user, 'lesson_update', ['title' => ($lesson->kind === 'mentoring' ? 'New mentoring session' : 'New lesson').": {$when}", 'body' => "{$lesson->topicLabel()} with {$lesson->learner->first_name}.", 'url' => '/teach']);
    }

    private function when(Lesson $l): string
    {
        return $l->starts_at->copy()->setTimezone(LearningDays::ZONE)->format('D j M, H:i');
    }

    private function minute(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));

        return $h * 60 + $m;
    }

    private function clock(int $minute): string
    {
        return sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60);
    }
}
