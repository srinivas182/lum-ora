<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Family;

use App\Domain\Growth\Referrals;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Sprint 24B (S24-5, S24-8): a parent's referral code, link and counts, on web and app. */
final class ReferralController extends Controller
{
    public function __construct(private readonly Referrals $referrals) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->referrals->summary($this->parent($request))]);
    }

    public function update(Request $request): JsonResponse
    {
        $code = (string) $request->validate(['code' => ['required', 'string', 'max:24']])['code'];
        $this->referrals->changeCode($this->parent($request), $code);

        return $this->show($request);
    }

    private function parent(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasRole('parent') && $user->canUseAbility('guardian'), 403);

        return $user;
    }
}
