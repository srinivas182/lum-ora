<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Identity\AccountService;
use App\Domain\Identity\OtpPurpose;
use App\Domain\Identity\OtpService;
use App\Domain\Identity\TokenIssuer;
use App\Http\Controllers\Controller;
use App\Http\Resources\AccountResource;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/** Register, sign in, reset a password and sign out (learner app, token based). */
final class SessionController extends Controller
{
    public const PASSWORD_ATTEMPTS = 5;

    public const PASSWORD_LOCK_SECONDS = 900;

    public function __construct(
        private readonly OtpService $otp,
        private readonly AccountService $accounts,
        private readonly TokenIssuer $tokens,
    ) {}

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'verification_token' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email:rfc', 'max:191'],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['nullable', 'string', Password::defaults()],
            'locale' => ['nullable', 'in:en,zu'],
            'accept_terms' => ['accepted'],
            'device_name' => ['nullable', 'string', 'max:80'],
        ]);

        $verified = $this->otp->redeem($data['verification_token'], OtpPurpose::SignUp);

        if ($verified->isEmail() && empty($data['password'])) {
            throw ValidationException::withMessages(['password' => 'Choose a password for email sign-in.']);
        }
        $phone = null;
        if (! $verified->isEmail() || ! empty($data['phone'])) {
            $phone = $verified->isEmail() ? PhoneNumber::normalise((string) $data['phone']) : $verified->value;
            if ($phone === null) {
                throw ValidationException::withMessages(['phone' => 'Enter a valid mobile number.']);
            }
        }
        $email = $verified->isEmail() ? $verified->value : (isset($data['email']) ? mb_strtolower($data['email']) : null);

        if ($this->accounts->findByDestination($verified->value) !== null
            || ($email !== null && User::query()->where('email', $email)->exists())
            || ($phone !== null && User::query()->where('phone', $phone)->exists())) {
            return response()->json(['message' => 'This number or email already has a Lumora account. Sign in instead.', 'reason' => 'account_exists'], 409);
        }

        $user = $this->accounts->registerParent($verified, [
            'name' => $data['name'],
            'email' => $email,
            'phone' => $phone,
            'password' => $data['password'] ?? null,
            'locale' => $data['locale'] ?? 'en',
        ]);
        $this->accounts->recordLogin($user, 'register', 'app');

        return response()->json([
            'token' => $this->tokens->forAccount($user, (string) ($data['device_name'] ?? '')),
            'account' => new AccountResource($user),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'verification_token' => ['required_without:identifier', 'nullable', 'string', 'max:100'],
            'identifier' => ['required_without:verification_token', 'nullable', 'string', 'max:191'],
            'password' => ['required_with:identifier', 'nullable', 'string', 'max:255'],
            'device_name' => ['nullable', 'string', 'max:80'],
        ]);

        if (! empty($data['verification_token'])) {
            $verified = $this->otp->redeem($data['verification_token'], OtpPurpose::SignIn);
            $user = $this->accounts->findByDestination($verified->value);
            if (! $this->accounts->canUseCodeSignIn($user)) {
                throw ValidationException::withMessages(['verification_token' => 'We could not sign you in. Check the number or email and try again.']);
            }
            /** @var User $user */
            $this->accounts->recordLogin($user, $verified->isEmail() ? 'email_code' : 'phone_code', 'app');
        } else {
            $user = $this->passwordLogin((string) $data['identifier'], (string) $data['password'], (string) $request->ip());
        }

        return response()->json([
            'token' => $this->tokens->forAccount($user, (string) ($data['device_name'] ?? '')),
            'account' => new AccountResource($user),
        ]);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'verification_token' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $verified = $this->otp->redeem($data['verification_token'], OtpPurpose::ResetPassword);
        $user = $this->accounts->findByDestination($verified->value)
            ?? throw ValidationException::withMessages(['verification_token' => 'Your verification has expired. Please verify again.']);

        $user->forceFill(['password' => $data['password']])->save();
        $user->tokens()->delete();
        activity('auth')->performedOn($user)->causedBy($user)->event('password_reset')->log('Password reset; all devices signed out');

        return response()->json(['message' => 'Password changed. Please sign in again.']);
    }

    public function me(Request $request): AccountResource
    {
        /** @var User $user */
        $user = $request->user();

        return new AccountResource($user);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        // App sign-out revokes the token in use; web portals sign out through their session.
        $user->currentAccessToken()->delete();

        return response()->json(['message' => 'Signed out.']);
    }

    private function passwordLogin(string $identifier, string $password, string $ip): User
    {
        $destination = OtpService::normaliseDestination($identifier) ?? mb_strtolower(trim($identifier));
        $key = 'login:'.OtpService::hashDestination($destination);

        if (RateLimiter::tooManyAttempts($key, self::PASSWORD_ATTEMPTS) || RateLimiter::tooManyAttempts('login-ip:'.$ip, self::PASSWORD_ATTEMPTS * 4)) {
            throw ValidationException::withMessages(['identifier' => 'Too many attempts. Try again in '.(int) ceil(RateLimiter::availableIn($key) / 60).' minutes, or sign in with a code.'])->status(429);
        }

        $user = $this->accounts->findByDestination($destination);
        $valid = $user !== null && $user->password !== null && Hash::check($password, $user->password);

        // HQ staff sign in only through the HQ console with 2FA.
        if (! $valid || ! $this->accounts->canUseCodeSignIn($user)) {
            RateLimiter::hit($key, self::PASSWORD_LOCK_SECONDS);
            RateLimiter::hit('login-ip:'.$ip, self::PASSWORD_LOCK_SECONDS);
            $this->accounts->recordFailedLogin(PhoneNumber::maskAny($destination), 'app');

            throw ValidationException::withMessages(['identifier' => 'That email, number or password is not right.']);
        }

        RateLimiter::clear($key);
        /** @var User $user */
        $this->accounts->recordLogin($user, 'password', 'app');

        return $user;
    }
}
