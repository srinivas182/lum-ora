<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * The 4-digit parent PIN guards shared devices: leaving a child's world,
 * switching child and opening Grown-ups. Five wrong tries lock it for 15 minutes.
 */
final class ParentPinService
{
    public const MAX_TRIES = 5;

    public const LOCK_SECONDS = 900;

    /** Obvious PINs a child could guess. */
    private const WEAK = ['0000', '1111', '2222', '3333', '4444', '5555', '6666', '7777', '8888', '9999', '1234', '4321', '1212', '2580', '0852'];

    /** Setting a new PIN needs the current one, or a fresh sign-in code (forgotten PIN). */
    public function set(User $user, string $pin, ?string $currentPin, bool $recentlyVerified = false): void
    {
        if (preg_match('/^\d{4}$/', $pin) !== 1) {
            throw ValidationException::withMessages(['pin' => 'The PIN must be 4 digits.']);
        }
        if (in_array($pin, self::WEAK, true)) {
            throw ValidationException::withMessages(['pin' => 'Choose a PIN that is harder to guess.']);
        }
        if ($user->parent_pin !== null && ! $recentlyVerified) {
            $this->check($user, (string) $currentPin, 'current_pin');
        }

        $user->forceFill(['parent_pin' => $pin])->save();
        activity('account')->performedOn($user)->causedBy($user)->event('pin_changed')->log('Parent PIN set');
    }

    /** @throws ValidationException */
    public function check(User $user, string $pin, string $field = 'pin'): void
    {
        $key = 'parent-pin:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, self::MAX_TRIES)) {
            throw ValidationException::withMessages([$field => 'Too many wrong PINs. Try again in '.(int) ceil(RateLimiter::availableIn($key) / 60).' minutes, or sign in again.'])->status(423);
        }

        if ($user->parent_pin === null || ! Hash::check($pin, $user->parent_pin)) {
            RateLimiter::hit($key, self::LOCK_SECONDS);
            $left = max(0, self::MAX_TRIES - RateLimiter::attempts($key));

            throw ValidationException::withMessages([$field => $left > 0 ? "That PIN is not right. {$left} tries left." : 'Too many wrong PINs. Try again in 15 minutes.'])
                ->status($left > 0 ? 422 : 423);
        }

        RateLimiter::clear($key);
    }
}
