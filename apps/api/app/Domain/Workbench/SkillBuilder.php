<?php

declare(strict_types=1);

namespace App\Domain\Workbench;

use App\Domain\Workbench\Code\CodeEngine;
use App\Models\Challenge;
use App\Models\ModelAsset;
use App\Models\SkillLevel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * HQ Skill Builder (Sprint 9D, spec §4.4): validates and saves challenges
 * built without code.
 *
 * - The scene, allowed parts, tests, steps, start and reference solution are
 *   all checked against the engine's rules.
 * - A challenge can only be published when HQ's reference solution passes
 *   its own tests on the server, and the start design is valid.
 * - Changing the scene, parts or tests of a published challenge bumps its
 *   version, so learners' saved designs for the old version start fresh.
 * - Only approved, licensed 3D models can be attached (S9-5).
 */
final class SkillBuilder
{
    public function __construct(private readonly WorkbenchEngine $engine, private readonly LabEngine $labs) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function validate(array $input): array
    {
        if (($input['engine'] ?? 'build') === 'lab') {
            return $this->validateLab($input);
        }
        if (($input['engine'] ?? 'build') === 'make') {
            return $this->validateMake($input);
        }
        if (($input['engine'] ?? 'build') === 'code') {
            return $this->validateCode($input);
        }
        if (($input['engine'] ?? 'build') === 'venture') {
            return $this->validateVenture($input);
        }
        $text = fn (int $max): array => ['required', 'string', 'max:'.$max];
        $data = Validator::make($input, [
            'title' => ['required', 'array'], 'title.en' => $text(80), 'title.zu' => $text(100),
            'brief' => ['required', 'array'], 'brief.en' => $text(300), 'brief.zu' => $text(400),
            'minutes' => ['required', 'integer', 'between:2,30'],
            'status' => ['required', Rule::in(['draft', 'published', 'withdrawn'])],
            'scene' => ['required', 'array'],
            'scene.width' => ['required', 'integer', 'between:4,16'],
            'scene.height' => ['required', 'integer', 'between:3,10'],
            'scene.depth' => ['nullable', 'integer', 'between:1,4'],
            'scene.ground' => ['required', 'array', 'list'],
            'scene.ground.*' => ['integer', 'min:0'],
            'scene.road' => ['nullable', 'integer', 'min:1'],
            'parts' => ['required', 'array', 'list', 'min:1', 'max:8'],
            'parts.*.kind' => ['required', Rule::in(WorkbenchEngine::KINDS)],
            'parts.*.materials' => ['required', 'array', 'list', 'min:1'],
            'parts.*.materials.*' => [Rule::in(array_keys(WorkbenchEngine::MATERIALS))],
            'parts.*.lengths' => ['nullable', 'array', 'list'], 'parts.*.lengths.*' => ['integer', 'between:1,4'],
            'parts.*.depths' => ['nullable', 'array', 'list'], 'parts.*.depths.*' => ['integer', 'between:1,2'],
            'tests' => ['required', 'array', 'list', 'min:1', 'max:4'],
            'tests.*.key' => ['required', Rule::in(['reach', 'load', 'stability', 'limit'])],
            'tests.*.load' => ['nullable', 'integer', 'between:1,100'],
            'tests.*.height' => ['nullable', 'integer', 'between:1,10'],
            'tests.*.parts' => ['nullable', 'integer', 'between:1,50'],
            'tests.*.budget' => ['nullable', 'integer', 'between:1,500'],
            'steps' => ['required', 'array', 'list', 'min:1', 'max:6'],
            'steps.*.text' => ['required', 'array'], 'steps.*.text.en' => $text(160), 'steps.*.text.zu' => $text(220),
            'steps.*.hint' => ['nullable', 'array'], 'steps.*.hint.en' => ['nullable', 'string', 'max:240'], 'steps.*.hint.zu' => ['nullable', 'string', 'max:320'],
            'steps.*.check' => ['nullable', 'array'],
            'steps.*.check.key' => ['required_with:steps.*.check', Rule::in(['placed', 'reach', 'load', 'stability', 'limit'])],
            'steps.*.check.kind' => ['nullable', Rule::in(WorkbenchEngine::KINDS)], 'steps.*.check.min' => ['nullable', 'integer', 'between:1,50'],
            'steps.*.check.load' => ['nullable', 'integer', 'between:1,100'], 'steps.*.check.height' => ['nullable', 'integer', 'between:1,10'],
            'steps.*.check.parts' => ['nullable', 'integer', 'between:1,50'], 'steps.*.check.budget' => ['nullable', 'integer', 'between:1,500'],
            'start' => ['present', 'array', 'list', 'max:100'],
            'solution' => ['present', 'array', 'list', 'max:200'],
            'start.*.kind' => ['required', 'string', 'max:12'], 'solution.*.kind' => ['required', 'string', 'max:12'],
            'start.*.material' => ['required', 'string', 'max:12'], 'solution.*.material' => ['required', 'string', 'max:12'],
            'start.*.length' => ['required', 'integer', 'between:1,4'], 'solution.*.length' => ['required', 'integer', 'between:1,4'],
            'start.*.depth' => ['required', 'integer', 'between:1,2'], 'solution.*.depth' => ['required', 'integer', 'between:1,2'],
            'start.*.x' => ['required', 'integer', 'between:0,63'], 'solution.*.x' => ['required', 'integer', 'between:0,63'],
            'start.*.y' => ['required', 'integer', 'between:0,63'], 'solution.*.y' => ['required', 'integer', 'between:0,63'],
            'start.*.z' => ['nullable', 'integer', 'between:0,63'], 'solution.*.z' => ['nullable', 'integer', 'between:0,63'],
            'model_ids' => ['nullable', 'array', 'list'], 'model_ids.*' => ['uuid'],
        ])->validate();

        $scene = $data['scene'];
        if (count($scene['ground']) !== (int) $scene['width']) {
            throw ValidationException::withMessages(['scene.ground' => 'Give a ground height for every column.']);
        }
        foreach ($scene['ground'] as $g) {
            if ((int) $g >= (int) $scene['height']) {
                throw ValidationException::withMessages(['scene.ground' => 'The ground must be lower than the scene height.']);
            }
        }
        if (in_array('load', array_column($data['tests'], 'key'), true) || in_array('reach', array_column($data['tests'], 'key'), true)) {
            if (! isset($scene['road']) || $this->engine->gap($scene) === null) {
                throw ValidationException::withMessages(['scene.road' => 'Bridge tests need a road height and a gap lower than it.']);
            }
        }
        foreach ($data['tests'] as $i => $test) {
            $need = ['load' => 'load', 'stability' => 'height'][$test['key']] ?? null;
            if ($need !== null && ! isset($test[$need])) {
                throw ValidationException::withMessages(["tests.{$i}.{$need}" => 'Set a value for this test.']);
            }
            if ($test['key'] === 'limit' && ! isset($test['parts']) && ! isset($test['budget'])) {
                throw ValidationException::withMessages(["tests.{$i}" => 'A limit needs a number of parts or a budget.']);
            }
        }
        foreach (['start', 'solution'] as $key) {
            $data[$key] = array_map(fn (array $p): array => [
                'kind' => (string) ($p['kind'] ?? ''), 'material' => (string) ($p['material'] ?? ''), 'length' => (int) ($p['length'] ?? 1), 'depth' => (int) ($p['depth'] ?? 1),
                'x' => (int) ($p['x'] ?? 0), 'y' => (int) ($p['y'] ?? 0), 'z' => (int) ($p['z'] ?? 1),
            ], $data[$key]);
        }
        if ($data['start'] !== [] && $this->engine->validate($scene, $data['start'], $data['parts']) !== []) {
            throw ValidationException::withMessages(['start' => 'The starting parts do not fit the scene or are not allowed.']);
        }
        $ids = array_values(array_unique($data['model_ids'] ?? []));
        if ($ids !== [] && ModelAsset::query()->whereIn('uuid', $ids)->where('status', 'approved')->count() !== count($ids)) {
            throw ValidationException::withMessages(['model_ids' => 'Only approved, licensed 3D models can be used.']);
        }
        $data['model_ids'] = $ids;
        $data['engine'] = 'build';

        return $data;
    }

    /**
     * Sprint 10A: a lab challenge. The variables must belong to the model,
     * the question needs 2–4 options with one correct, and the reference
     * solution is a set of trials and the right answer.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validateLab(array $input): array
    {
        $text = fn (int $max): array => ['required', 'string', 'max:'.$max];
        $data = Validator::make($input, [
            'title' => ['required', 'array'], 'title.en' => $text(80), 'title.zu' => $text(100),
            'brief' => ['required', 'array'], 'brief.en' => $text(300), 'brief.zu' => $text(400),
            'minutes' => ['required', 'integer', 'between:2,30'],
            'status' => ['required', Rule::in(['draft', 'published', 'withdrawn'])],
            'scene' => ['required', 'array'], 'scene.model' => ['required', Rule::in(array_keys(LabEngine::MODELS))],
            'scene.variables' => ['required', 'array', 'list', 'min:1', 'max:3'],
            'scene.variables.*.key' => ['required', 'string'], 'scene.variables.*.unit' => ['nullable', 'string', 'max:8'],
            'scene.variables.*.min' => ['required', 'numeric'], 'scene.variables.*.max' => ['required', 'numeric'],
            'scene.variables.*.step' => ['required', 'numeric', 'gt:0'], 'scene.variables.*.start' => ['required', 'numeric'],
            'trials_min' => ['required', 'integer', 'between:1,10'], 'one_change' => ['required', 'boolean'],
            'question' => ['required', 'array'], 'question.en' => $text(200), 'question.zu' => $text(260),
            'options' => ['required', 'array', 'list', 'min:2', 'max:4'], 'options.*.en' => $text(120), 'options.*.zu' => $text(160),
            'correct' => ['required', 'integer', 'min:0'],
            'steps' => ['required', 'array', 'list', 'min:1', 'max:6'],
            'steps.*.text' => ['required', 'array'], 'steps.*.text.en' => $text(160), 'steps.*.text.zu' => $text(220),
            'steps.*.hint' => ['nullable', 'array'], 'steps.*.hint.en' => ['nullable', 'string', 'max:240'], 'steps.*.hint.zu' => ['nullable', 'string', 'max:320'],
            'steps.*.check' => ['nullable', 'array'], 'steps.*.check.key' => ['required_with:steps.*.check', Rule::in(['trials'])], 'steps.*.check.min' => ['nullable', 'integer', 'between:1,10'],
            'solution' => ['required', 'array'], 'solution.trials' => ['present', 'array', 'list', 'max:20'], 'solution.trials.*.inputs' => ['required', 'array'], 'solution.trials.*.inputs.*' => ['numeric'],
            'solution.answer' => ['nullable', 'integer'],
        ])->validate();
        $model = $data['scene']['model'];
        $variables = [];
        foreach ($data['scene']['variables'] as $i => $v) {
            if (! in_array($v['key'], LabEngine::MODELS[$model], true) || $v['min'] >= $v['max'] || $v['start'] < $v['min'] || $v['start'] > $v['max']) {
                throw ValidationException::withMessages(["scene.variables.{$i}" => 'Each variable must belong to the model, with min below max and the start inside the range.']);
            }
            $variables[] = ['key' => $v['key'], 'min' => $this->n($v['min']), 'max' => $this->n($v['max']), 'step' => $this->n($v['step']), 'unit' => (string) ($v['unit'] ?? ''), 'start' => $this->n($v['start'])];
        }
        if ($data['correct'] >= count($data['options'])) {
            throw ValidationException::withMessages(['correct' => 'Choose which option is correct.']);
        }
        $trials = array_map(fn (array $t): array => ['inputs' => array_map(fn ($x): int|float => $this->n($x), $t['inputs'])], $data['solution']['trials']);

        return [
            'engine' => 'lab', 'title' => $data['title'], 'brief' => $data['brief'], 'minutes' => $data['minutes'], 'status' => $data['status'],
            'scene' => ['model' => $model, 'variables' => $variables], 'parts' => [],
            'tests' => [['key' => 'trials', 'min' => $data['trials_min'], 'one_change' => $data['one_change']], ['key' => 'answer', 'question' => $data['question'], 'options' => $data['options'], 'correct' => $data['correct']]],
            'steps' => $data['steps'], 'start' => [], 'solution' => ['trials' => $trials, 'answer' => isset($data['solution']['answer']) ? (int) $data['solution']['answer'] : null], 'model_ids' => [],
        ];
    }

    /**
     * Sprint 10B: a Make & show challenge. No reference solution: each
     * learner's own evidence is checked automatically.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validateMake(array $input): array
    {
        $text = fn (int $max): array => ['required', 'string', 'max:'.$max];
        $data = Validator::make($input, [
            'title' => ['required', 'array'], 'title.en' => $text(80), 'title.zu' => $text(100),
            'brief' => ['required', 'array'], 'brief.en' => $text(300), 'brief.zu' => $text(400),
            'minutes' => ['required', 'integer', 'between:5,120'],
            'status' => ['required', Rule::in(['draft', 'published', 'withdrawn'])],
            'materials' => ['present', 'array', 'list', 'max:8'], 'materials.*.en' => $text(80), 'materials.*.zu' => $text(100),
            'safety' => ['nullable', 'array'], 'safety.en' => ['nullable', 'string', 'max:200'], 'safety.zu' => ['nullable', 'string', 'max:260'],
            'kinds' => ['required', 'array', 'list', 'min:1'], 'kinds.*' => [Rule::in(['photo', 'video', 'voice'])],
            'evidence_min' => ['required', 'integer', 'between:1,5'], 'reflection_words' => ['required', 'integer', 'between:0,80'],
            'steps' => ['required', 'array', 'list', 'min:1', 'max:6'],
            'steps.*.text' => ['required', 'array'], 'steps.*.text.en' => $text(160), 'steps.*.text.zu' => $text(220),
            'steps.*.hint' => ['nullable', 'array'], 'steps.*.hint.en' => ['nullable', 'string', 'max:240'], 'steps.*.hint.zu' => ['nullable', 'string', 'max:320'],
            'steps.*.check' => ['nullable', 'array'], 'steps.*.check.key' => ['required_with:steps.*.check', Rule::in(['evidence', 'reflection'])],
            'steps.*.check.min' => ['nullable', 'integer', 'between:1,5'], 'steps.*.check.min_words' => ['nullable', 'integer', 'between:1,80'],
        ])->validate();
        $tests = [['key' => 'evidence', 'min' => $data['evidence_min']]];
        if ($data['reflection_words'] > 0) {
            $tests[] = ['key' => 'reflection', 'min_words' => $data['reflection_words']];
        }

        return [
            'engine' => 'make', 'title' => $data['title'], 'brief' => $data['brief'], 'minutes' => $data['minutes'], 'status' => $data['status'],
            'scene' => ['make' => $data['brief'], 'materials' => $data['materials'], 'safety' => ['en' => (string) ($data['safety']['en'] ?? ''), 'zu' => (string) ($data['safety']['zu'] ?? '')], 'evidence' => ['kinds' => array_values(array_unique($data['kinds']))]],
            'parts' => [], 'tests' => $tests, 'steps' => $data['steps'], 'start' => [], 'solution' => null, 'model_ids' => [],
        ];
    }

    /**
     * Sprint 19A: a code-lab challenge (robot worlds or output) with a reference program.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validateCode(array $input): array
    {
        $text = fn (int $max): array => ['required', 'string', 'max:'.$max];
        $data = Validator::make($input, [
            'title' => ['required', 'array'], 'title.en' => $text(80), 'title.zu' => $text(100),
            'brief' => ['required', 'array'], 'brief.en' => $text(300), 'brief.zu' => $text(400),
            'minutes' => ['required', 'integer', 'between:2,30'],
            'status' => ['required', Rule::in(['draft', 'published', 'withdrawn'])],
            'scene' => ['required', 'array'], 'scene.kind' => ['required', Rule::in(['robot', 'output'])],
            'scene.worlds' => ['required_if:scene.kind,robot', 'array', 'list', 'max:4'],
            'scene.worlds.*.width' => ['required', 'integer', 'between:1,12'], 'scene.worlds.*.height' => ['required', 'integer', 'between:1,12'],
            'scene.worlds.*.walls' => ['nullable', 'array', 'list', 'max:60'], 'scene.worlds.*.start' => ['required', 'array'], 'scene.worlds.*.start.dir' => ['required', Rule::in(['N', 'E', 'S', 'W'])],
            'scene.worlds.*.goal' => ['nullable', 'array'],
            'tests' => ['required', 'array', 'list', 'min:1', 'max:6'], 'tests.*.key' => ['required', Rule::in(['goal', 'painted', 'output', 'uses', 'max_lines'])],
            'steps' => ['required', 'array', 'list', 'min:1', 'max:6'],
            'steps.*.text' => ['required', 'array'], 'steps.*.text.en' => $text(160), 'steps.*.text.zu' => $text(220),
            'steps.*.hint' => ['nullable', 'array'], 'steps.*.hint.en' => ['nullable', 'string', 'max:240'], 'steps.*.hint.zu' => ['nullable', 'string', 'max:320'],
            'steps.*.check' => ['nullable', 'array'],
            'start' => ['nullable', 'array'], 'start.code' => ['nullable', 'string', 'max:4000'],
            'solution' => ['required', 'array'], 'solution.code' => ['required', 'string', 'max:4000'],
        ])->validate();

        return [
            'engine' => 'code', 'title' => $data['title'], 'brief' => $data['brief'], 'minutes' => $data['minutes'], 'status' => $data['status'],
            'scene' => $data['scene'], 'parts' => [], 'tests' => $data['tests'], 'steps' => $data['steps'],
            'start' => ['code' => (string) ($data['start']['code'] ?? '')], 'solution' => ['code' => $data['solution']['code']], 'model_ids' => [],
        ];
    }

    /**
     * Sprint 23A: a venture-builder challenge (which steps, which checks) with a reference plan.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function validateVenture(array $input): array
    {
        $text = fn (int $max): array => ['required', 'string', 'max:'.$max];
        $data = Validator::make($input, [
            'title' => ['required', 'array'], 'title.en' => $text(80), 'title.zu' => $text(100),
            'brief' => ['required', 'array'], 'brief.en' => $text(300), 'brief.zu' => $text(400),
            'minutes' => ['required', 'integer', 'between:2,30'],
            'status' => ['required', Rule::in(['draft', 'published', 'withdrawn'])],
            'scene' => ['required', 'array'], 'scene.sections' => ['required', 'array', 'list', 'min:1', 'max:4'], 'scene.sections.*' => ['distinct', Rule::in(VentureEngine::SECTIONS)],
            'tests' => ['required', 'array', 'list', 'min:1', 'max:4'], 'tests.*.key' => ['required', 'distinct', Rule::in(VentureEngine::SECTIONS)],
            'tests.*.notes' => ['nullable', 'integer', 'between:1,6'], 'tests.*.margin' => ['nullable', 'integer', 'between:1,90'], 'tests.*.breakeven' => ['nullable', 'boolean'],
            'tests.*.min' => ['nullable', 'integer', 'between:5,300'], 'tests.*.max' => ['nullable', 'integer', 'between:10,300', 'gte:tests.*.min'],
            'steps' => ['required', 'array', 'list', 'min:1', 'max:6'],
            'steps.*.text' => ['required', 'array'], 'steps.*.text.en' => $text(160), 'steps.*.text.zu' => $text(220),
            'steps.*.hint' => ['nullable', 'array'], 'steps.*.hint.en' => ['nullable', 'string', 'max:240'], 'steps.*.hint.zu' => ['nullable', 'string', 'max:320'],
            'steps.*.check' => ['nullable', 'array'],
            'solution' => ['required', 'array'],
        ])->validate();
        $tests = [];
        foreach ($data['tests'] as $t) {
            if (! in_array($t['key'], $data['scene']['sections'], true)) {
                throw ValidationException::withMessages(['tests' => "The {$t['key']} check needs the {$t['key']} step to be switched on."]);
            }
            $tests[] = array_filter(['key' => $t['key'], 'notes' => isset($t['notes']) ? (int) $t['notes'] : null, 'margin' => isset($t['margin']) ? (int) $t['margin'] : null,
                'breakeven' => ! empty($t['breakeven']) ? true : null, 'min' => $t['key'] === 'pitch' ? (int) ($t['min'] ?? 40) : null, 'max' => $t['key'] === 'pitch' ? (int) ($t['max'] ?? 150) : null], fn ($v): bool => $v !== null);
        }

        return [
            'engine' => 'venture', 'title' => $data['title'], 'brief' => $data['brief'], 'minutes' => $data['minutes'], 'status' => $data['status'],
            'scene' => ['sections' => array_values(array_intersect(VentureEngine::SECTIONS, $data['scene']['sections']))], 'parts' => [], 'tests' => $tests, 'steps' => $data['steps'],
            'start' => VentureEngine::blank(), 'solution' => (new VentureEngine)->clean($data['solution']), 'model_ids' => [],
        ];
    }

    private function n(mixed $x): int|float
    {
        return (float) $x == (int) $x ? (int) $x : (float) $x;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{challenge: Challenge, result: array<string, mixed>}
     */
    public function save(SkillLevel $level, ?Challenge $challenge, array $input, User $by): array
    {
        $data = $this->validate($input);
        $result = match ($data['engine']) {
            'lab' => $this->labs->check($data['scene'], $data['solution'], $data['tests']),
            'make' => ['passed' => true, 'checks' => [], 'stats' => []], // checked per learner, on their evidence
            'code' => (new CodeEngine)->check($data['scene'], (string) $data['solution']['code'], $data['tests']),
            'venture' => (new VentureEngine)->check($data['scene'], $data['solution'], $data['tests']),
            default => $this->engine->run($data['scene'], $data['solution'], $data['tests'], $data['parts']),
        };
        if ($data['status'] === 'published' && ! $result['passed']) {
            throw ValidationException::withMessages(['solution' => 'Publish needs a reference solution that passes every test. Run the tests and fix it first.']);
        }

        $challenge = DB::transaction(function () use ($level, $challenge, $data): Challenge {
            $challenge ??= new Challenge(['skill_level_id' => $level->id, 'position' => (int) Challenge::query()->where('skill_level_id', $level->id)->max('position') + 1]);
            $rulesChanged = $challenge->exists && ($challenge->scene != $data['scene'] || $challenge->parts != $data['parts'] || $challenge->tests != $data['tests'] || $challenge->engine !== $data['engine']);
            $challenge->fill([
                'engine' => $data['engine'],
                'title' => $data['title'], 'brief' => $data['brief'], 'minutes' => $data['minutes'], 'status' => $data['status'], 'scene' => $data['scene'], 'parts' => $data['parts'],
                'tests' => $data['tests'], 'steps' => array_map(fn (array $s): array => ['text' => $s['text'], 'hint' => ['en' => (string) ($s['hint']['en'] ?? ''), 'zu' => (string) ($s['hint']['zu'] ?? '')], 'check' => isset($s['check']) ? array_filter($s['check'], fn ($v): bool => $v !== null) : null], $data['steps']),
                'start' => $data['start'], 'solution' => $data['solution'], 'model_ids' => $data['model_ids'],
            ]);
            // New rules start learners afresh on this challenge; text-only edits keep their designs.
            $challenge->version = $challenge->exists ? $challenge->version + ($rulesChanged ? 1 : 0) : 1;
            $challenge->source = 'hq'; // a re-seed never overwrites HQ's work
            $challenge->save();

            return $challenge;
        });
        activity('workbench')->causedBy($by)->performedOn($challenge)->withProperties(['status' => $challenge->status, 'version' => $challenge->version, 'solution_passes' => $result['passed']])->event('challenge_saved')->log('Workbench challenge saved');

        return ['challenge' => $challenge, 'result' => $result];
    }
}
