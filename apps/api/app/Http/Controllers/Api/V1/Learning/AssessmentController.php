<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Assessment\AssessmentEngine;
use App\Http\Controllers\Controller;
use App\Models\AssessmentAttempt;
use App\Models\LearnerProfile;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Topic checks and tests (Sprint 4C). The child never sees an upgrade offer; only the parent's view says what Premium adds. */
final class AssessmentController extends Controller
{
    public function __construct(private readonly AssessmentEngine $engine) {}

    /** What the learner can take on a topic, and how the last one went. */
    public function options(LearnerProfile $learner, Topic $topic): JsonResponse
    {
        Gate::authorize('view', $learner);
        $kind = $this->engine->kindFor($learner);
        $blueprint = $this->engine->blueprint($topic, $kind);
        $last = AssessmentAttempt::query()->where('learner_profile_id', $learner->id)->where('topic_id', $topic->id)->where('status', 'done')->latest('id')->first();
        $open = AssessmentAttempt::query()->where('learner_profile_id', $learner->id)->where('topic_id', $topic->id)->where('status', 'in_progress')->value('uuid');

        return response()->json(['data' => [
            'kind' => $kind,
            'questions' => array_sum((array) json_decode($blueprint->bands, true)),
            'minutes' => $blueprint->minutes,
            'calculator' => (bool) $blueprint->calculator,
            'in_progress' => $open,
            'last' => $last === null ? null : ['kind' => $last->kind, 'score' => (float) $last->score, 'finished_at' => $last->finished_at?->toIso8601String()],
        ]]);
    }

    /** Recent results; `tests_included` is only shown to a parent (upgrade card). */
    public function index(LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);
        $results = AssessmentAttempt::query()->with('topic:id,uuid,title')->where('learner_profile_id', $learner->id)->where('status', 'done')->latest('id')->limit(10)->get()
            ->map(fn (AssessmentAttempt $a): array => ['topic' => $a->topic->title, 'kind' => $a->kind, 'score' => (float) $a->score, 'finished_at' => $a->finished_at?->toIso8601String()]);

        return response()->json(['data' => ['results' => $results] + (Gate::allows('manage', $learner) ? ['tests_included' => $this->engine->kindFor($learner) === 'test'] : [])]);
    }

    public function start(Request $request, LearnerProfile $learner, Topic $topic): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $data = $request->validate(['kind' => ['nullable', Rule::in(['check', 'test'])]]);
        $attempt = $this->engine->start($learner, $topic, $data['kind'] ?? $this->engine->kindFor($learner));

        return response()->json(['data' => $this->present($attempt)], 201);
    }

    public function show(LearnerProfile $learner, AssessmentAttempt $attempt): JsonResponse
    {
        $this->own($learner, $attempt);

        return response()->json(['data' => $this->present($attempt)]);
    }

    public function respond(Request $request, LearnerProfile $learner, AssessmentAttempt $attempt): JsonResponse
    {
        $this->own($learner, $attempt);
        $data = $request->validate(['item' => ['required', 'uuid'], 'response' => ['present', 'nullable', 'array', 'max:20'], 'ms' => ['nullable', 'integer', 'min:0']]);
        /** @var array<string, mixed> $response */
        $response = $data['response'] ?? [];
        $next = $this->engine->answer($attempt, $data['item'], $response, $data['ms'] ?? null);

        return response()->json(['data' => ['question' => $next, 'last' => $next === null]]);
    }

    public function finish(LearnerProfile $learner, AssessmentAttempt $attempt): JsonResponse
    {
        $this->own($learner, $attempt);

        return response()->json(['data' => $this->engine->finish($attempt)]);
    }

    private function own(LearnerProfile $learner, AssessmentAttempt $attempt): void
    {
        Gate::authorize('personalise', $learner);
        abort_unless($attempt->learner_profile_id === $learner->id, 404);
    }

    /** @return array<string, mixed> */
    private function present(AssessmentAttempt $attempt): array
    {
        $blueprint = $attempt->test_blueprint_id !== null ? DB::table('test_blueprints')->find($attempt->test_blueprint_id) : null;

        return [
            'uuid' => $attempt->uuid,
            'kind' => $attempt->kind,
            'topic' => ['uuid' => $attempt->topic->uuid, 'title' => $attempt->topic->title],
            'minutes' => $blueprint->minutes ?? null,
            'calculator' => (bool) ($blueprint->calculator ?? false),
            'done' => $attempt->status === 'done',
            'question' => $this->engine->current($attempt),
            'result' => $attempt->status === 'done' ? $attempt->result : null,
        ];
    }
}
