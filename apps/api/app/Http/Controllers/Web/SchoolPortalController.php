<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domain\Access\Role;
use App\Domain\Schools\SchoolDashboard;
use App\Domain\Schools\SchoolHub;
use App\Http\Controllers\Controller;
use App\Models\Grade;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\SchoolInvitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * School Hub setup on the website (Sprint 10D). School admins manage classes
 * and staff; educators see their own classes. Every action resolves the
 * school from the signed-in user's own membership, never from the client.
 * Progress dashboards arrive in Sprint 11.
 */
final class SchoolPortalController extends Controller
{
    public function __construct(private readonly SchoolHub $hub) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $user = $this->user($request);
        $schools = $this->hub->schoolsFor($user);
        if ($schools->isEmpty()) {
            Auth::guard('web')->logout();

            return redirect('/sign-in')->with('error', 'Your School Hub access has ended. Ask your school admin if this is a mistake.');
        }
        $school = $this->school($request);
        $role = (string) $this->hub->membership($user, $school);
        $isAdmin = $role === Role::SchoolAdmin->value;

        return Inertia::render('school/Hub', [
            'school' => ['uuid' => $school->uuid, 'name' => $school->name, 'seats' => $school->seats, 'used' => $school->seatsUsed(), 'licence_ends_on' => $school->licence_ends_on->toDateString(), 'licensed' => $school->isLicensed()],
            'schools' => $schools->map(fn (School $s): array => ['uuid' => $s->uuid, 'name' => $s->name])->values(),
            'role' => $role,
            'classes' => $this->hub->classes($school, $user),
            'grades' => Grade::query()->orderBy('sort')->get(['id', 'name'])->map(fn (Grade $g): array => ['id' => $g->id, 'name' => $g->name])->values(),
            'staff' => $isAdmin ? DB::table('school_users')->join('users', 'users.id', '=', 'school_users.user_id')->where('school_id', $school->id)->whereNull('removed_at')->orderBy('users.name')
                ->get(['users.id', 'users.name', 'users.email', 'school_users.role'])->map(fn (object $u): array => ['id' => (int) $u->id, 'name' => (string) $u->name, 'email' => (string) $u->email, 'role' => (string) $u->role, 'me' => (int) $u->id === $user->id])->values() : [],
            'educators' => DB::table('school_users')->join('users', 'users.id', '=', 'school_users.user_id')->where('school_id', $school->id)->whereNull('removed_at')->orderBy('users.name')
                ->get(['users.id', 'users.name'])->map(fn (object $u): array => ['id' => (int) $u->id, 'name' => (string) $u->name])->values(),
            'invitations' => $isAdmin ? SchoolInvitation::query()->where('school_id', $school->id)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->latest()->get()
                ->map(fn (SchoolInvitation $i): array => ['id' => $i->id, 'email' => $i->email, 'role' => $i->role, 'expires_at' => $i->expires_at->toIso8601String()])->values() : [],
        ]);
    }

    public function switch(Request $request, School $school): RedirectResponse
    {
        abort_if($this->hub->membership($this->user($request), $school) === null, 404);
        $request->session()->put('school.current', $school->uuid);

        return redirect('/school');
    }

    public function saveClass(Request $request, ?SchoolClass $class = null): RedirectResponse
    {
        $school = $this->school($request, admin: true);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'grade_id' => ['nullable', 'integer', 'exists:grades,id'],
            'educator_id' => ['nullable', 'integer'],
        ]);
        $this->hub->saveClass($school, $class, (string) $data['name'], isset($data['grade_id']) ? (int) $data['grade_id'] : null, isset($data['educator_id']) ? (int) $data['educator_id'] : null, $this->user($request));

        return back()->with('status', 'Class saved.');
    }

    public function newCode(Request $request, SchoolClass $class): RedirectResponse
    {
        $school = $this->school($request, admin: true);
        abort_unless($class->school_id === $school->id, 404);
        $this->hub->newCode($class, $this->user($request));

        return back()->with('status', 'New class code made. The old code no longer works; learners already linked stay in the class.');
    }

    public function invite(Request $request): RedirectResponse
    {
        $school = $this->school($request, admin: true);
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:191'], 'role' => ['required', Rule::in([Role::SchoolAdmin->value, Role::SchoolEducator->value])]]);
        $result = $this->hub->invite($school, (string) $data['email'], Role::from((string) $data['role']), $this->user($request));

        return back()->with('status', $result['emailed'] ? "Invitation emailed to {$data['email']}." : "Email isn't connected yet. Share this link with {$data['email']} (valid for 72 hours): {$result['url']}");
    }

    public function revokeInvitation(Request $request, SchoolInvitation $invitation): RedirectResponse
    {
        $school = $this->school($request, admin: true);
        abort_unless($invitation->school_id === $school->id, 404);
        $invitation->forceFill(['revoked_at' => now()])->save();

        return back()->with('status', 'Invitation cancelled.');
    }

    public function removeStaff(Request $request, User $member): RedirectResponse
    {
        $school = $this->school($request, admin: true);
        abort_if($this->hub->membership($member, $school) === null, 404);
        $this->hub->removeStaff($school, $member, $this->user($request));

        return back()->with('status', "{$member->name} no longer has access to {$school->name}.");
    }

    /** Sprint 11C: a class's progress, weak topics, engagement and flags. */
    public function classView(Request $request, string $class, SchoolDashboard $dashboard): Response
    {
        $school = $this->school($request);
        $found = $dashboard->classFor($this->user($request), $school, $class) ?? abort(404);
        activity('schools')->performedOn($school)->causedBy($request->user())->withProperties(['class' => $found->uuid])->event('school_class_viewed')->log('Class dashboard viewed');

        return Inertia::render('school/ClassView', ['school' => ['name' => $school->name], 'view' => $dashboard->classView($found)]);
    }

    public function learnerView(Request $request, string $class, string $learner, SchoolDashboard $dashboard): Response
    {
        $school = $this->school($request);
        $found = $dashboard->classFor($this->user($request), $school, $class) ?? abort(404);
        $view = $dashboard->learnerView($found, $learner) ?? abort(404);
        activity('schools')->performedOn($school)->causedBy($request->user())->withProperties(['class' => $found->uuid, 'learner' => $learner])->event('school_learner_viewed')->log('Learner progress viewed');

        return Inertia::render('school/LearnerView', ['school' => ['name' => $school->name], 'class' => ['uuid' => $found->uuid, 'name' => $found->name], 'view' => $view]);
    }

    public function export(Request $request, string $class, SchoolDashboard $dashboard): HttpResponse
    {
        $school = $this->school($request);
        $found = $dashboard->classFor($this->user($request), $school, $class) ?? abort(404);
        activity('schools')->performedOn($school)->causedBy($request->user())->withProperties(['class' => $found->uuid])->event('school_class_exported')->log('Class CSV exported');
        $name = preg_replace('/[^A-Za-z0-9]+/', '-', $found->name).'-'.now()->format('Y-m-d').'.csv';

        return response($dashboard->csv($found), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="'.$name.'"', 'Cache-Control' => 'no-store']);
    }

    /** Invitation page: new account or join with an existing Lumora account. */
    public function invitation(string $token): Response
    {
        $invitation = $this->hub->findOpenInvitation($token);

        return Inertia::render('school/AcceptInvite', [
            'token' => $token,
            'invitation' => $invitation !== null ? ['email' => $invitation->email, 'school' => $invitation->school->name, 'role' => $invitation->role,
                'existing' => User::query()->where('email', $invitation->email)->exists()] : null,
        ]);
    }

    public function acceptInvitation(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->hub->findOpenInvitation($token) ?? throw ValidationException::withMessages(['password' => 'This invitation has expired. Ask the school admin to invite you again.']);
        $existing = User::query()->where('email', $invitation->email)->exists();
        $data = $request->validate([
            'name' => [$existing ? 'nullable' : 'required', 'string', 'max:120'],
            'password' => $existing ? ['required', 'string', 'max:255'] : ['required', 'string', 'confirmed', Password::defaults()],
        ]);
        $user = $this->hub->accept($invitation, (string) ($data['name'] ?? ''), (string) $data['password']);
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $request->session()->put('school.current', $invitation->school->uuid);

        return redirect('/school')->with('status', "Welcome to {$invitation->school->name} on School Hub.");
    }

    /** The current school, always one the signed-in user belongs to. */
    private function school(Request $request, bool $admin = false): School
    {
        $user = $this->user($request);
        $schools = $this->hub->schoolsFor($user);
        $current = $schools->firstWhere('uuid', $request->session()->get('school.current')) ?? $schools->first() ?? abort(403);
        if ($admin && $this->hub->membership($user, $current) !== Role::SchoolAdmin->value) {
            abort(403);
        }

        return $current;
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
