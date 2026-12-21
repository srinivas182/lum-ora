<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\Role;
use App\Domain\Wallet\FamilyWallet;
use App\Domain\Wallet\TopUps;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/** The family lesson wallet for parents (Sprint 17B): statement and top-ups. */
final class WalletController extends Controller
{
    public function __construct(private readonly FamilyWallet $wallet, private readonly TopUps $topups) {}

    public function show(Request $request): JsonResponse
    {
        $user = $this->parent($request);

        return response()->json(['data' => $this->wallet->statement($user) + ['gateways' => $this->topups->gateways(), 'amounts' => TopUps::AMOUNTS]]);
    }

    public function topUp(Request $request): JsonResponse
    {
        $user = $this->parent($request);
        $data = $request->validate(['amount_cents' => ['required', 'integer'], 'gateway' => ['required', 'string'], 'return_url' => ['nullable', 'string', 'max:255']]);
        // Only send the family back to Lumora itself (website or the app's own link).
        $return = (string) ($data['return_url'] ?? '');
        if (! str_starts_with($return, (string) config('app.url')) && ! str_starts_with($return, 'lumora://')) {
            $return = url('/parent');
        }

        return response()->json(['data' => ['url' => $this->topups->start($user, (int) $data['amount_cents'], $data['gateway'], $return)->url]]);
    }

    private function parent(Request $request): User
    {
        $u = $request->user();
        abort_unless($u instanceof User && $u->hasRole(Role::Parent->value), 403);
        // Grown-ups only: not a child's token or the website's child mode.
        $token = $u->currentAccessToken();
        abort_if($token instanceof PersonalAccessToken && ! $token->can('guardian'), 403);
        abort_if($request->hasSession() && $request->session()->has('learn.child'), 403);

        return $u;
    }
}
