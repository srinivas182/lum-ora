<?php

declare(strict_types=1);

namespace App\Domain\Schools;

use App\Domain\Access\Role;
use App\Domain\Consent\ConsentLedger;
use App\Domain\Consent\ConsentPurpose;
use App\Domain\Consent\ConsentSource;
use App\Domain\Integrations\IntegrationCategory;
use App\Domain\Messaging\MessageRouter;
use App\Domain\Messaging\OutboundMessage;
use App\Domain\Notifications\Notifier;
use App\Models\LearnerProfile;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolInvitation;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * School Hub setup (Sprint 10D, spec §4.4).
 *
 * - HQ creates schools with seats and a licence end date and invites the
 *   first school admin (S10-7).
 * - School admins invite educators and admins and create classes; each class
 *   has a 6-character code.
 * - Families link an existing profile with a class code and give the
 *   `school_sharing` consent (S10-6). Schools never create learners; one
 *   active school per learner; leaving keeps every bit of the learner's data.
 * - Isolation: every school-side read goes through `membership()` and the
 *   school's own id; nothing here accepts a school from the client without it.
 */
final class SchoolHub
{
    public const ROLES = [Role::SchoolAdmin, Role::SchoolEducator];

    public function __construct(private readonly MessageRouter $router, private readonly ConsentLedger $consents, private readonly Notifier $notifier) {}

    /** @param  array{name: string, emis_number?: ?string, province?: ?string, district?: ?string, seats: int, licence_ends_on: string, status?: string}  $data */
    public function createSchool(array $data, User $by): School
    {
        $school = School::create($data + ['status' => 'active', 'created_by_user_id' => $by->id]);
        activity('schools')->performedOn($school)->causedBy($by)->withProperties(['seats' => $school->seats, 'licence_ends_on' => $school->licence_ends_on->toDateString()])->event('school_created')->log('School created');

        return $school;
    }

    /** @param  array<string, mixed>  $data */
    public function updateSchool(School $school, array $data, User $by): void
    {
        if (isset($data['seats']) && (int) $data['seats'] < $school->seatsUsed()) {
            throw ValidationException::withMessages(['seats' => "This school already has {$school->seatsUsed()} learners linked. Seats can't go below that."]);
        }
        $school->fill($data)->save();
        activity('schools')->performedOn($school)->causedBy($by)->withProperties(['changes' => array_keys($school->getChanges())])->event('school_updated')->log('School updated');
    }

    /** @return array{invitation: SchoolInvitation, url: string, emailed: bool} */
    public function invite(School $school, string $email, Role $role, User $by): array
    {
        if (! in_array($role, self::ROLES, true)) {
            throw ValidationException::withMessages(['role' => 'Choose school admin or educator.']);
        }
        $email = mb_strtolower(trim($email));
        $existing = User::query()->where('email', $email)->first();
        if ($existing !== null && $existing->hasAnyRole(Role::staffValues())) {
            throw ValidationException::withMessages(['email' => 'This email belongs to a Lumora HQ account. Use a school email instead.']);
        }
        if ($existing !== null && DB::table('school_users')->where('school_id', $school->id)->where('user_id', $existing->id)->whereNull('removed_at')->exists()) {
            throw ValidationException::withMessages(['email' => 'This person is already part of this school.']);
        }
        SchoolInvitation::query()->where('school_id', $school->id)->where('email', $email)->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);

        $token = Str::random(48);
        $invitation = SchoolInvitation::create([
            'school_id' => $school->id, 'email' => $email, 'role' => $role->value, 'token_hash' => hash('sha256', $token),
            'invited_by_user_id' => $by->id, 'expires_at' => now()->addHours(SchoolInvitation::VALID_HOURS),
        ]);
        $url = url('/school/invite/'.$token);
        $what = $role === Role::SchoolAdmin ? 'a school admin' : 'an educator';
        $emailed = false;
        if ($this->router->available(IntegrationCategory::Email)) {
            $this->router->send(new OutboundMessage(
                channel: IntegrationCategory::Email,
                to: $email,
                text: "{$by->name} invited you to {$school->name} on Lumora School Hub as {$what}.\n\nAccept here (link valid for ".SchoolInvitation::VALID_HOURS." hours):\n{$url}\n\nIf you were not expecting this, ignore this email.",
                purpose: 'school_invite',
                subject: "Join {$school->name} on Lumora School Hub",
            ));
            $emailed = true;
        }
        activity('schools')->performedOn($school)->causedBy($by)->withProperties(['email' => $email, 'role' => $role->value])->event('school_invited')->log('School staff invited');

        return ['invitation' => $invitation, 'url' => $url, 'emailed' => $emailed];
    }

    public function findOpenInvitation(string $token): ?SchoolInvitation
    {
        $invitation = SchoolInvitation::query()->with('school')->where('token_hash', hash('sha256', $token))->first();

        return $invitation?->isOpen() === true ? $invitation : null;
    }

    /**
     * Accepts an invitation: a new account (name and password), or an existing
     * Lumora account (a parent who also teaches) proven by its password.
     */
    public function accept(SchoolInvitation $invitation, string $name, string $password): User
    {
        return DB::transaction(function () use ($invitation, $name, $password): User {
            $user = User::query()->where('email', $invitation->email)->first();
            if ($user === null) {
                $user = User::create(['name' => $name, 'email' => $invitation->email, 'password' => $password, 'status' => 'active']);
                $user->forceFill(['email_verified_at' => now(), 'invited_by_user_id' => $invitation->invited_by_user_id])->save();
            } elseif (! Hash::check($password, (string) $user->password) || $user->status !== 'active') {
                throw ValidationException::withMessages(['password' => 'This email already has a Lumora account. Enter that account’s password to join the school.']);
            }
            $user->assignRole($invitation->role);
            DB::table('school_users')->updateOrInsert(['school_id' => $invitation->school_id, 'user_id' => $user->id], ['role' => $invitation->role, 'removed_at' => null, 'updated_at' => now(), 'created_at' => now()]);
            $invitation->forceFill(['accepted_at' => now(), 'accepted_user_id' => $user->id])->save();
            activity('schools')->performedOn($invitation->school)->causedBy($user)->withProperties(['role' => $invitation->role])->event('school_joined')->log('School invitation accepted');

            return $user;
        });
    }

    /** The user's role in this school, or null (the isolation check every school-side action starts with). */
    public function membership(?User $user, School $school): ?string
    {
        if ($user === null) {
            return null;
        }
        $role = DB::table('school_users')->where('school_id', $school->id)->where('user_id', $user->id)->whereNull('removed_at')->value('role');

        return is_string($role) ? $role : null;
    }

    /** @return Collection<int, School> */
    public function schoolsFor(User $user): Collection
    {
        return School::query()->whereIn('id', DB::table('school_users')->where('user_id', $user->id)->whereNull('removed_at')->select('school_id'))->orderBy('name')->get();
    }

    public function removeStaff(School $school, User $member, User $by): void
    {
        if ($member->id === $by->id) {
            throw ValidationException::withMessages(['member' => 'You can’t remove yourself. Ask another school admin.']);
        }
        DB::transaction(function () use ($school, $member, $by): void {
            DB::table('school_users')->where('school_id', $school->id)->where('user_id', $member->id)->update(['removed_at' => now(), 'updated_at' => now()]);
            SchoolClass::query()->where('school_id', $school->id)->where('educator_user_id', $member->id)->update(['educator_user_id' => null]);
            activity('schools')->performedOn($school)->causedBy($by)->withProperties(['user' => $member->id])->event('school_staff_removed')->log('School staff removed');
        });
    }

    public function saveClass(School $school, ?SchoolClass $class, string $name, ?int $gradeId, ?int $educatorId, User $by): SchoolClass
    {
        if ($educatorId !== null && DB::table('school_users')->where('school_id', $school->id)->where('user_id', $educatorId)->whereNull('removed_at')->doesntExist()) {
            throw ValidationException::withMessages(['educator' => 'Choose an educator from this school.']);
        }
        if ($class !== null && $class->school_id !== $school->id) {
            abort(404);
        }
        $class ??= new SchoolClass(['school_id' => $school->id, 'code' => SchoolClass::newCode()]);
        $class->fill(['name' => $name, 'grade_id' => $gradeId, 'educator_user_id' => $educatorId])->save();
        activity('schools')->performedOn($school)->causedBy($by)->withProperties(['class' => $class->uuid])->event('school_class_saved')->log('Class saved');

        return $class;
    }

    public function newCode(SchoolClass $class, User $by): void
    {
        $class->forceFill(['code' => SchoolClass::newCode()])->save();
        activity('schools')->performedOn($class->school)->causedBy($by)->withProperties(['class' => $class->uuid])->event('school_class_code')->log('Class code changed');
    }

    /**
     * Looks up a class code for a family, with the reason it can't be used.
     *
     * @return array{class: SchoolClass, school: School}
     */
    public function lookup(string $code): array
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
        $class = strlen($code) === 6 ? SchoolClass::query()->with(['school', 'grade'])->where('code', $code)->whereNull('archived_at')->first() : null;
        if ($class === null) {
            throw ValidationException::withMessages(['code' => 'We could not find that class code. Check it with the school.']);
        }
        if (! $class->school->isLicensed()) {
            throw ValidationException::withMessages(['code' => 'This school’s School Hub is not active at the moment. Please check with the school.']);
        }

        return ['class' => $class, 'school' => $class->school];
    }

    /** Who may link or unlink: the parent (guardian scope) or a teen on their own login. Never a child session. */
    public function canLink(?User $user, LearnerProfile $learner): bool
    {
        return $user !== null && (Gate::forUser($user)->allows('manage', $learner) || ($learner->user_id !== null && $learner->user_id === $user->id));
    }

    /** Links the learner to a class with the school-sharing consent (S10-6). */
    public function link(LearnerProfile $learner, string $code, User $by, ?Request $request = null): void
    {
        ['class' => $class, 'school' => $school] = $this->lookup($code);
        DB::transaction(function () use ($learner, $class, $school, $by, $request): void {
            // Serialise links to one school so two families can't take the last seat together.
            DB::table('schools')->where('id', $school->id)->lockForUpdate()->first();
            $active = DB::table('school_learners')->where('learner_profile_id', $learner->id)->whereNull('left_at')->lockForUpdate()->first();
            if ($active !== null && (int) $active->school_id !== $school->id) {
                $other = School::query()->whereKey($active->school_id)->value('name');
                throw ValidationException::withMessages(['code' => "{$learner->first_name} is already linked to {$other}. Leave that school first."]);
            }
            if ($active !== null && (int) $active->school_class_id === $class->id) {
                throw ValidationException::withMessages(['code' => "{$learner->first_name} is already in this class."]);
            }
            if ($active === null && $school->seatsUsed() >= $school->seats) {
                throw ValidationException::withMessages(['code' => 'This school has used all its School Hub places. Please let the school know.']);
            }
            if ($active !== null) {
                // Same school, another class: a move, not a new seat.
                DB::table('school_learners')->where('id', $active->id)->update(['left_at' => now(), 'left_reason' => 'moved', 'updated_at' => now()]);
            }
            DB::table('school_learners')->insert(['school_id' => $school->id, 'school_class_id' => $class->id, 'learner_profile_id' => $learner->id, 'consented_by_user_id' => $by->id, 'joined_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            if ($learner->guardian !== null && ! $this->consents->isGranted($learner, ConsentPurpose::SchoolSharing)) {
                $this->consents->record($learner, $learner->guardian, ConsentPurpose::SchoolSharing, true, $request, ConsentSource::Centre, $by);
            }
            activity('schools')->performedOn($learner)->causedBy($by)->withProperties(['school' => $school->uuid, 'class' => $class->uuid, 'moved' => $active !== null])->event('school_linked')->log('Learner linked to a school class');
        });
        if ($learner->guardian !== null) {
            $this->notifier->send($learner->guardian, 'school_linked', ['title' => "{$learner->first_name} joined {$class->name} at {$school->name}", 'body' => 'The school can now see progress, weak topics and time on Lumora. Never chats or payments. You can leave at any time.', 'url' => "/parent/children/{$learner->uuid}"]);
        }
    }

    /** Ends the learner's school link. Their own profile and learning are untouched. */
    public function leave(LearnerProfile $learner, ?User $by, string $reason = 'family'): bool
    {
        $active = DB::table('school_learners')->where('learner_profile_id', $learner->id)->whereNull('left_at')->first();
        if ($active === null) {
            return false;
        }
        DB::table('school_learners')->where('id', $active->id)->update(['left_at' => now(), 'left_reason' => $reason, 'updated_at' => now()]);
        activity('schools')->performedOn($learner)->causedBy($by)->withProperties(['school_id' => $active->school_id, 'reason' => $reason])->event('school_left')->log('Learner left a school');
        $name = School::query()->whereKey($active->school_id)->value('name');
        if ($learner->guardian !== null) {
            $this->notifier->send($learner->guardian, 'school_linked', ['title' => "{$learner->first_name} left {$name}", 'body' => 'The school no longer sees anything new from Lumora.', 'url' => "/parent/children/{$learner->uuid}"]);
        }

        return true;
    }

    /** @return ?array{school: string, class: string, grade: ?string, joined_at: string} */
    public function current(LearnerProfile $learner): ?array
    {
        $row = DB::table('school_learners')->join('schools', 'schools.id', '=', 'school_learners.school_id')->join('school_classes', 'school_classes.id', '=', 'school_learners.school_class_id')
            ->leftJoin('grades', 'grades.id', '=', 'school_classes.grade_id')->where('learner_profile_id', $learner->id)->whereNull('school_learners.left_at')
            ->first(['schools.name as school', 'school_classes.name as class', 'grades.name as grade', 'school_learners.joined_at']);

        return $row === null ? null : ['school' => (string) $row->school, 'class' => (string) $row->class, 'grade' => $row->grade !== null ? (string) $row->grade : null, 'joined_at' => (string) $row->joined_at];
    }

    /**
     * A school's classes with their learners, for the School Hub. Educators
     * see only their own classes; admins see all. Learner details are kept to
     * what a class list needs.
     *
     * @return list<array<string, mixed>>
     */
    public function classes(School $school, User $viewer): array
    {
        $role = $this->membership($viewer, $school) ?? abort(403);
        $classes = SchoolClass::query()->with('grade')->where('school_id', $school->id)->whereNull('archived_at')
            ->when($role === Role::SchoolEducator->value, fn ($q) => $q->where('educator_user_id', $viewer->id))->orderBy('name')->get();
        $byClass = [];
        $rows = DB::table('school_learners')->join('learner_profiles', 'learner_profiles.id', '=', 'school_learners.learner_profile_id')->leftJoin('grades', 'grades.id', '=', 'learner_profiles.grade_id')
            ->where('school_learners.school_id', $school->id)->whereNull('school_learners.left_at')->whereIn('school_class_id', $classes->pluck('id'))
            ->orderBy('learner_profiles.first_name')->get(['school_class_id', 'learner_profiles.uuid', 'learner_profiles.first_name', 'grades.name as grade', 'school_learners.joined_at']);
        foreach ($rows as $l) {
            $byClass[(int) $l->school_class_id][] = ['uuid' => (string) $l->uuid, 'name' => (string) $l->first_name, 'grade' => $l->grade !== null ? (string) $l->grade : null, 'joined_at' => (string) $l->joined_at];
        }
        $educators = User::query()->whereIn('id', $classes->pluck('educator_user_id')->filter())->pluck('name', 'id')->all();
        $out = [];
        foreach ($classes as $c) {
            $out[] = [
                'uuid' => $c->uuid, 'name' => $c->name, 'grade' => $c->grade?->name, 'grade_id' => $c->grade_id, 'code' => $c->code,
                'educator' => $c->educator_user_id !== null ? ['id' => $c->educator_user_id, 'name' => $educators[$c->educator_user_id] ?? null] : null,
                'learners' => $byClass[$c->id] ?? [],
            ];
        }

        return $out;
    }
}
