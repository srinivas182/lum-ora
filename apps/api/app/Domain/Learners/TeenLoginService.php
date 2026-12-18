<?php

declare(strict_types=1);

namespace App\Domain\Learners;

use App\Domain\Access\Role;
use App\Domain\Identity\AccountService;
use App\Domain\Identity\OtpPurpose;
use App\Domain\Identity\OtpService;
use App\Models\LearnerProfile;
use App\Models\OtpChallenge;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Gives a learner aged 13+ their own login, linked to the parent's account.
 * The parent starts it; the teen proves their phone or email with a code.
 * Consent always stays with the parent (POPIA treats under-18s as children).
 */
final class TeenLoginService
{
    public function __construct(private readonly OtpService $otp, private readonly AccountService $accounts) {}

    public function start(LearnerProfile $learner, User $guardian, string $destinationInput, ?string $ip): OtpChallenge
    {
        $this->assertEligible($learner);

        $destination = OtpService::normaliseDestination($destinationInput)
            ?? throw ValidationException::withMessages(['destination' => 'Enter a valid mobile number or email address.']);

        if ($this->accounts->findByDestination($destination) !== null) {
            throw ValidationException::withMessages(['destination' => 'This number or email already has a Lumora account. Use a different one.']);
        }

        $challenge = $this->otp->issue($destination, OtpPurpose::LinkTeen, $ip);
        Cache::put($this->cacheKey($challenge->id), ['learner' => $learner->id, 'guardian' => $guardian->id], now()->addMinutes(OtpService::CODE_TTL_MINUTES + 5));

        return $challenge;
    }

    public function confirm(LearnerProfile $learner, User $guardian, string $challengeId, string $code, ?string $password): User
    {
        $this->assertEligible($learner);

        $binding = Cache::get($this->cacheKey($challengeId));
        if (! is_array($binding) || $binding['learner'] !== $learner->id || $binding['guardian'] !== $guardian->id) {
            throw ValidationException::withMessages(['code' => 'Start again to send a new code.']);
        }

        $verified = $this->otp->redeem($this->otp->verify($challengeId, $code), OtpPurpose::LinkTeen);

        $user = DB::transaction(function () use ($learner, $guardian, $verified, $password): User {
            $user = User::create([
                'name' => $learner->first_name,
                'email' => $verified->isEmail() ? $verified->value : null,
                'phone' => $verified->isEmail() ? null : $verified->value,
                'password' => $password ?: null,
                'locale' => $guardian->locale,
                'status' => 'active',
            ]);
            $user->forceFill([
                'email_verified_at' => $verified->isEmail() ? now() : null,
                'phone_verified_at' => $verified->isEmail() ? null : now(),
            ])->save();
            $user->assignRole(Role::Learner->value);
            $learner->forceFill(['user_id' => $user->id])->save();

            activity('learner')->performedOn($learner)->causedBy($guardian)->event('own_login_linked')->log('Own login given to learner');

            return $user;
        });

        Cache::forget($this->cacheKey($challengeId));

        return $user;
    }

    /** Signs the teen out everywhere and removes the login. The learner profile and progress stay. */
    public function revoke(LearnerProfile $learner, User $by): void
    {
        $user = $learner->user;
        if ($user === null) {
            return;
        }

        DB::transaction(function () use ($learner, $user, $by): void {
            $user->tokens()->delete();
            $learner->forceFill(['user_id' => null])->save();
            $user->delete();
            activity('learner')->performedOn($learner)->causedBy($by)->event('own_login_revoked')->log('Own login removed');
        });
    }

    private function assertEligible(LearnerProfile $learner): void
    {
        if ($learner->age() < LearnerProfile::OWN_LOGIN_MIN_AGE) {
            throw ValidationException::withMessages(['learner' => 'Learners get their own login from age '.LearnerProfile::OWN_LOGIN_MIN_AGE.'. Younger children use your device behind your parent PIN.']);
        }
        if ($learner->user_id !== null) {
            throw ValidationException::withMessages(['learner' => "{$learner->first_name} already has their own login."]);
        }
    }

    private function cacheKey(string $challengeId): string
    {
        return 'teen-link:'.$challengeId;
    }
}
