<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Learners\LearnerSession;
use App\Domain\Safety\TextScreen;
use App\Domain\Workbench\DesignEngine;
use App\Domain\Workbench\MakeAndShow;
use App\Domain\Workbench\VentureCoach;
use App\Domain\Workbench\VentureEngine;
use App\Domain\Workbench\Workbench;
use App\Http\Controllers\Controller;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\ChallengeEvidence;
use App\Models\LearnerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
        if ($challenge->engine === 'make') {
            $data = $request->validate([
                'design' => ['required', 'array:evidence,reflection'],
                'design.evidence' => ['present', 'array', 'list', 'max:5'], 'design.evidence.*' => ['uuid'],
                'design.reflection' => ['nullable', 'string', 'max:600'],
            ]);

            return ['evidence' => array_values($data['design']['evidence']), 'reflection' => trim((string) ($data['design']['reflection'] ?? ''))];
        }
        if ($challenge->engine === 'design') {
            // Sprint 19B: a design document (shapes, text, icons on an artboard).
            $data = $request->validate([
                'design' => ['required', 'array:background,elements'], 'design.background' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'],
                'design.elements' => ['present', 'array', 'list', 'max:'.DesignEngine::MAX_ELEMENTS],
                'design.elements.*.id' => ['required', 'string', 'max:24'], 'design.elements.*.type' => ['required', Rule::in(['rect', 'ellipse', 'text', 'icon'])],
                'design.elements.*.x' => ['required', 'numeric', 'between:-2000,4000'], 'design.elements.*.y' => ['required', 'numeric', 'between:-2000,4000'],
                'design.elements.*.w' => ['required', 'numeric', 'between:1,4000'], 'design.elements.*.h' => ['required', 'numeric', 'between:1,4000'],
                'design.elements.*.fill' => ['required', 'string', 'regex:/^#[0-9a-fA-F]{6}$/'], 'design.elements.*.text' => ['nullable', 'string', 'max:200'],
                'design.elements.*.size' => ['nullable', 'numeric', 'between:8,160'], 'design.elements.*.bold' => ['nullable', 'boolean'], 'design.elements.*.align' => ['nullable', Rule::in(['left', 'center'])],
                'design.elements.*.icon' => ['nullable', 'string', 'max:8'], 'design.elements.*.role' => ['nullable', Rule::in(['headline', 'body', 'cta', 'logo'])],
            ]);
            $num = fn ($v): int|float => (float) $v == (int) $v ? (int) $v : round((float) $v, 1);

            return ['background' => strtolower($data['design']['background']), 'elements' => array_map(fn (array $e): array => array_filter([
                'id' => $e['id'], 'type' => $e['type'], 'x' => $num($e['x']), 'y' => $num($e['y']), 'w' => $num($e['w']), 'h' => $num($e['h']), 'fill' => strtolower($e['fill']),
                'text' => isset($e['text']) ? strip_tags((string) $e['text']) : null, 'size' => isset($e['size']) ? $num($e['size']) : null, 'bold' => isset($e['bold']) ? (bool) $e['bold'] : null,
                'align' => $e['align'] ?? null, 'icon' => $e['icon'] ?? null, 'role' => $e['role'] ?? null,
            ], fn ($v): bool => $v !== null), $data['design']['elements'])];
        }
        if ($challenge->engine === 'venture') {
            // Sprint 23A: a venture plan, cleaned to its fields and screened for contact details (S23-5).
            $data = $request->validate([
                'design' => ['required', 'array:idea,customer,price,pitch'], 'design.idea' => ['present', 'array'], 'design.customer' => ['present', 'array'],
                'design.customer.notes' => ['nullable', 'array', 'list', 'max:'.VentureEngine::LIMITS['notes']], 'design.price' => ['present', 'array'],
                'design.price.cost' => ['nullable', 'numeric', 'between:0,1000000'], 'design.price.price' => ['nullable', 'numeric', 'between:0,1000000'],
                'design.price.fixed' => ['nullable', 'numeric', 'between:0,1000000'], 'design.price.units' => ['nullable', 'integer', 'between:0,100000'],
                'design.pitch' => ['present', 'nullable', 'string', 'max:'.VentureEngine::LIMITS['pitch']],
            ]);
            $plan = $data['design'];
            foreach (['cost', 'price', 'fixed', 'units'] as $k) {
                $v = $plan['price'][$k] ?? null;
                $plan['price'][$k] = $v === null || $v === '' ? null : ((float) $v == (int) $v ? (int) $v : round((float) $v, 2));
            }
            $engine = app(VentureEngine::class);
            $plan = $engine->clean($plan);
            foreach ($engine->texts($plan) as $text) {
                if (($why = app(TextScreen::class)->refuse($text)) !== null) {
                    throw ValidationException::withMessages(['design' => $why]);
                }
            }

            return $plan;
        }
        if ($challenge->engine === 'code') {
            // Sprint 19A: a Lumora Code program (run again on the server when tested).
            $data = $request->validate(['design' => ['required', 'array:code'], 'design.code' => ['present', 'nullable', 'string', 'max:20000']]);

            return ['code' => (string) ($data['design']['code'] ?? '')];
        }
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

    /** Sprint 23A: Lum's feedback on one step of a venture plan (S23-4). Never decides the pass. */
    public function ventureFeedback(Request $request, LearnerProfile $learner, ChallengeAttempt $attempt, VentureCoach $coach): JsonResponse
    {
        $this->own($request, $learner, $attempt);
        abort_unless($attempt->challenge->engine === 'venture', 404);
        $section = $request->validate(['section' => ['required', Rule::in(VentureEngine::SECTIONS)]])['section'];
        $plan = $this->design($request, $attempt->challenge);
        $this->workbench->save($attempt, $plan);

        return response()->json(['data' => $coach->feedback($learner, $attempt, (string) $section, $plan, $this->lang($request, $learner))]);
    }

    /** Sprint 10B: upload one piece of Make & show evidence; checks run in the background. */
    public function upload(Request $request, LearnerProfile $learner, ChallengeAttempt $attempt, MakeAndShow $make): JsonResponse
    {
        $this->own($request, $learner, $attempt);
        abort_unless($attempt->challenge->engine === 'make', 404);
        $data = $request->validate(['kind' => ['required', Rule::in(ChallengeEvidence::KINDS)], 'file' => ['required', 'file', 'max:20480']]);
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $evidence = $make->upload($attempt, $learner, $data['kind'], $file);
        $lang = $learner->home_language === 'zu' ? 'zu' : 'en';
        $row = collect($this->workbench->evidence($learner, $attempt, $lang))->firstWhere('uuid', $evidence->uuid);

        return response()->json(['data' => $row], 201);
    }

    public function evidence(Request $request, LearnerProfile $learner, ChallengeAttempt $attempt): JsonResponse
    {
        $this->own($request, $learner, $attempt);
        $lang = $request->validate(['lang' => ['nullable', 'in:en,zu']])['lang'] ?? ($learner->home_language === 'zu' ? 'zu' : 'en');

        return response()->json(['data' => $this->workbench->evidence($learner, $attempt, (string) $lang)]);
    }

    public function removeEvidence(Request $request, LearnerProfile $learner, ChallengeEvidence $evidence, MakeAndShow $make): JsonResponse
    {
        abort_unless(LearnerSession::isLearner($request->user(), $learner) && $evidence->learner_profile_id === $learner->id, 404);
        $make->remove($evidence);

        return response()->json(['data' => ['removed' => true]]);
    }

    /**
     * Streams evidence from private storage. Until it passes its checks, only
     * the learner themselves can see it (S10-4); afterwards their family can too.
     */
    public function file(Request $request, LearnerProfile $learner, ChallengeEvidence $evidence): StreamedResponse
    {
        Gate::authorize('view', $learner);
        abort_unless($evidence->learner_profile_id === $learner->id, 404);
        abort_unless($evidence->status === 'passed' || LearnerSession::isLearner($request->user(), $learner), 404);
        $poster = $request->boolean('poster');
        $path = $poster ? $evidence->poster_path : $evidence->path;
        abort_if($path === null || ! Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Content-Type' => $poster ? 'image/jpeg' : $evidence->mime, 'Cache-Control' => 'private, max-age=300', 'X-Content-Type-Options' => 'nosniff']);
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
