<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Family;

use App\Domain\Access\Role;
use App\Domain\Identity\OtpPurpose;
use App\Domain\Identity\OtpService;
use App\Domain\Identity\ParentPinService;
use App\Http\Controllers\Api\V1\Auth\OtpController;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/** Parent PIN and signed-in devices. */
final class AccountController extends Controller
{
    public function __construct(private readonly ParentPinService $pins) {}

    public function setPin(Request $request, OtpService $otp): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($user->canUseAbility('guardian'), 403);
        $data = $request->validate([
            'pin' => ['required', 'string', 'confirmed'],
            'current_pin' => ['nullable', 'string'],
            'verification_token' => ['nullable', 'string', 'max:100'],
        ]);

        // A forgotten PIN is reset with a fresh sign-in code to the account's own phone or email.
        $recentlyVerified = false;
        if (! empty($data['verification_token'])) {
            $verified = $otp->redeem($data['verification_token'], OtpPurpose::SignIn);
            $recentlyVerified = in_array($verified->value, array_filter([$user->phone, $user->email]), true);
        }

        $this->pins->set($user, $data['pin'], $data['current_pin'] ?? null, $recentlyVerified);

        return response()->json(['message' => 'Parent PIN saved.']);
    }

    /**
     * Forgotten parent PIN: sends a sign-in code to the account's own phone (or
     * email). Works from a child's session on the family device too, because the
     * code only reaches the parent. The new PIN is then saved with setPin()
     * (app) or when leaving the child's world (website).
     */
    public function forgotPin(Request $request, OtpService $otp): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($user->hasRole(Role::Parent->value), 403);
        $destination = $user->phone ?? $user->email;
        abort_if($destination === null, 422, 'No phone or email on this account.');
        $challenge = $otp->issue($destination, OtpPurpose::SignIn, $request->ip());

        return response()->json(OtpController::presentChallenge($challenge, $otp), 201);
    }

    public function verifyPin(Request $request): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate(['pin' => ['required', 'string', 'max:8']]);

        $this->pins->check($user, $data['pin']);

        return response()->json(['ok' => true]);
    }

    public function devices(Request $request): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($user->canUseAbility('guardian'), 403);
        // A portal session (no app token) has no "current" device in this list.
        $currentId = $request->bearerToken() !== null ? $user->currentAccessToken()->getKey() : null;

        return response()->json(['data' => $user->tokens()->latest('last_used_at')->get()->map(fn (PersonalAccessToken $token): array => [
            'id' => $token->id,
            'name' => $token->name,
            'kind' => collect($token->abilities ?? [])->contains(fn (string $a) => str_starts_with($a, 'learner:')) ? 'child' : 'parent',
            'last_used_at' => $token->last_used_at?->toIso8601String(),
            'created_at' => $token->created_at?->toIso8601String(),
            'current' => $token->id === $currentId,
        ])]);
    }

    public function revokeDevice(Request $request, int $device): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($user->canUseAbility('guardian'), 403);

        $deleted = $user->tokens()->whereKey($device)->delete();
        abort_if($deleted === 0, 404);
        activity('account')->performedOn($user)->causedBy($user)->withProperties(['token' => $device])->event('device_revoked')->log('Device signed out');

        return response()->json(['message' => 'That device is signed out.']);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
