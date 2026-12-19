<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Onboarding\OnboardingService;
use App\Http\Controllers\Controller;
use App\Http\Resources\LearnerResource;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Learner onboarding (Sprint 3C): state, save a step, finish. Same API for web and app. */
final class OnboardingController extends Controller
{
    public function __construct(private readonly OnboardingService $onboarding) {}

    public function show(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);

        return response()->json(['data' => $this->onboarding->state($learner, Gate::allows('manage', $learner))]);
    }

    public function update(Request $request, LearnerProfile $learner, string $step): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $data */
        $data = $request->all();
        $this->onboarding->save($learner, $step, $data, $user, Gate::allows('manage', $learner));

        return response()->json(['data' => $this->onboarding->state($learner->refresh(), Gate::allows('manage', $learner))]);
    }

    public function finish(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        /** @var User $user */
        $user = $request->user();
        $this->onboarding->finish($learner, $user);

        return response()->json(['data' => (new LearnerResource($learner->refresh()->load('grade')))->resolve($request)]);
    }
}
