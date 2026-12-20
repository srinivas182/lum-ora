<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Access\Role;
use App\Domain\Schools\SchoolHub;
use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\SchoolInvitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ → Schools (Sprint 10D, S10-7): create schools with seats and a licence
 * end date, suspend or renew, and invite the first school admin. HQ sees
 * seat use and staff, never learner names.
 */
final class HqSchoolsController extends Controller
{
    public function __construct(private readonly SchoolHub $hub) {}

    public function index(): Response
    {
        Gate::authorize('hq.schools');
        $used = DB::table('school_learners')->whereNull('left_at')->select('school_id', DB::raw('count(*) as n'))->groupBy('school_id')->pluck('n', 'school_id');
        $classes = DB::table('school_classes')->whereNull('archived_at')->select('school_id', DB::raw('count(*) as n'))->groupBy('school_id')->pluck('n', 'school_id');
        $staff = DB::table('school_users')->join('users', 'users.id', '=', 'school_users.user_id')->whereNull('school_users.removed_at')
            ->get(['school_users.school_id', 'users.name', 'users.email', 'school_users.role'])->groupBy('school_id');
        $invites = SchoolInvitation::query()->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->get()->groupBy('school_id');

        return Inertia::render('hq/Schools', [
            'provinces' => config('lumora.provinces', []),
            'schools' => School::query()->orderBy('name')->get()->map(fn (School $s): array => [
                'uuid' => $s->uuid, 'name' => $s->name, 'emis_number' => $s->emis_number, 'province' => $s->province, 'district' => $s->district,
                'seats' => $s->seats, 'used' => (int) ($used[$s->id] ?? 0), 'classes' => (int) ($classes[$s->id] ?? 0),
                'licence_ends_on' => $s->licence_ends_on->toDateString(), 'status' => $s->status, 'licensed' => $s->isLicensed(),
                'staff' => collect($staff[$s->id] ?? [])->map(fn (object $u): array => ['name' => (string) $u->name, 'email' => (string) $u->email, 'role' => (string) $u->role])->values(),
                'invitations' => collect($invites[$s->id] ?? [])->map(fn (SchoolInvitation $i): array => ['email' => $i->email, 'role' => $i->role, 'expires_at' => $i->expires_at->toIso8601String()])->values(),
            ])->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('hq.schools');
        $school = $this->hub->createSchool($this->validated($request), $this->user($request));

        return redirect('/hq/schools')->with('status', "{$school->name} added. Invite its first school admin next.");
    }

    public function update(Request $request, School $school): RedirectResponse
    {
        Gate::authorize('hq.schools');
        $this->hub->updateSchool($school, $this->validated($request, $school) + $request->validate(['status' => ['required', Rule::in(['active', 'suspended'])]]), $this->user($request));

        return back()->with('status', 'School saved.');
    }

    public function invite(Request $request, School $school): RedirectResponse
    {
        Gate::authorize('hq.schools');
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:191']]);
        $result = $this->hub->invite($school, (string) $data['email'], Role::SchoolAdmin, $this->user($request));

        return back()->with('status', $result['emailed'] ? "Invitation emailed to {$data['email']}." : "No email provider is connected. Share this link with {$data['email']} (valid for 72 hours): {$result['url']}");
    }

    /** @return array{name: string, emis_number: ?string, province: ?string, district: ?string, seats: int, licence_ends_on: string} */
    private function validated(Request $request, ?School $school = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'emis_number' => ['nullable', 'string', 'max:20', Rule::unique('schools', 'emis_number')->ignore($school?->id)],
            'province' => ['nullable', Rule::in(array_keys((array) config('lumora.provinces')))],
            'district' => ['nullable', 'string', 'max:120'],
            'seats' => ['required', 'integer', 'min:1', 'max:20000'],
            'licence_ends_on' => ['required', 'date', 'after:today'],
        ]);

        return ['name' => (string) $data['name'], 'emis_number' => $data['emis_number'] ?? null, 'province' => $data['province'] ?? null, 'district' => $data['district'] ?? null,
            'seats' => (int) $data['seats'], 'licence_ends_on' => (string) $data['licence_ends_on']];
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
