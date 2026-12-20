<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Family\Approvals;
use App\Domain\Family\ParentDashboard;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Parent dashboard, controls and approvals (Sprint 6D), on the website and in the app. */
final class ParentController extends Controller
{
    public function __construct(private readonly ParentDashboard $dashboard, private readonly Approvals $approvals) {}

    public function family(Request $request): JsonResponse
    {
        $user = $this->parent($request);

        return response()->json(['data' => $this->dashboard->family($user)]);
    }

    public function child(LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);

        return response()->json(['data' => $this->dashboard->child($learner)]);
    }

    public function controls(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);
        $data = $request->validate([
            'daily_minutes' => ['nullable', 'integer', 'min:10', 'max:300'],
            'bedtime' => ['nullable', 'date_format:H:i'],
            'lum_enabled' => ['sometimes', 'boolean'],
            'break_minutes' => ['sometimes', 'nullable', 'integer', 'in:0,10,15,20,25,30,40,45,60'],
        ]);
        $learner->update(array_intersect_key($data, array_flip(['daily_minutes', 'bedtime', 'lum_enabled', 'break_minutes'])));
        activity('family')->causedBy($request->user())->performedOn($learner)->event('controls_updated')->withProperties($data)->log('Learning controls updated');

        return response()->json(['data' => $this->dashboard->child($learner->fresh() ?? $learner)['controls']]);
    }

    /** A learner (usually a teen) asks for a change: subjects or a plan upgrade. */
    public function request(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $data = $request->validate([
            'kind' => ['required', 'in:subjects,plan'],
            'codes' => ['required_if:kind,subjects', 'array', 'max:20'], 'codes.*' => ['string', 'max:24'],
            'plan' => ['required_if:kind,plan', 'in:premium,platinum'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        $payload = $data['kind'] === 'subjects' ? ['codes' => $data['codes']] : array_filter(['plan' => $data['plan'], 'note' => $data['note'] ?? null]);
        $approval = $this->approvals->request($learner, $this->user($request), $data['kind'], $payload);

        return response()->json(['data' => ['uuid' => $approval->uuid, 'status' => $approval->status]], 201);
    }

    public function decide(Request $request, string $approval): JsonResponse
    {
        $data = $request->validate(['decision' => ['required', 'in:approve,decline']]);

        return response()->json(['data' => $this->approvals->decide($approval, $this->parent($request), $data['decision'] === 'approve')]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }

    /** A parent acting as themselves (not a child's session on their device). */
    private function parent(Request $request): User
    {
        $user = $this->user($request);
        abort_unless($user->hasRole('parent') && $user->canUseAbility('guardian') && User::webChildMode() === null, 403);

        return $user;
    }
}
