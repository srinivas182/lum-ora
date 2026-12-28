<?php

declare(strict_types=1);

namespace App\Domain\Family;

use App\Domain\Competitions\Competitions;
use App\Domain\Curriculum\LearnerSubjects;
use App\Domain\Lessons\LessonBooking;
use App\Domain\Notifications\Notifier;
use App\Domain\Partners\Placements;
use App\Domain\Plan\PlanGenerator;
use App\Domain\Talks\CareerTalks;
use App\Models\CareerTalk;
use App\Models\LearnerProfile;
use App\Models\OpportunityApplication;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Changes a learner asks for and a parent decides (Sprint 6D): FET subject
 * changes (locked after the first choice, Sprint 3) and plan upgrades a teen
 * asks for. One pending request of each kind per learner.
 */
final class Approvals
{
    public function __construct(private readonly LearnerSubjects $subjects, private readonly Notifier $notifier) {}

    /** @param  array<string, mixed>  $payload */
    public function request(LearnerProfile $learner, User $by, string $kind, array $payload): object
    {
        if ($kind === 'subjects') {
            // Check the choice is valid now, without saving it.
            DB::beginTransaction();
            try {
                $this->subjects->choose($learner, array_values(array_map('strval', (array) $payload['codes'])), $by, true);
            } finally {
                DB::rollBack();
            }
        }
        if (! in_array($kind, ['lesson', 'competition', 'opportunity', 'talk'], true)) { // several lesson (17A) or competition (19C) requests can wait at once
            DB::table('approvals')->where('learner_profile_id', $learner->id)->where('kind', $kind)->where('status', 'pending')->update(['status' => 'cancelled', 'updated_at' => now()]);
        }
        $uuid = (string) Str::uuid();
        DB::table('approvals')->insert(['uuid' => $uuid, 'learner_profile_id' => $learner->id, 'requested_by' => $by->id, 'kind' => $kind, 'payload' => json_encode($payload), 'created_at' => now(), 'updated_at' => now()]);
        if ($learner->guardian !== null) {
            $what = match ($kind) {
                'subjects' => 'change their subjects',
                'lesson' => 'book a lesson or mentoring session',
                'competition' => 'enter “'.(string) ($payload['title'] ?? 'a competition').'”',
                'opportunity' => 'apply for “'.(string) ($payload['title'] ?? 'an opportunity').'”',
                'talk' => 'join the Career Talk “'.(string) ($payload['title'] ?? '').'”',
                default => 'move to the '.ucfirst((string) ($payload['plan'] ?? 'Premium')).' plan',
            };
            $this->notifier->send($learner->guardian, 'approval_request', ['title' => "{$learner->first_name} asked to {$what}", 'body' => 'Open Lumora to approve or decline.', 'url' => "/parent/children/{$learner->uuid}"]);
        }

        return (object) DB::table('approvals')->where('uuid', $uuid)->first();
    }

    /** @return array{status: string, next: string|null} */
    public function decide(string $uuid, User $parent, bool $approve): array
    {
        $approval = DB::table('approvals')->where('uuid', $uuid)->first();
        $learner = $approval ? LearnerProfile::query()->find($approval->learner_profile_id) : null;
        if ($approval === null || $learner === null || $learner->guardian_user_id !== $parent->id) {
            abort(404);
        }
        if ($approval->status !== 'pending') {
            throw ValidationException::withMessages(['approval' => 'This request has already been answered.']);
        }
        $payload = (array) json_decode((string) $approval->payload, true);
        $next = null;
        if ($approve && $approval->kind === 'subjects') {
            $this->subjects->choose($learner, array_values(array_map('strval', (array) ($payload['codes'] ?? []))), $parent, true);
            if ($learner->onboarded_at !== null) {
                app(PlanGenerator::class)->generate($learner, 'subjects');
            }
        }
        if ($approval->kind === 'lesson') {
            app(LessonBooking::class)->parentDecided((string) ($payload['lesson'] ?? ''), $parent, $approve);
        }
        if ($approval->kind === 'talk') { // Sprint 22A
            app(CareerTalks::class)->parentDecided((string) ($payload['talk'] ?? ''), (int) $approval->learner_profile_id, $approve);
        }
        if ($approval->kind === 'opportunity') { // Sprint 21B
            app(Placements::class)->parentDecided((string) ($payload['application'] ?? ''), $approve);
        }
        if ($approval->kind === 'competition') {
            app(Competitions::class)->parentDecided((string) ($payload['entry'] ?? ''), $approve);
        }
        if ($approve && $approval->kind === 'plan') {
            $next = "/parent/children/{$learner->uuid}?tab=plan"; // the parent pays; nothing is charged here
        }
        $status = $approve ? 'approved' : 'declined';
        DB::table('approvals')->where('id', $approval->id)->update(['status' => $status, 'decided_by' => $parent->id, 'decided_at' => now(), 'updated_at' => now()]);
        activity('family')->causedBy($parent)->performedOn($learner)->event("approval_{$status}")->withProperties(['kind' => $approval->kind])->log("Request {$status}");
        $this->notifier->send($learner, 'approval_decided', [
            'title' => $approve ? 'Your grown-up said yes!' : 'Your grown-up said not now',
            'body' => match ($approval->kind) {
                'subjects' => $approve ? 'Your new subjects are ready.' : 'Your subjects stay the same for now.',
                'lesson' => $approve ? 'Your lesson is booked.' : 'That lesson won’t go ahead.',
                'competition' => $approve ? 'Your entry is in. Good luck!' : 'Your entry wasn’t sent. You can change it and try again.',
                'opportunity' => $approve ? 'Your application is on its way.' : 'Your application wasn’t sent.',
                'talk' => $approve ? 'You’re registered for the Career Talk.' : 'You won’t join this Career Talk.',
                default => $approve ? 'Your grown-up will set up the new plan.' : 'Your plan stays the same for now.',
            },
            'url' => '/learn/me',
        ]);

        return ['status' => $status, 'next' => $next];
    }

    /** @return list<array<string, mixed>> pending requests for a parent's children */
    public function pendingFor(User $parent): array
    {
        return DB::table('approvals')->join('learner_profiles', 'learner_profiles.id', '=', 'approvals.learner_profile_id')
            ->where('learner_profiles.guardian_user_id', $parent->id)->where('approvals.status', 'pending')->orderBy('approvals.id')
            ->get(['approvals.uuid', 'approvals.kind', 'approvals.payload', 'approvals.created_at', 'learner_profiles.uuid as learner', 'learner_profiles.first_name'])
            ->map(fn (object $a): array => ['uuid' => $a->uuid, 'kind' => $a->kind, 'learner' => $a->learner, 'first_name' => $a->first_name,
                'summary' => $this->summary($a->kind, (array) json_decode((string) $a->payload, true)), 'created_at' => (string) $a->created_at])->all();
    }

    /** @param  array<string, mixed>  $payload */
    private function summary(string $kind, array $payload): string
    {
        if ($kind === 'lesson') {
            $l = DB::table('lessons')->join('teacher_profiles', 'teacher_profiles.id', '=', 'lessons.teacher_profile_id')->leftJoin('subjects', 'subjects.id', '=', 'lessons.subject_id')
                ->where('lessons.uuid', (string) ($payload['lesson'] ?? ''))->first(['lessons.kind', 'lessons.focus', 'lessons.starts_at', 'lessons.minutes', 'lessons.price_cents', 'subjects.name as subject', 'teacher_profiles.display_name', 'teacher_profiles.job_title']);
            if ($l === null) {
                return 'A lesson with a teacher';
            }
            $when = Carbon::parse((string) $l->starts_at)->setTimezone('Africa/Johannesburg')->format('D j M H:i');
            $cost = (int) $l->price_cents > 0 ? 'R'.number_format($l->price_cents / 100, 2, '.', ' ').' from the lesson wallet' : 'free (volunteer mentor)';
            if ($l->kind === 'mentoring') { // Sprint 20B
                return sprintf('Mentoring with %s (%s) about “%s”, %s (%d min), %s. Recorded in the Lumora room; no contact details are shared.', $l->display_name, (string) $l->job_title, (string) $l->focus, $when, $l->minutes, $cost);
            }

            return sprintf('%s lesson with %s, %s (%d min), %s', $l->subject, $l->display_name, $when, $l->minutes, $cost);
        }
        if ($kind === 'talk') {
            $t = CareerTalk::query()->where('uuid', (string) ($payload['talk'] ?? ''))->first();

            return $t === null ? 'Join a Career Talk' : sprintf('Join the live Career Talk “%s” with %s%s on %s (%d min). Learners watch and listen only: no camera, microphone or chat. Questions are checked by Lumora before the speaker sees them. The talk is recorded.',
                $t->title, $t->speaker_name, $t->speaker_title ? ' ('.$t->speaker_title.')' : '', $t->starts_at->setTimezone('Africa/Johannesburg')->format('D j M H:i'), $t->minutes);
        }
        if ($kind === 'opportunity') {
            $a = OpportunityApplication::query()->with('opportunity')->where('uuid', (string) ($payload['application'] ?? ''))->first();
            if ($a === null) {
                return 'Apply for job shadowing or an internship';
            }
            $o = $a->opportunity;
            $when = $o->flexible ? 'flexible days in the school holidays' : $o->starts_on?->format('j M').'–'.$o->ends_on?->format('j M Y');

            return sprintf('Apply for %s “%s” at %s (%s, %s, %d day(s), %s–%s). %s will see first name, grade, province and the motivation%s, never contact details. If a place is offered, you get the address and supervisor and decide.',
                $o->type === 'internship' ? 'the internship' : 'job shadowing', $o->title, $o->organisation, $o->virtual ? 'online' : (string) $o->town, $when, (int) $o->days, (string) $o->day_start, (string) $o->day_end, $o->organisation, $a->cv !== null ? ' and the Lumora CV' : '');
        }
        if ($kind === 'competition') {
            return 'Enter the competition “'.(string) ($payload['title'] ?? '').'”. Judges see an anonymous code only; winners are shown by first name and grade.';
        }
        if ($kind === 'plan') {
            return 'Move to '.ucfirst((string) ($payload['plan'] ?? 'Premium')).(isset($payload['note']) ? ': “'.mb_substr((string) $payload['note'], 0, 140).'”' : '');
        }
        $names = DB::table('subjects')->whereIn('code', (array) ($payload['codes'] ?? []))->orderBy('name')->pluck('name')->all();

        return 'Subjects: '.implode(', ', $names);
    }
}
