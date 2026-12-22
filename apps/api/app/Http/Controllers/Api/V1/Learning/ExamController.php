<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Assessment\ExamEngine;
use App\Domain\Learners\AgeWorld;
use App\Http\Controllers\Controller;
use App\Models\ExamAttempt;
use App\Models\LearnerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Exams for learners (Sprint 18B): options, start, answer, pause and carry on, results. */
final class ExamController extends Controller
{
    public function __construct(private readonly ExamEngine $exams) {}

    public function index(LearnerProfile $learner): JsonResponse
    {
        $this->allowed($learner);

        return response()->json(['data' => $this->exams->options($learner)]);
    }

    public function topics(Request $request, LearnerProfile $learner): JsonResponse
    {
        $this->allowed($learner);

        return response()->json(['data' => $this->exams->topics($learner, (string) $request->validate(['subject' => ['required', 'string']])['subject'])]);
    }

    public function start(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $this->allowed($learner);
        $data = $request->validate(['kind' => ['required', Rule::in(['term', 'timed', 'mock'])], 'subject' => ['required_unless:kind,mock', 'string'], 'term' => ['required_if:kind,term', 'integer', 'between:1,4'],
            'topics' => ['required_if:kind,timed', 'array', 'max:8'], 'topics.*' => ['string'], 'minutes' => ['required_if:kind,timed', 'integer'], 'paper' => ['required_if:kind,mock', 'integer']]);
        $attempt = match ($data['kind']) {
            'term' => $this->exams->startTerm($learner, (string) $data['subject'], (int) $data['term']),
            'timed' => $this->exams->startTimed($learner, (string) $data['subject'], array_values(array_map('strval', (array) $data['topics'])), (int) $data['minutes']),
            default => $this->exams->startMock($learner, (int) $data['paper']),
        };

        return response()->json(['data' => $this->exams->view($attempt)], 201);
    }

    public function show(LearnerProfile $learner, ExamAttempt $exam): JsonResponse
    {
        $this->own($learner, $exam);

        return response()->json(['data' => $this->exams->view($exam)]);
    }

    public function respond(Request $request, LearnerProfile $learner, ExamAttempt $exam): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $this->own($learner, $exam);
        $data = $request->validate(['item' => ['required', 'string'], 'response' => ['present', 'array'], 'ms' => ['nullable', 'integer', 'min:0']]);
        $this->exams->answer($exam, $data['item'], $data['response'], $data['ms'] ?? null);

        return response()->json(['data' => $this->exams->view($exam->refresh())]);
    }

    public function pause(LearnerProfile $learner, ExamAttempt $exam): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $this->own($learner, $exam);
        $this->exams->pause($exam);

        return response()->json(['data' => $this->exams->view($exam->refresh())]);
    }

    public function resume(LearnerProfile $learner, ExamAttempt $exam): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $this->own($learner, $exam);
        $this->exams->resume($exam);

        return response()->json(['data' => $this->exams->view($exam->refresh())]);
    }

    public function finish(LearnerProfile $learner, ExamAttempt $exam): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $this->own($learner, $exam);
        $this->exams->finish($exam);

        return response()->json(['data' => $this->exams->view($exam->refresh())]);
    }

    private function allowed(LearnerProfile $learner): void
    {
        Gate::authorize('view', $learner);
        abort_if($learner->world() === AgeWorld::Little, 404);
    }

    private function own(LearnerProfile $learner, ExamAttempt $exam): void
    {
        $this->allowed($learner);
        abort_unless($exam->learner_profile_id === $learner->id, 404);
    }
}
