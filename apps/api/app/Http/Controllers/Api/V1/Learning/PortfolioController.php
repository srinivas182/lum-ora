<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Badges\Badges;
use App\Domain\Learners\LearnerSession;
use App\Domain\Portfolio\Portfolio;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Portfolio v1 and badge celebrations (Sprint 10C). The learner and their
 * family see the same portfolio; celebrations are only for the learner's own
 * session, so a parent opening the page never uses up the child's moment.
 */
final class PortfolioController extends Controller
{
    public function show(LearnerProfile $learner, Portfolio $portfolio): JsonResponse
    {
        Gate::authorize('view', $learner);

        return response()->json(['data' => $portfolio->show($learner)]);
    }

    /** Badges earned since the learner last looked, to celebrate once. */
    public function celebrations(Request $request, LearnerProfile $learner, Badges $badges): JsonResponse
    {
        Gate::authorize('view', $learner);

        return response()->json(['data' => LearnerSession::isLearner($request->user(), $learner) ? $badges->unseen($learner) : []]);
    }
}
