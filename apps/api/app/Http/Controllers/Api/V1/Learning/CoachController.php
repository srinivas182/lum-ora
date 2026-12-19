<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Coach\CoachEngine;
use App\Domain\Coach\OfflinePack;
use App\Http\Controllers\Controller;
use App\Models\CoachSession;
use App\Models\LearnerProfile;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** The coach player's API (Sprint 4A), the same for web and app. */
final class CoachController extends Controller
{
    public function __construct(private readonly CoachEngine $coach) {}

    public function start(Request $request, LearnerProfile $learner, Topic $topic): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $focus = $request->validate(['focus' => ['nullable', 'string', 'max:60']])['focus'] ?? null;

        return response()->json(['data' => $this->present($this->coach->start($learner, $topic, $focus))], 201);
    }

    public function show(LearnerProfile $learner, CoachSession $session): JsonResponse
    {
        $this->own($learner, $session);

        return response()->json(['data' => $this->present($session)]);
    }

    public function answer(Request $request, LearnerProfile $learner, CoachSession $session): JsonResponse
    {
        $this->own($learner, $session);
        $data = $request->validate(['item' => ['required', 'uuid'], 'response' => ['present', 'nullable', 'array', 'max:20'], 'ms' => ['nullable', 'integer', 'min:0']]);
        /** @var array<string, mixed> $response */
        $response = $data['response'] ?? [];

        return response()->json(['data' => $this->coach->answer($session, $data['item'], $response, $data['ms'] ?? null)]);
    }

    public function explanationSeen(LearnerProfile $learner, CoachSession $session): JsonResponse
    {
        $this->own($learner, $session);
        $session->update(['explanation_seen' => true]);

        return response()->json(['data' => ['ok' => true]]);
    }

    /** "That's enough for now". */
    public function finish(LearnerProfile $learner, CoachSession $session): JsonResponse
    {
        $this->own($learner, $session);
        $this->coach->finish($session);

        return response()->json(['data' => ['summary' => $session->refresh()->summary]]);
    }

    /** The app's offline pack: the next two plan topics. */
    public function offlinePack(LearnerProfile $learner, OfflinePack $pack): JsonResponse
    {
        Gate::authorize('personalise', $learner);

        return response()->json(['data' => $pack->build($learner)]);
    }

    /** Sessions done offline; every answer is re-marked here. */
    public function offlineSync(Request $request, LearnerProfile $learner, OfflinePack $pack): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $data = $request->validate([
            'sessions' => ['required', 'array', 'max:10'],
            'sessions.*.client_id' => ['required', 'string', 'max:64'],
            'sessions.*.topic' => ['required', 'uuid'],
            'sessions.*.explanation_seen' => ['boolean'],
            'sessions.*.answers' => ['required', 'array', 'min:1', 'max:15'],
            'sessions.*.answers.*.item' => ['required', 'uuid'],
            'sessions.*.answers.*.version' => ['nullable', 'integer'],
            'sessions.*.answers.*.response' => ['present', 'nullable', 'array'],
            'sessions.*.answers.*.ms' => ['nullable', 'integer', 'min:0'],
            'sessions.*.answers.*.answered_at' => ['required', 'date'],
        ]);
        $done = [];
        foreach ($data['sessions'] as $s) {
            $topic = $pack->topic($learner, $s['topic']);
            /** @var list<array{item: string, version?: int|null, response: array<string, mixed>, ms?: int|null, answered_at: string}> $answers */
            $answers = array_map(fn (array $a): array => ['response' => $a['response'] ?? []] + $a, $s['answers']);
            $session = $pack->sync($learner, $topic, $s['client_id'], $answers, (bool) ($s['explanation_seen'] ?? false));
            $done[] = ['client_id' => $s['client_id'], 'session' => $session->uuid, 'summary' => $session->summary];
        }

        return response()->json(['data' => $done]);
    }

    private function own(LearnerProfile $learner, CoachSession $session): void
    {
        Gate::authorize('personalise', $learner);
        abort_unless($session->learner_profile_id === $learner->id, 404);
    }

    /** @return array<string, mixed> */
    private function present(CoachSession $session): array
    {
        $question = $this->coach->current($session);
        $session->refresh();

        return [
            'uuid' => $session->uuid,
            'topic' => ['uuid' => $session->topic->uuid, 'title' => $session->topic->title],
            'explanation_seen' => $session->explanation_seen,
            'done' => $session->status === 'done',
            'question' => $question,
            'summary' => $session->summary,
        ];
    }
}
