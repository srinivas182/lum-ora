<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Identity\AccountService;
use App\Domain\Identity\OtpChannel;
use App\Domain\Identity\OtpPurpose;
use App\Domain\Identity\OtpService;
use App\Http\Controllers\Controller;
use App\Models\OtpChallenge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Request, resend and verify one-time codes (WhatsApp, SMS, email). */
final class OtpController extends Controller
{
    public function __construct(private readonly OtpService $otp, private readonly AccountService $accounts) {}

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'destination' => ['required', 'string', 'max:191'],
            'purpose' => ['required', Rule::in(array_map(fn (OtpPurpose $p) => $p->value, array_filter(OtpPurpose::cases(), fn (OtpPurpose $p) => $p->isPublic())))],
            'channel' => ['nullable', Rule::in([OtpChannel::WhatsApp->value, OtpChannel::Sms->value])],
        ]);

        $destination = OtpService::normaliseDestination($data['destination'])
            ?? throw ValidationException::withMessages(['destination' => 'Enter a valid mobile number or email address.']);
        $purpose = OtpPurpose::from($data['purpose']);
        $user = $this->accounts->findByDestination($destination);

        if ($purpose === OtpPurpose::SignUp && $user !== null) {
            return response()->json([
                'message' => 'This number or email already has a Lumora account. Sign in instead.',
                'reason' => 'account_exists',
            ], 409);
        }

        $silent = match ($purpose) {
            OtpPurpose::SignIn => ! $this->accounts->canUseCodeSignIn($user),
            OtpPurpose::ResetPassword => $user === null || $user->status !== 'active' || ($this->accounts->isStaff($user) && ! str_contains($destination, '@')),
            default => false,
        };

        $challenge = $this->otp->issue($destination, $purpose, $request->ip(), $silent, OtpChannel::tryFrom((string) ($data['channel'] ?? '')));

        return response()->json($this->present($challenge), 201);
    }

    public function resend(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'channel' => ['nullable', Rule::in([OtpChannel::WhatsApp->value, OtpChannel::Sms->value])],
        ]);

        $challenge = OtpChallenge::query()->find($data['challenge_id'])
            ?? throw ValidationException::withMessages(['challenge_id' => 'Start again to get a new code.']);

        $challenge = $this->otp->resend($challenge, OtpChannel::tryFrom((string) ($data['channel'] ?? '')), $request->ip());

        return response()->json($this->present($challenge));
    }

    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challenge_id' => ['required', 'string', 'max:64'],
            'code' => ['required', 'string', 'max:12'],
        ]);

        $token = $this->otp->verify($data['challenge_id'], $data['code']);

        return response()->json([
            'verification_token' => $token,
            'expires_in' => OtpService::VERIFICATION_TTL_MINUTES * 60,
        ]);
    }

    /** @return array<string, mixed> */
    private function present(OtpChallenge $challenge): array
    {
        return self::presentChallenge($challenge, $this->otp);
    }

    /**
     * The public shape of a challenge (also used by the learner website's forgot-PIN flow).
     *
     * @return array<string, mixed>
     */
    public static function presentChallenge(OtpChallenge $challenge, OtpService $otp): array
    {
        return [
            'challenge_id' => $challenge->id,
            'channel' => $challenge->channel->value,
            'destination_masked' => $challenge->destination_masked,
            'resend_after' => $otp->secondsUntilResend($challenge),
            'sms_fallback_after' => $challenge->channel === OtpChannel::WhatsApp && Str::startsWith($challenge->destination, '+27') ? OtpService::FALLBACK_AFTER_SECONDS : null,
            'expires_at' => $challenge->expires_at->toIso8601String(),
            'code_length' => 6,
        ];
    }
}
