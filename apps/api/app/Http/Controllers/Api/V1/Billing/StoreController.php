<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Billing;

use App\Domain\Billing\BillingException;
use App\Domain\Billing\EntitlementService;
use App\Domain\Billing\Stores\Jwt;
use App\Domain\Billing\Stores\StoreBilling;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use App\Models\Plan;
use App\Models\User;
use App\Support\ClientKind;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * In-app purchase (Sprint 3D): purchase intent and verification from the
 * apps, behind the parent PIN (a guardian token; never a child session).
 */
final class StoreController extends Controller
{
    public function __construct(private readonly StoreBilling $stores) {}

    public function intent(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);
        abort_unless(ClientKind::isApp($request), 403, 'In-app purchase is only in the Lumora app.');
        $data = $request->validate(['plan' => ['required', 'string', 'exists:plans,key'], 'store' => ['required', Rule::in(['apple', 'google'])]]);
        // Sprint 23B: never a second, store-billed plan for a child on the family plan.
        if (app(EntitlementService::class)->current($learner)?->isFamily()) {
            throw new BillingException("{$learner->first_name} is on your family plan. Take them off it on the website first.", 'family_plan');
        }

        return response()->json(['data' => $this->stores->intent($learner, Plan::query()->where('key', $data['plan'])->firstOrFail(), $this->user($request), $data['store'])], 201);
    }

    public function verifyApple(Request $request): JsonResponse
    {
        $this->guardian($request);
        $data = $request->validate([
            'transaction_id' => ['required_without:signed_transaction', 'nullable', 'string', 'max:64', 'regex:/^\d+$/'],
            'signed_transaction' => ['required_without:transaction_id', 'nullable', 'string', 'max:20000'],
        ]);
        // The app may send StoreKit's signed transaction; only its id is used, and the transaction is re-read from Apple.
        $id = $data['transaction_id'] ?? (string) (Jwt::payload((string) $data['signed_transaction'])['transactionId'] ?? '');
        abort_unless(preg_match('/^\d+$/', $id) === 1, 422, 'That is not an App Store transaction.');
        $sub = $this->stores->verifyApple($id, $this->user($request));

        return response()->json(['data' => ['status' => $sub->status->value, 'plan' => $sub->plan->key, 'period_end' => $sub->current_period_end?->toIso8601String()]]);
    }

    public function verifyGoogle(Request $request): JsonResponse
    {
        $this->guardian($request);
        $data = $request->validate(['purchase_token' => ['required', 'string', 'max:512']]);
        $sub = $this->stores->verifyGoogle($data['purchase_token'], $this->user($request));

        return response()->json(['data' => ['status' => $sub->status->value, 'plan' => $sub->plan->key, 'period_end' => $sub->current_period_end?->toIso8601String()]]);
    }

    private function guardian(Request $request): void
    {
        $user = $this->user($request);
        abort_unless($user->hasRole('parent') && $user->canUseAbility('guardian'), 403);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
