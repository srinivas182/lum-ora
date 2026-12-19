<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Curriculum\LearnerSubjects;
use App\Domain\Placement\PlacementEngine;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use App\Models\PlacementSession;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The placement check (§5.2). The child gets questions and a neutral
 * "Thanks!" only; results are for the parent (and feed the plan in 3D).
 */
final class PlacementController extends Controller
{
    public function __construct(private readonly PlacementEngine $engine, private readonly LearnerSubjects $subjects) {}

    public function index(LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);

        return response()->json(['data' => $this->engine->overview($learner)]);
    }

    public function store(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $data = $request->validate(['subject' => ['required', 'string', 'max:24']]);
        $subject = $this->subjects->current($learner)->firstWhere('code', $data['subject']);
        abort_if($subject === null, 404);
        $session = $this->engine->start($learner, $subject);

        return response()->json(['data' => $this->present($session)], 201);
    }

    public function show(LearnerProfile $learner, PlacementSession $placement): JsonResponse
    {
        $this->authorizeSession($learner, $placement);

        return response()->json(['data' => $this->present($placement)]);
    }

    public function answer(Request $request, LearnerProfile $learner, PlacementSession $placement): JsonResponse
    {
        $this->authorizeSession($learner, $placement);
        $data = $request->validate([
            'item' => ['required', 'uuid'],
            'response' => ['required_without:answer', 'nullable', 'array', 'max:20'],
            'answer' => ['required_without:response', 'nullable'],
            'ms' => ['nullable', 'integer', 'min:0'],
        ]);
        $answer = $data['response'] ?? (is_scalar($data['answer'] ?? null) ? mb_substr((string) $data['answer'], 0, 60) : null);
        $next = $this->engine->answer($placement, $data['item'], $answer, $data['ms'] ?? null);

        return response()->json(['data' => ['message' => 'Thanks!', 'done' => $next === null, 'question' => $next]]);
    }

    /** "That's enough for now": ends the check with what it has. */
    public function finish(LearnerProfile $learner, PlacementSession $placement): JsonResponse
    {
        $this->authorizeSession($learner, $placement);
        $this->engine->finish($placement);

        return response()->json(['data' => ['done' => true, 'message' => 'Great, we know where to start.']]);
    }

    /** Parent view: "We found 3 topics to strengthen in Mathematics". */
    public function results(LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);
        $sessions = PlacementSession::query()->where('learner_profile_id', $learner->id)->where('status', 'done')->with('subject')->latest('id')->get()->unique('subject_id');
        $topicIds = $sessions->flatMap(fn (PlacementSession $s): array => [...array_column($s->gaps ?? [], 'topic_id'), $s->secure_topic_id])->filter()->unique();
        $topics = Topic::query()->with('grade')->whereIn('id', $topicIds)->get()->keyBy('id');

        return response()->json(['data' => $sessions->map(fn (PlacementSession $s): array => [
            'subject' => ['code' => $s->subject->code, 'name' => $s->subject->name],
            'finished_at' => $s->finished_at?->toIso8601String(),
            'strengthen' => collect($s->gaps ?? [])->map(fn (array $g): ?array => ($t = $topics->get($g['topic_id'])) !== null ? ['title' => $t->title, 'grade' => $t->grade->name, 'earlier_grade' => $g['level'] < 0] : null)->filter()->values(),
            'secure_up_to' => ($t = $topics->get($s->secure_topic_id)) !== null ? ['title' => $t->title, 'grade' => $t->grade->name] : null,
        ])->values()]);
    }

    private function authorizeSession(LearnerProfile $learner, PlacementSession $placement): void
    {
        Gate::authorize('personalise', $learner);
        abort_unless($placement->learner_profile_id === $learner->id, 404);
    }

    /** @return array<string, mixed> */
    private function present(PlacementSession $session): array
    {
        $question = $this->engine->current($session);

        return ['uuid' => $session->uuid, 'subject' => $session->subject->only(['code', 'name']), 'done' => $question === null, 'question' => $question];
    }
}
