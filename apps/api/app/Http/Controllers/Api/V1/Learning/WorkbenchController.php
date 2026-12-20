<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Learners\LearnerSession;
use App\Domain\Workbench\Workbench;
use App\Http\Controllers\Controller;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\LearnerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Skills Workbench (Sprint 9A, spec §4.2). Anyone who may see the learner can
 * look; only the learner (teen or child session) builds and tests.
 */
final class WorkbenchController extends Controller
{
    public function __construct(private readonly Workbench $workbench) {}

    public function skills(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);

        return response()->json(['data' => ['skills' => $this->workbench->skills($learner, $this->lang($request, $learner)), 'can_build' => LearnerSession::isLearner($request->user(), $learner)]]);
    }

    public function show(Request $request, LearnerProfile $learner, Challenge $challenge): JsonResponse
    {
        Gate::authorize('view', $learner);
        abort_unless($this->workbench->available($learner, $challenge), 404);

        return response()->json(['data' => $this->workbench->show($learner, $challenge, $this->lang($request, $learner)) + ['can_build' => LearnerSession::isLearner($request->user(), $learner)]]);
    }

    public function start(Request $request, LearnerProfile $learner, Challenge $challenge): JsonResponse
    {
        $this->builder($request, $learner);
        abort_unless($this->workbench->available($learner, $challenge), 404);
        $attempt = $this->workbench->start($learner, $challenge);

        return response()->json(['data' => ['uuid' => $attempt->uuid, 'design' => $attempt->design]], 201);
    }

    public function save(Request $request, LearnerProfile $learner, ChallengeAttempt $attempt): JsonResponse
    {
        $this->own($request, $learner, $attempt);
        $this->workbench->save($attempt, $this->design($request, $attempt->challenge));

        return response()->json(['data' => ['saved' => true]]);
    }

    public function test(Request $request, LearnerProfile $learner, ChallengeAttempt $attempt): JsonResponse
    {
        $this->own($request, $learner, $attempt);

        return response()->json(['data' => $this->workbench->test($learner, $attempt, $this->design($request, $attempt->challenge))]);
    }

    public function hint(Request $request, LearnerProfile $learner, ChallengeAttempt $attempt): JsonResponse
    {
        $this->own($request, $learner, $attempt);
        $this->workbench->hint($attempt);

        return response()->json(['data' => ['hints_used' => $attempt->hints_used]]);
    }

    /**
     * The learner's design, validated for the challenge's engine.
     *
     * @return array<array-key, mixed>
     */
    private function design(Request $request, Challenge $challenge): array
    {
        if ($challenge->engine === 'lab') {
            $data = $request->validate([
                'design' => ['required', 'array:trials,answer'],
                'design.trials' => ['present', 'array', 'list', 'max:50'],
                'design.trials.*.inputs' => ['required', 'array', 'max:4'],
                'design.trials.*.inputs.*' => ['numeric', 'between:-100000,100000'],
                'design.answer' => ['nullable', 'integer', 'between:0,9'],
            ]);
            $trials = [];
            foreach ($data['design']['trials'] as $t) {
                $trials[] = ['inputs' => array_map(fn ($x): int|float => (float) $x == (int) $x ? (int) $x : (float) $x, (array) $t['inputs'])];
            }

            return ['trials' => $trials, 'answer' => isset($data['design']['answer']) ? (int) $data['design']['answer'] : null];
        }
        $data = $request->validate([
            'design' => ['present', 'array', 'list', 'max:200'],
            'design.*.kind' => ['required', 'string', 'max:12'],
            'design.*.material' => ['required', 'string', 'max:12'],
            'design.*.length' => ['required', 'integer', 'between:1,4'],
            'design.*.depth' => ['required', 'integer', 'between:1,2'],
            'design.*.x' => ['required', 'integer', 'between:0,63'],
            'design.*.y' => ['required', 'integer', 'between:0,63'],
            'design.*.z' => ['nullable', 'integer', 'between:0,63'],
        ]);
        $out = [];
        foreach ($data['design'] as $p) {
            $out[] = ['kind' => (string) $p['kind'], 'material' => (string) $p['material'], 'length' => (int) $p['length'], 'depth' => (int) $p['depth'], 'x' => (int) $p['x'], 'y' => (int) $p['y'], 'z' => (int) ($p['z'] ?? 0)];
        }

        return $out;
    }

    private function builder(Request $request, LearnerProfile $learner): void
    {
        abort_unless(LearnerSession::isLearner($request->user(), $learner), 403);
    }

    private function own(Request $request, LearnerProfile $learner, ChallengeAttempt $attempt): void
    {
        $this->builder($request, $learner);
        abort_unless($attempt->learner_profile_id === $learner->id, 404);
    }

    private function lang(Request $request, LearnerProfile $learner): string
    {
        $lang = $request->validate(['lang' => ['nullable', 'in:en,zu']])['lang'] ?? null;

        return is_string($lang) ? $lang : ($learner->home_language === 'zu' ? 'zu' : 'en');
    }
}
