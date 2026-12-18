<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Access\StaffService;
use App\Domain\Identity\AccountService;
use App\Domain\Identity\PasswordAuthenticator;
use App\Domain\Identity\TwoFactor;
use App\Domain\Integrations\IntegrationCategory;
use App\Domain\Messaging\MessageRouter;
use App\Domain\Messaging\OutboundMessage;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ sign-in: email + password, then a mandatory authenticator code.
 * First sign-in (or after a reset) enrols 2FA and shows recovery codes once.
 * "Remember this device" skips the code for 30 days on that browser.
 */
final class HqAuthController extends Controller
{
    private const PENDING = 'hq.pending_user';

    private const ENROL_SECRET = 'hq.enrol_secret';

    private const TRUST_COOKIE = 'lumora_hq_trusted';

    private const TRUST_DAYS = 30;

    public function __construct(
        private readonly PasswordAuthenticator $passwords,
        private readonly AccountService $accounts,
        private readonly TwoFactor $twoFactor,
    ) {}

    public function signIn(): Response
    {
        return Inertia::render('hq/SignIn', ['status' => session('status')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:191'], 'password' => ['required', 'string', 'max:255']]);

        $user = $this->passwords->attempt($data['email'], $data['password'], (string) $request->ip(), 'hq',
            fn (User $u): bool => $this->accounts->isStaff($u), 'email');

        $request->session()->put(self::PENDING, $user->id);

        if ($user->two_factor_confirmed_at === null) {
            return redirect('/hq/two-factor/setup');
        }
        if ($this->trusted($request, $user)) {
            return $this->complete($request, $user, 'password+trusted_device');
        }

        return redirect('/hq/two-factor');
    }

    public function challenge(Request $request): Response|RedirectResponse
    {
        $user = $this->pending($request);
        if ($user === null || $user->two_factor_confirmed_at === null) {
            return redirect('/hq/sign-in');
        }

        return Inertia::render('hq/TwoFactor', ['email' => $user->email]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $user = $this->pending($request) ?? throw ValidationException::withMessages(['code' => 'Sign in again.']);
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:12', 'required_without:recovery_code'],
            'recovery_code' => ['nullable', 'string', 'max:20'],
            'remember_device' => ['sometimes', 'boolean'],
        ]);

        $key = 'hq-2fa:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Too many attempts. Wait a few minutes and try again.']);
        }

        $ok = ! empty($data['recovery_code'])
            ? $this->twoFactor->useRecoveryCode($user, (string) $data['recovery_code'])
            : $this->twoFactor->verify($user, (string) $user->two_factor_secret, (string) $data['code']);

        if (! $ok) {
            RateLimiter::hit($key, 300);
            $this->accounts->recordFailedLogin((string) $user->email, 'hq_2fa');

            throw ValidationException::withMessages(['code' => 'That code is not right. Check the time on your phone and try again.']);
        }
        RateLimiter::clear($key);

        if (! empty($data['remember_device'])) {
            Cookie::queue(self::TRUST_COOKIE, $this->trustValue($user), self::TRUST_DAYS * 24 * 60, '/hq', null, null, true, false, 'strict');
        }

        return $this->complete($request, $user, ! empty($data['recovery_code']) ? 'password+recovery_code' : 'password+totp');
    }

    public function setup(Request $request): Response|RedirectResponse
    {
        $user = $this->pending($request);
        if ($user === null) {
            return redirect('/hq/sign-in');
        }
        if ($user->two_factor_confirmed_at !== null) {
            return redirect('/hq/two-factor');
        }

        $secret = $request->session()->get(self::ENROL_SECRET) ?? $this->twoFactor->newSecret();
        $request->session()->put(self::ENROL_SECRET, $secret);

        return Inertia::render('hq/TwoFactorSetup', [
            'email' => $user->email,
            'secret' => trim(chunk_split((string) $secret, 4, ' ')),
            'uri' => $this->twoFactor->provisioningUri((string) $secret, (string) $user->email),
        ]);
    }

    public function confirmSetup(Request $request): Response
    {
        $user = $this->pending($request) ?? throw ValidationException::withMessages(['code' => 'Sign in again.']);
        $secret = (string) $request->session()->get(self::ENROL_SECRET);
        $data = $request->validate(['code' => ['required', 'string', 'max:12']]);

        if ($secret === '' || ! $this->twoFactor->verify($user, $secret, $data['code'])) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Scan the QR code again and enter the 6-digit code.']);
        }

        $codes = $this->twoFactor->newRecoveryCodes();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => array_map(fn (string $c): string => TwoFactor::hashRecoveryCode($c), $codes),
            'two_factor_confirmed_at' => now(),
        ])->save();
        $request->session()->forget(self::ENROL_SECRET);
        activity('auth')->performedOn($user)->causedBy($user)->event('two_factor_enabled')->log('Two-factor sign-in turned on');

        $this->complete($request, $user, 'password+totp_enrolment');

        return Inertia::render('hq/RecoveryCodes', ['codes' => $codes]);
    }

    public function invitation(string $token, StaffService $staff): Response
    {
        $invitation = $staff->findOpen($token);

        return Inertia::render('hq/AcceptInvite', [
            'token' => $token,
            'invitation' => $invitation !== null ? ['email' => $invitation->email, 'role' => $invitation->role->label()] : null,
        ]);
    }

    public function acceptInvitation(Request $request, string $token, StaffService $staff): RedirectResponse
    {
        $invitation = $staff->findOpen($token) ?? throw ValidationException::withMessages(['password' => 'This invitation has expired. Ask an HQ admin to invite you again.']);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ]);

        $user = $staff->accept($invitation, $data['name'], $data['password']);
        $request->session()->put(self::PENDING, $user->id);

        return redirect('/hq/two-factor/setup');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/hq/sign-in')->with('status', 'You are signed out.');
    }

    private function complete(Request $request, User $user, string $method): RedirectResponse
    {
        $request->session()->forget(self::PENDING);
        $knownDevice = DB::table('activity_log')->where('causer_id', $user->id)->where('event', 'login')
            ->where('properties->user_agent_hash', hash('sha256', (string) $request->userAgent()))->exists();

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        activity('auth')->performedOn($user)->causedBy($user)
            ->withProperties(['method' => $method, 'channel' => 'hq', 'ip' => $request->ip(), 'user_agent_hash' => hash('sha256', (string) $request->userAgent())])
            ->event('login')->log('Signed in to HQ');

        if (! $knownDevice && $user->email !== null) {
            $this->alertNewDevice($user, $request);
        }

        return redirect()->intended('/hq');
    }

    private function alertNewDevice(User $user, Request $request): void
    {
        $router = app(MessageRouter::class);
        if (! $router->available(IntegrationCategory::Email)) {
            return;
        }
        $router->send(new OutboundMessage(
            channel: IntegrationCategory::Email,
            to: (string) $user->email,
            text: 'Your Lumora HQ account was used to sign in from a new device or browser on '.now()->timezone('Africa/Johannesburg')->format('j M Y H:i')." (SAST).\n\nIf this was you, there is nothing to do. If not, ask an HQ admin to deactivate your account and reset your two-factor sign-in now.",
            purpose: 'security_alert',
            subject: 'New sign-in to Lumora HQ',
        ));
    }

    private function pending(Request $request): ?User
    {
        $id = $request->session()->get(self::PENDING);

        return is_int($id) ? User::query()->where('status', 'active')->find($id) : null;
    }

    private function trusted(Request $request, User $user): bool
    {
        $value = $request->cookie(self::TRUST_COOKIE);

        return is_string($value) && hash_equals($this->trustValue($user, $this->trustExpiry($value)), $value) && $this->trustExpiry($value) > now()->getTimestamp();
    }

    /** "userId|expiry|signature": the signature covers the 2FA secret, so a 2FA reset invalidates trusted devices. */
    private function trustValue(User $user, ?int $expiry = null): string
    {
        $expiry ??= now()->getTimestamp() + self::TRUST_DAYS * 86400;

        return $user->id.'|'.$expiry.'|'.hash_hmac('sha256', $user->id.'|'.$expiry.'|'.$user->two_factor_secret, (string) config('app.key'));
    }

    private function trustExpiry(string $value): int
    {
        return (int) (explode('|', $value)[1] ?? 0);
    }
}
