<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Integrations\IntegrationCategory;
use App\Domain\Messaging\MessageRouter;
use App\Domain\Messaging\OutboundMessage;
use App\Models\StaffInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * HQ staff accounts: invitation only, one staff role each, deactivation
 * signs the person out everywhere. Every action is audited.
 */
final class StaffService
{
    public function __construct(private readonly MessageRouter $router) {}

    /** @return array{invitation: StaffInvitation, url: string, emailed: bool} */
    public function invite(string $email, Role $role, User $by): array
    {
        if (! $role->isStaff()) {
            throw ValidationException::withMessages(['role' => 'Choose an HQ role.']);
        }
        $email = mb_strtolower(trim($email));
        if (User::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'Someone already uses this email address.']);
        }

        StaffInvitation::query()->where('email', $email)->whereNull('accepted_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);

        $token = Str::random(48);
        $invitation = StaffInvitation::create([
            'email' => $email,
            'role' => $role,
            'token_hash' => hash('sha256', $token),
            'invited_by_user_id' => $by->id,
            'expires_at' => now()->addHours(StaffInvitation::VALID_HOURS),
        ]);
        $url = url('/hq/invite/'.$token);

        $emailed = false;
        if ($this->router->available(IntegrationCategory::Email)) {
            $this->router->send(new OutboundMessage(
                channel: IntegrationCategory::Email,
                to: $email,
                text: "{$by->name} invited you to Lumora HQ as {$role->label()}.\n\nSet your password and two-factor sign-in here (link valid for ".StaffInvitation::VALID_HOURS." hours):\n{$url}\n\nIf you were not expecting this, ignore this email.",
                purpose: 'staff_invite',
                subject: 'You are invited to Lumora HQ',
            ));
            $emailed = true;
        }

        activity('staff')->causedBy($by)->withProperties(['email' => $email, 'role' => $role->value])->event('invited')->log('Staff member invited');

        return ['invitation' => $invitation, 'url' => $url, 'emailed' => $emailed];
    }

    public function findOpen(string $token): ?StaffInvitation
    {
        $invitation = StaffInvitation::query()->where('token_hash', hash('sha256', $token))->first();

        return $invitation?->isOpen() === true ? $invitation : null;
    }

    public function accept(StaffInvitation $invitation, string $name, string $password): User
    {
        return DB::transaction(function () use ($invitation, $name, $password): User {
            $user = User::create(['name' => $name, 'email' => $invitation->email, 'password' => $password, 'status' => 'active']);
            $user->forceFill(['email_verified_at' => now(), 'invited_by_user_id' => $invitation->invited_by_user_id])->save();
            $user->assignRole($invitation->role->value);
            $invitation->forceFill(['accepted_at' => now(), 'accepted_user_id' => $user->id])->save();

            activity('staff')->performedOn($user)->causedBy($user)->withProperties(['role' => $invitation->role->value])->event('joined')->log('Staff invitation accepted');

            return $user;
        });
    }

    public function revokeInvitation(StaffInvitation $invitation, User $by): void
    {
        $invitation->forceFill(['revoked_at' => now()])->save();
        activity('staff')->causedBy($by)->withProperties(['email' => $invitation->email])->event('invitation_revoked')->log('Staff invitation revoked');
    }

    public function changeRole(User $staff, Role $role, User $by): void
    {
        $this->guardSelfAndLastAdmin($staff, $by, $role);
        $staff->syncRoles([$role->value]);
        activity('staff')->performedOn($staff)->causedBy($by)->withProperties(['role' => $role->value])->event('role_changed')->log('Staff role changed');
    }

    public function setActive(User $staff, bool $active, User $by): void
    {
        if (! $active) {
            $this->guardSelfAndLastAdmin($staff, $by, null);
        }
        $staff->forceFill(['status' => $active ? 'active' : 'inactive'])->save();
        if (! $active) {
            $staff->tokens()->delete();
            DB::table('sessions')->where('user_id', $staff->id)->delete();
        }
        activity('staff')->performedOn($staff)->causedBy($by)->event($active ? 'activated' : 'deactivated')->log($active ? 'Staff member reactivated' : 'Staff member deactivated and signed out');
    }

    /** Resets 2FA so the person enrols again at next sign-in (lost phone). */
    public function resetTwoFactor(User $staff, User $by): void
    {
        $staff->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        DB::table('sessions')->where('user_id', $staff->id)->delete();
        activity('staff')->performedOn($staff)->causedBy($by)->event('two_factor_reset')->log('Two-factor sign-in reset');
    }

    private function guardSelfAndLastAdmin(User $staff, User $by, ?Role $newRole): void
    {
        if ($staff->id === $by->id) {
            throw ValidationException::withMessages(['staff' => 'You cannot change your own access. Ask another HQ admin.']);
        }
        $isAdmin = $staff->hasRole(Role::HqAdmin->value);
        $staysAdmin = $newRole === Role::HqAdmin;
        if ($isAdmin && ! $staysAdmin && User::role(Role::HqAdmin->value)->where('status', 'active')->count() <= 1) {
            throw ValidationException::withMessages(['staff' => 'Lumora needs at least one active HQ admin.']);
        }
    }
}
