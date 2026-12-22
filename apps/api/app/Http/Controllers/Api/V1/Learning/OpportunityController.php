<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Learners\LearnerSession;
use App\Domain\Partners\Partners;
use App\Domain\Partners\Placements;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use App\Models\Opportunity;
use App\Models\OpportunityApplication;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Job shadowing and internships for learners and parents (Sprint 21B):
 * listings, applying (the parent approves a learner's application),
 * tracking, withdrawing, and the parent's answer to an offer.
 */
final class OpportunityController extends Controller
{
    public function __construct(private readonly Placements $placements) {}

    public function index(Request $request, LearnerProfile $learner): JsonResponse
    {
        $user = $this->allowed($request, $learner);
        $f = $request->validate(['type' => ['nullable', Rule::in(array_keys(Partners::LISTING_TYPES))], 'career' => ['nullable', 'string', 'max:120']]);

        return response()->json(['data' => $this->placements->forLearner($learner, $f, ! LearnerSession::isLearner($user, $learner))]);
    }

    public function apply(Request $request, LearnerProfile $learner, Opportunity $opportunity): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $user = $this->allowed($request, $learner);
        $data = $request->validate(['motivation' => ['required', 'string', 'max:1000'], 'share_cv' => ['boolean']]);
        $a = $this->placements->apply($learner, $user, LearnerSession::isLearner($user, $learner), $opportunity, $data['motivation'], (bool) ($data['share_cv'] ?? false));

        return response()->json(['data' => $this->placements->familyView($a, ! LearnerSession::isLearner($user, $learner))], 201);
    }

    public function withdraw(Request $request, LearnerProfile $learner, OpportunityApplication $application): JsonResponse
    {
        $user = $this->allowed($request, $learner);
        $this->placements->withdraw($learner, $application, $user);

        return response()->json(['data' => $this->placements->familyView($application->refresh(), ! LearnerSession::isLearner($user, $learner))]);
    }

    /** The parent accepts or declines a place (never from the child's own session). */
    public function offer(Request $request, LearnerProfile $learner, OpportunityApplication $application): JsonResponse
    {
        $user = $this->allowed($request, $learner);
        abort_if(LearnerSession::isLearner($user, $learner), 403);
        $data = $request->validate(['accept' => ['required', 'boolean']]);
        $this->placements->answerOffer($learner, $application, $user, (bool) $data['accept']);

        return response()->json(['data' => $this->placements->familyView($application->refresh(), true)]);
    }

    private function allowed(Request $request, LearnerProfile $learner): User
    {
        Gate::authorize('view', $learner);
        abort_unless($this->placements->allowed($learner), 404);
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
