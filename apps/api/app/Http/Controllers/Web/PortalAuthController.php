<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domain\Access\Role;
use App\Domain\Consent\ConsentLedger;
use App\Domain\Consent\ConsentPurpose;
use App\Domain\Growth\Referrals;
use App\Domain\Identity\AccountService;
use App\Domain\Identity\OtpPurpose;
use App\Domain\Identity\OtpService;
use App\Domain\Identity\PasswordAuthenticator;
use App\Domain\Learners\ParentInvitationService;
use App\Http\Controllers\Controller;
use App\Models\ConsentText;
use App\Models\Grade;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Parent portal sign-in, stepped sign-up and sign-out. The screens call the
 * same code endpoints as the app (/api/v1/auth/otp/*) and then start a web
 * session here; later steps (children, consent, PIN) use /api/v1 with the
 * session cookie (Sanctum SPA mode), so there is one API for web and app.
 */
final class PortalAuthController extends Controller
{
    public function __construct(
        private readonly OtpService $otp,
        private readonly AccountService $accounts,
        private readonly PasswordAuthenticator $passwords,
    ) {}

    public function signIn(): Response
    {
        return Inertia::render('auth/SignIn', ['status' => session('status')]);
    }

    public function signUp(Request $request, ParentInvitationService $invitations): Response
    {
        $token = (string) $request->query('invite', '');
        $invitation = $token !== '' ? $invitations->findOpen($token) : null;

        return Inertia::render('auth/SignUp', [
            'languages' => config('lumora.languages'),
            'uiLocales' => config('lumora.ui_locales'),
            'grades' => Grade::query()->orderBy('sort')->get(['code', 'name', 'typical_age']),
            'consents' => $this->consentTexts(),
            'invitation' => $invitation !== null ? [
                'token' => $token,
                'first_name' => $invitation->teen_first_name,
                'date_of_birth' => $invitation->teen_date_of_birth->toDateString(),
            ] : null,
            'signedIn' => Auth::check(),
            'refCode' => Referrals::normalise((string) ($request->query('ref') ?? $request->cookie('lumora_ref') ?? '')),
        ]);
    }

    public function forgotPassword(): Response
    {
        return Inertia::render('auth/ForgotPassword');
    }

    public function join(string $token): RedirectResponse
    {
        return redirect('/sign-up?invite='.urlencode($token));
    }

    /** Start a web session with a verified code or with email/phone + password. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'verification_token' => ['required_without:identifier', 'nullable', 'string', 'max:100'],
            'identifier' => ['required_without:verification_token', 'nullable', 'string', 'max:191'],
            'password' => ['required_with:identifier', 'nullable', 'string', 'max:255'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        // Parents, teens with their own login, and School Hub staff (Sprint 10D). HQ staff use /hq.
        $parentsOnly = fn (?User $u): bool => $u !== null && $this->accounts->canUseCodeSignIn($u) && $u->hasAnyRole([Role::Parent->value, Role::Learner->value, Role::SchoolAdmin->value, Role::SchoolEducator->value, Role::Teacher->value, Role::Mentor->value, Role::Judge->value, Role::Host->value]);

        if (! empty($data['verification_token'])) {
            $verified = $this->otp->redeem($data['verification_token'], OtpPurpose::SignIn);
            $user = $this->accounts->findByDestination($verified->value);
            if (! $parentsOnly($user)) {
                throw ValidationException::withMessages(['identifier' => 'We could not sign you in. Check the number or email and try again.']);
            }
            $method = $verified->isEmail() ? 'email_code' : 'phone_code';
        } else {
            $user = $this->passwords->attempt((string) $data['identifier'], (string) $data['password'], (string) $request->ip(), 'web', $parentsOnly);
            $method = 'password';
        }

        /** @var User $user */
        Auth::guard('web')->login($user, (bool) ($data['remember'] ?? false));
        $request->session()->regenerate();
        $this->accounts->recordLogin($user, $method, 'web');

        $home = match (true) {
            $user->hasRole(Role::Parent->value) => '/parent',
            $user->hasRole(Role::Learner->value) => '/learn',
            $user->hasRole(Role::Teacher->value), $user->hasRole(Role::Mentor->value) => '/teach',
            $user->hasRole(Role::Judge->value) => '/judge',
            $user->hasRole(Role::Host->value) => '/host', // Sprint 21A
            default => '/school',
        };

        return response()->json(['redirect' => session()->pull('url.intended', $home)]);
    }

    /** Create the parent account from a verified code and sign in (sign-up step 3). */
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
            'role' => ['nullable', 'in:parent,teacher,mentor,host'],
            'ref' => ['nullable', 'string', 'max:30'], // Sprint 24B: referral or campaign code
        ]);

        $verified = $this->otp->redeem($data['verification_token'], OtpPurpose::SignUp);
        if ($verified->isEmail() && empty($data['password'])) {
            throw ValidationException::withMessages(['password' => 'Choose a password for email sign-in.']);
        }

        $phone = $verified->isEmail() ? (empty($data['phone']) ? null : PhoneNumber::normalise((string) $data['phone'])) : $verified->value;
        if ($verified->isEmail() && ! empty($data['phone']) && $phone === null) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid mobile number.']);
        }
        $email = $verified->isEmail() ? $verified->value : (empty($data['email']) ? null : mb_strtolower((string) $data['email']));

        if (($email !== null && User::query()->where('email', $email)->exists()) || ($phone !== null && User::query()->where('phone', $phone)->exists())) {
            throw ValidationException::withMessages(['email' => 'This number or email already has a Lumora account. Sign in instead.']);
        }

        $details = ['name' => $data['name'], 'email' => $email, 'phone' => $phone, 'password' => $data['password'] ?? null, 'locale' => $data['locale'] ?? 'en'];
        $role = $data['role'] ?? 'parent';
        $teacher = in_array($role, ['teacher', 'mentor'], true);
        $user = match ($role) {
            'teacher' => $this->accounts->registerTeacher($verified, $details),
            'mentor' => $this->accounts->registerMentor($verified, $details),
            'host' => $this->accounts->registerHost($verified, $details),
            default => $this->accounts->registerParent($verified, $details),
        };

        if ($role === 'parent') {
            app(Referrals::class)->attach($user, $data['ref'] ?? $request->cookie('lumora_ref'));
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $this->accounts->recordLogin($user, 'register', 'web');

        return response()->json(['ok' => true, 'redirect' => $role === 'host' ? '/host' : ($teacher ? '/teach' : null)], 201);
    }

    /** Sprint 24B: a shared referral or campaign link, remembered for 30 days, then sign-up. */
    public function referralLink(string $code): RedirectResponse
    {
        $code = Referrals::normalise($code) ?? '';

        return redirect('/sign-up?ref='.urlencode($code))->withCookie(cookie('lumora_ref', $code, 60 * 24 * 30, httpOnly: true, sameSite: 'lax'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/sign-in')->with('status', 'You are signed out.');
    }

    /** @return list<array{purpose: string, required: bool, title: string, body: string, is_draft: bool}> */
    private function consentTexts(): array
    {
        $texts = ConsentText::query()->where('policy_version', ConsentLedger::POLICY_VERSION)->where('locale', 'en')->get()->keyBy(fn (ConsentText $t) => $t->purpose->value);

        return array_map(fn (ConsentPurpose $p): array => [
            'purpose' => $p->value,
            'required' => $p->isRequired(),
            'title' => $texts->get($p->value)->title ?? $p->description(),
            'body' => $texts->get($p->value)->body ?? $p->explanation(),
            'is_draft' => $texts->get($p->value)->is_draft ?? true,
        ], ConsentPurpose::cases());
    }
}
