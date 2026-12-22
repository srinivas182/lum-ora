<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Learners\AgeWorld;
use App\Domain\Plan\RevisionPlanner;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** The revision planner for learners and parents (Sprint 18C): exam dates, the plan, move and tick off sessions. */
final class RevisionController extends Controller
{
    public function __construct(private readonly RevisionPlanner $planner) {}

    public function show(LearnerProfile $learner): JsonResponse
    {
        $this->allowed($learner);

        return response()->json(['data' => $this->planner->view($learner)]);
    }

    public function exams(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $this->allowed($learner);
        $data = $request->validate(['exams' => ['present', 'array', 'max:20'], 'exams.*.subject' => ['required', 'string'], 'exams.*.label' => ['nullable', 'string', 'max:60'], 'exams.*.date' => ['required', 'date']]);
        $this->planner->setExams($learner, array_values($data['exams']));

        return response()->json(['data' => $this->planner->view($learner)]);
    }

    /** Use the dates Lumora suggests from the school calendar. */
    public function suggested(LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $this->allowed($learner);
        $keep = array_map(fn (array $e): array => ['subject' => $e['subject_code'], 'label' => $e['label'], 'date' => $e['date']], $this->planner->exams($learner));
        $add = array_map(fn (array $e): array => ['subject' => $e['subject_code'], 'label' => null, 'date' => $e['date']], $this->planner->suggest($learner));
        $this->planner->setExams($learner, [...$keep, ...$add], 'school');

        return response()->json(['data' => $this->planner->view($learner)]);
    }

    public function session(Request $request, LearnerProfile $learner, string $session): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $this->allowed($learner);
        $data = $request->validate(['date' => ['nullable', 'date'], 'status' => ['nullable', Rule::in(['planned', 'done', 'skipped'])]]);
        if (isset($data['date'])) {
            $this->planner->move($learner, $session, (string) $data['date']);
        }
        if (isset($data['status'])) {
            $this->planner->mark($learner, $session, (string) $data['status']);
        }

        return response()->json(['data' => $this->planner->view($learner)]);
    }

    private function allowed(LearnerProfile $learner): void
    {
        Gate::authorize('view', $learner);
        abort_if($learner->world() === AgeWorld::Little, 404);
    }
}
