<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Home\LearnerHome;
use App\Domain\Plan\PlanGenerator;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** The Learn home in one call (Sprint 5A), and the parent's daily target. */
final class HomeController extends Controller
{
    public function __construct(private readonly LearnerHome $home, private readonly PlanGenerator $plans) {}

    public function show(LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);
        $this->plans->refreshIfTermChanged($learner);

        return response()->json(['data' => $this->home->build($learner)]);
    }

    /** Parent only: how many topics "Today" offers (1–6). */
    public function update(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);
        $data = $request->validate(['daily_target' => ['nullable', 'integer', 'min:1', 'max:6']]);
        $learner->update(['daily_target' => $data['daily_target'] ?? null]);

        return response()->json(['data' => ['daily_target' => $this->home->dailyTarget($learner)]]);
    }
}
