<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Domain\Access\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Finds and creates accounts. Controllers stay thin and call this. */
final class AccountService
{
    public const TERMS_VERSION = '2026-12';

    /** Finds an account by normalised phone (E.164) or email. */
    public function findByDestination(string $destination): ?User
    {
        $column = str_contains($destination, '@') ? 'email' : 'phone';

        return User::query()->where($column, mb_strtolower($destination))->first();
    }

    public function isStaff(User $user): bool
    {
        return $user->hasAnyRole(Role::staffValues());
    }

    /** Phone and email codes sign in parents and teens only, and only active accounts. */
    public function canUseCodeSignIn(?User $user): bool
    {
        return $user !== null && $user->status === 'active' && ! $this->isStaff($user);
    }

    /**
     * Creates a parent account from a verified phone or email.
     *
     * @param  array{name: string, email?: string|null, phone?: string|null, password?: string|null, locale?: string|null}  $data
     */
    public function registerParent(VerifiedDestination $verified, array $data): User
    {
        return $this->register($verified, $data, Role::Parent);
    }

    /**
     * Creates a teacher account (Sprint 16B). The teacher can sign in and
     * apply; nothing reaches learners until HQ approves the application.
     *
     * @param  array{name: string, email?: string|null, phone?: string|null, password?: string|null, locale?: string|null}  $data
     */
    public function registerTeacher(VerifiedDestination $verified, array $data): User
    {
        return $this->register($verified, $data, Role::Teacher);
    }

    /**
     * Sprint 20A: a mentor signs up, then applies in the same portal as teachers.
     *
     * @param  array{name: string, email?: string|null, phone?: string|null, password?: string|null, locale?: string|null}  $data
     */
    public function registerMentor(VerifiedDestination $verified, array $data): User
    {
        return $this->register($verified, $data, Role::Mentor);
    }

    /**
     * Sprint 21A: the first person of a partner organisation (job shadowing and internships).
     *
     * @param  array{name: string, email?: string|null, phone?: string|null, password?: string|null, locale?: string|null}  $data
     */
    public function registerHost(VerifiedDestination $verified, array $data): User
    {
        return $this->register($verified, $data, Role::Host);
    }

    /** @param  array{name: string, email?: string|null, phone?: string|null, password?: string|null, locale?: string|null}  $data */
    private function register(VerifiedDestination $verified, array $data, Role $role): User
    {
        return DB::transaction(function () use ($verified, $data, $role): User {
            $email = $verified->isEmail() ? $verified->value : (isset($data['email']) && $data['email'] !== '' ? mb_strtolower($data['email']) : null);
            $phone = $verified->isEmail() ? ($data['phone'] ?? null) : $verified->value;

            $user = User::create([
                'name' => $data['name'],
                'email' => $email,
                'phone' => $phone,
                'password' => ($data['password'] ?? null) ?: null,
                'locale' => $data['locale'] ?? 'en',
                'status' => 'active',
            ]);
            $user->forceFill([
                'email_verified_at' => $verified->isEmail() ? now() : null,
                'phone_verified_at' => $verified->isEmail() ? null : now(),
                'terms_version' => self::TERMS_VERSION,
                'terms_accepted_at' => now(),
            ])->save();
            $user->assignRole($role->value);

            activity('account')->performedOn($user)->causedBy($user)
                ->withProperties(['method' => $verified->isEmail() ? 'email' : 'phone', 'role' => $role->value])
                ->event('registered')->log($role === Role::Teacher ? 'Teacher account created' : 'Parent account created');

            return $user;
        });
    }

    public function recordLogin(User $user, string $method, string $channel): void
    {
        $user->forceFill(['last_login_at' => now()])->save();
        activity('auth')->performedOn($user)->causedBy($user)
            ->withProperties(['method' => $method, 'channel' => $channel, 'ip' => request()->ip()])
            ->event('login')->log('Signed in');
    }

    public function recordFailedLogin(string $identifierMasked, string $channel): void
    {
        activity('auth')->withProperties(['identifier' => $identifierMasked, 'channel' => $channel, 'ip' => request()->ip()])
            ->event('login_failed')->log('Sign-in failed');
    }
}
