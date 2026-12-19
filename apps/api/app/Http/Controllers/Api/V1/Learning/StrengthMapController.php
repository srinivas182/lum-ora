<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Strengths\StrengthMap;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** The Strength Map (Sprint 7A, spec §5): the child's session, a teen, or the parent. */
final class StrengthMapController extends Controller
{
    public function __construct(private readonly StrengthMap $map) {}

    public function show(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);
        $language = $request->validate(['lang' => ['nullable', 'in:en,zu']])['lang'] ?? ($learner->home_language === 'zu' ? 'zu' : 'en');

        return response()->json(['data' => $this->map->forLearner($learner, (string) $language) + ['history' => $this->map->history($learner), 'can_reset' => Gate::allows('manage', $learner)]]);
    }

    /** Only the parent can reset the map (§4.1). */
    public function destroy(LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);
        $this->map->reset($learner);

        return response()->json(['data' => ['reset' => true]]);
    }
}
