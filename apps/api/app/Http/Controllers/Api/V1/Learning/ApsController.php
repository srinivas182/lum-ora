<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Learners\AgeWorld;
use App\Domain\Universities\MyAps;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** "My APS" (Sprint 14A): marks and results for learners aged 8–18; parents can see and help. Schools never see marks. */
final class ApsController extends Controller
{
    public function __construct(private readonly MyAps $aps) {}

    public function show(LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);
        abort_if($learner->world() === AgeWorld::Little, 404);

        return response()->json(['data' => $this->aps->report($learner)]);
    }

    public function save(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        abort_if($learner->world() === AgeWorld::Little, 404);
        $data = $request->validate([
            'marks' => ['present', 'array', 'max:10'],
            'marks.*.subject' => ['required', 'string', 'distinct', 'exists:subjects,code'],
            'marks.*.current' => ['nullable', 'integer', 'min:0', 'max:100'],
            'marks.*.target' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);
        $this->aps->saveMarks($learner, $data['marks']);

        return response()->json(['data' => $this->aps->report($learner)]);
    }
}
