<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Billing;

use App\Domain\Billing\BillingException;
use App\Domain\Billing\BillingService;
use App\Domain\Billing\FamilyPlans;
use App\Domain\Billing\Gateways;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use App\Models\Plan;
use App\Models\User;
use App\Support\ClientKind;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Sprint 23B: a parent's family plan. Read and change who is on it on web and
 * app; buy and cancel on the website (S23-9).
 */
final class FamilyPlanController extends Controller
{
    public function __construct(private readonly FamilyPlans $family, private readonly Gateways $gateways) {}

    public function show(Request $request): JsonResponse
    {
        $app = ClientKind::isApp($request);
        $data = $this->family->view($this->user($request), ! $app);
        if (! $app) {
            $data['gateways'] = $this->gateways->available();
            $data['gateway_modes'] = $this->gateways->modes();
            $data['prepaid_months'] = Gateways::PREPAID_MONTHS;
        }

        return response()->json(['data' => $data + ['manage_on_web' => $app]]);
    }

    public function checkout(Request $request): JsonResponse
    {
        $this->webOnly($request);
        $input = $request->validate([
            'plan' => ['required', 'string', Rule::exists('plans', 'key')->where('active', true)],
            'children' => ['required', 'array', 'list', 'min:2', 'max:3'], 'children.*' => ['uuid', 'distinct'],
            'gateway' => ['required', 'string', Rule::in(array_keys(Gateways::SUBSCRIPTION_GATEWAYS))],
            'months' => ['sometimes', 'integer', Rule::in(Gateways::PREPAID_MONTHS)],
        ]);
        $learners = LearnerProfile::query()->whereIn('uuid', $input['children'])->get();
        if ($learners->count() !== count($input['children'])) {
            throw new BillingException('A family plan can only include your own children.', 'not_your_child', 403);
        }
        // Keep the order the parent chose.
        $ordered = array_values(array_map(fn (string $u): LearnerProfile => $learners->firstWhere('uuid', $u), $input['children']));
        $redirect = $this->family->startCheckout($this->user($request), Plan::query()->where('key', $input['plan'])->firstOrFail(), $ordered, $input['gateway'], (int) ($input['months'] ?? 1));

        return response()->json(['data' => $redirect->toArray()]);
    }

    public function members(Request $request): JsonResponse
    {
        $input = $request->validate(['children' => ['required', 'array', 'list', 'min:1', 'max:3'], 'children.*' => ['uuid', 'distinct']]);
        $user = $this->user($request);
        $family = $this->family->current($user) ?? throw new BillingException('You don’t have a family plan yet.', 'no_family_plan', 404);
        $this->family->setMembers($family, $user, $input['children']);

        return $this->show($request);
    }

    public function cancel(Request $request, BillingService $billing): JsonResponse
    {
        $this->webOnly($request);
        $user = $this->user($request);
        $family = $this->family->current($user) ?? throw new BillingException('You don’t have a family plan yet.', 'no_family_plan', 404);
        $billing->cancel($family, $user);

        return $this->show($request);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->hasRole('parent') && $user->canUseAbility('guardian'), 403);

        return $user;
    }

    private function webOnly(Request $request): void
    {
        if (ClientKind::isApp($request)) {
            throw new BillingException('Family plans are bought and cancelled on the Lumora website.', 'manage_on_web', 403);
        }
    }
}
