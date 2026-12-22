<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Learners\AgeWorld;
use App\Domain\Plan\RevisionPlanner;
use App\Domain\Progress\LearningDays;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** The consistency calendar and weekly goal (Sprint 5B). */
final class CalendarController extends Controller
{
    public function __construct(private readonly LearningDays $days) {}

    public function show(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);
        $month = $request->validate(['month' => ['nullable', 'date_format:Y-m']])['month'] ?? now(LearningDays::ZONE)->format('Y-m');

        return response()->json(['data' => $this->days->month($learner, $month) + ['can_set_goal' => $this->canSetGoal($request->user(), $learner),
            // Sprint 18C: days with planned revision.
            'revision' => app(RevisionPlanner::class)->plannedDays($learner, $month)]]);
    }

    /** 1–7 days: the parent always; the learner too from Sunrise Trail up (Little Builders' goal is the parent's). */
    public function update(Request $request, LearnerProfile $learner): JsonResponse
    {
        abort_unless($this->canSetGoal($request->user(), $learner), 403);
        $learner->update($request->validate(['weekly_goal' => ['required', 'integer', 'min:1', 'max:7']]));

        return response()->json(['data' => $this->days->week($learner)]);
    }

    private function canSetGoal(?User $user, LearnerProfile $learner): bool
    {
        if ($user === null) {
            return false;
        }

        return Gate::forUser($user)->allows('manage', $learner)
            || ($learner->world() !== AgeWorld::Little && Gate::forUser($user)->allows('personalise', $learner));
    }
}
