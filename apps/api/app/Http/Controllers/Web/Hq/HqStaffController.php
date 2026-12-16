<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Access\Role;
use App\Domain\Access\StaffService;
use App\Http\Controllers\Controller;
use App\Models\StaffInvitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** HQ → Staff: invite, change role, deactivate, reset 2FA (HQ admins only). */
final class HqStaffController extends Controller
{
    public function __construct(private readonly StaffService $staff) {}

    public function index(): Response
    {
        Gate::authorize('hq.staff');

        return Inertia::render('hq/Staff', [
            'staff' => User::role(Role::staffValues())->orderBy('name')->get()->map(fn (User $u): array => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'role' => $u->getRoleNames()->first(),
                'status' => $u->status,
                'two_factor' => $u->two_factor_confirmed_at !== null,
                'last_login' => $u->last_login_at?->toIso8601String(),
            ]),
            'invitations' => StaffInvitation::query()->with('invitedBy:id,name')->latest()->limit(30)->get()->map(fn (StaffInvitation $i): array => [
                'id' => $i->id,
                'email' => $i->email,
                'role' => $i->role->label(),
                'status' => $i->status(),
                'invited_by' => $i->invitedBy?->name,
                'expires_at' => $i->expires_at->toIso8601String(),
            ]),
            'roles' => array_map(fn (Role $r): array => ['value' => $r->value, 'label' => $r->label()], Role::staff()),
            'inviteUrl' => session('invite_url'),
        ]);
    }

    public function invite(Request $request): RedirectResponse
    {
        Gate::authorize('hq.staff');
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:191'], 'role' => ['required', Rule::in(Role::staffValues())]]);

        $result = $this->staff->invite($data['email'], Role::from($data['role']), $this->user($request));

        return back()->with('status', $result['emailed'] ? "Invitation emailed to {$data['email']}." : 'No email provider is set up yet. Copy the invitation link below and send it securely.')
            ->with('invite_url', $result['emailed'] ? null : $result['url']);
    }

    public function revokeInvitation(Request $request, StaffInvitation $invitation): RedirectResponse
    {
        Gate::authorize('hq.staff');
        $this->staff->revokeInvitation($invitation, $this->user($request));

        return back()->with('status', 'Invitation revoked.');
    }

    public function update(Request $request, User $staff): RedirectResponse
    {
        Gate::authorize('hq.staff');
        abort_unless($staff->hasAnyRole(Role::staffValues()), 404);
        $data = $request->validate([
            'role' => ['sometimes', Rule::in(Role::staffValues())],
            'active' => ['sometimes', 'boolean'],
            'reset_two_factor' => ['sometimes', 'accepted'],
        ]);
        $by = $this->user($request);

        if (isset($data['role'])) {
            $this->staff->changeRole($staff, Role::from($data['role']), $by);
        }
        if (array_key_exists('active', $data)) {
            $this->staff->setActive($staff, (bool) $data['active'], $by);
        }
        if (! empty($data['reset_two_factor'])) {
            $this->staff->resetTwoFactor($staff, $by);
        }

        return back()->with('status', "{$staff->name} updated.");
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
