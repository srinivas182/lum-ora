<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Checks an email-or-phone plus password. Five failures lock that identifier
 * for 15 minutes (and 20 per IP). Used by the learner app API, the parent
 * portal and the HQ console, each saying which accounts it accepts.
 */
final class PasswordAuthenticator
{
    public const ATTEMPTS = 5;

    public const LOCK_SECONDS = 900;

    public function __construct(private readonly AccountService $accounts) {}

    /**
     * @param  callable(User): bool  $allowed  Which accounts this entry point signs in (e.g. not staff in the app).
     *
     * @throws ValidationException
     */
    public function attempt(string $identifier, string $password, string $ip, string $channel, callable $allowed, string $field = 'identifier'): User
    {
        $destination = OtpService::normaliseDestination($identifier) ?? mb_strtolower(trim($identifier));
        $key = 'login:'.OtpService::hashDestination($destination);
        $ipKey = 'login-ip:'.$ip;

        if (RateLimiter::tooManyAttempts($key, self::ATTEMPTS) || RateLimiter::tooManyAttempts($ipKey, self::ATTEMPTS * 4)) {
            $minutes = (int) ceil(max(RateLimiter::availableIn($key), RateLimiter::availableIn($ipKey)) / 60);

            throw ValidationException::withMessages([$field => "Too many attempts. Try again in {$minutes} minutes, or sign in with a code."])->status(429);
        }

        $user = $this->accounts->findByDestination($destination);
        $valid = $user !== null && $user->password !== null && $user->status === 'active' && Hash::check($password, $user->password);

        if (! $valid || ! $allowed($user)) {
            RateLimiter::hit($key, self::LOCK_SECONDS);
            RateLimiter::hit($ipKey, self::LOCK_SECONDS);
            $this->accounts->recordFailedLogin(PhoneNumber::maskAny($destination), $channel);

            throw ValidationException::withMessages([$field => 'That email, number or password is not right.']);
        }

        RateLimiter::clear($key);

        /** @var User $user */
        return $user;
    }
}
