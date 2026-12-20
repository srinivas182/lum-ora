<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Workbench\SkillBuilder;
use App\Http\Controllers\Controller;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\ModelAsset;
use App\Models\Skill;
use App\Models\SkillLevel;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ → Skills (Sprint 9D, spec §4.4): the no-code Skill Builder (skills,
 * levels, challenges with a live preview) and HQ → Skills → 3D models
 * (upload with licence records, approve, withdraw).
 */
final class HqSkillsController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('hq.content');
        $selected = null;
        if (is_string($request->query('challenge')) && Str::isUuid($request->query('challenge'))) {
            $c = Challenge::query()->where('uuid', $request->query('challenge'))->first();
            if ($c !== null) {
                $selected = ['uuid' => $c->uuid, 'engine' => $c->engine, 'level_id' => $c->skill_level_id, 'title' => $c->title, 'brief' => $c->brief, 'minutes' => $c->minutes, 'status' => $c->status, 'version' => $c->version, 'source' => $c->source,
                    'scene' => $c->scene, 'parts' => $c->parts, 'tests' => $c->tests, 'steps' => $c->steps, 'start' => $c->start ?? [], 'solution' => $c->solution ?? [], 'model_ids' => $c->model_ids ?? []];
            }
        }
        $stats = ChallengeAttempt::query()->select('challenge_id', DB::raw('count(distinct learner_profile_id) as learners'), DB::raw('count(distinct case when passed_at is not null then learner_profile_id end) as passed'), DB::raw('avg(tests_run) as tests'))
            ->groupBy('challenge_id')->get()->keyBy('challenge_id');

        return Inertia::render('hq/Skills', [
            'canEdit' => Gate::allows('hq.content.edit'),
            'areas' => DB::table('strength_areas')->orderBy('sort')->get(['key', 'icon', 'name'])->map(fn (object $a): array => ['key' => $a->key, 'icon' => $a->icon, 'name' => (string) (json_decode((string) $a->name, true)['en'] ?? $a->key)])->values(),
            'skills' => Skill::query()->orderBy('sort')->with('levels.challenges')->get()->map(fn (Skill $s): array => [
                'id' => $s->id, 'key' => $s->key, 'name' => $s->name, 'description' => $s->description, 'icon' => $s->icon, 'colour' => $s->colour, 'areas' => $s->areas,
                'age_from' => $s->age_from, 'age_to' => $s->age_to, 'status' => $s->status,
                'levels' => $s->levels->map(fn (SkillLevel $l): array => ['id' => $l->id, 'number' => $l->number, 'name' => $l->name,
                    'challenges' => $l->challenges->map(function (Challenge $c) use ($stats): array {
                        $st = $stats->get($c->id);

                        return ['uuid' => $c->uuid, 'engine' => $c->engine, 'title' => $c->title['en'] ?? '', 'status' => $c->status, 'version' => $c->version, 'source' => $c->source,
                            'learners' => (int) ($st->learners ?? 0), 'passed' => (int) ($st->passed ?? 0), 'tests' => round((float) ($st->tests ?? 0), 1)];
                    })->values()])->values(),
            ])->values(),
            'selected' => $selected,
            'models' => ModelAsset::query()->latest()->get()->map(fn (ModelAsset $m): array => ['uuid' => $m->uuid, 'name' => $m->name, 'bytes' => $m->bytes, 'licence' => $m->licence, 'source_url' => $m->source_url,
                'attribution' => $m->attribution, 'status' => $m->status, 'has_proof' => $m->proof_path !== null, 'url' => Storage::disk('public')->url($m->path),
                'approved_by' => $m->approved_by !== null ? User::query()->whereKey($m->approved_by)->value('name') : null])->values(),
        ]);
    }

    public function saveSkill(Request $request, ?Skill $skill = null): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $areas = DB::table('strength_areas')->pluck('key')->all();
        $data = $request->validate([
            'key' => ['required', 'regex:/^[a-z][a-z0-9_]{2,39}$/', Rule::unique('skills', 'key')->ignore($skill?->id)],
            'name' => ['required', 'array'], 'name.en' => ['required', 'string', 'max:60'], 'name.zu' => ['required', 'string', 'max:80'],
            'description' => ['required', 'array'], 'description.en' => ['required', 'string', 'max:200'], 'description.zu' => ['required', 'string', 'max:260'],
            'icon' => ['required', 'string', 'max:16'], 'colour' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'areas' => ['required', 'array', 'min:1'], 'areas.*' => ['numeric', 'between:0,1'],
            'age_from' => ['required', 'integer', 'between:1,18'], 'age_to' => ['required', 'integer', 'between:1,18', 'gte:age_from'],
            'status' => ['required', Rule::in(['draft', 'published', 'withdrawn'])],
        ]);
        if (array_diff(array_keys($data['areas']), $areas) !== []) {
            throw ValidationException::withMessages(['areas' => 'Unknown strength area.']);
        }
        $data['areas'] = array_map('floatval', array_filter($data['areas'], fn ($w): bool => (float) $w > 0));
        $skill ??= new Skill(['sort' => (int) Skill::query()->max('sort') + 1]);
        $skill->fill($data + ['source' => 'hq'])->save();
        activity('workbench')->causedBy($request->user())->performedOn($skill)->event('skill_saved')->log('Workbench skill saved');

        return back()->with('success', 'Skill saved.');
    }

    public function saveLevel(Request $request, Skill $skill): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $data = $request->validate(['id' => ['nullable', 'integer'], 'name' => ['required', 'array'], 'name.en' => ['required', 'string', 'max:60'], 'name.zu' => ['required', 'string', 'max:80']]);
        $level = isset($data['id']) ? SkillLevel::query()->where('skill_id', $skill->id)->findOrFail($data['id']) : new SkillLevel(['skill_id' => $skill->id, 'number' => (int) SkillLevel::query()->where('skill_id', $skill->id)->max('number') + 1]);
        $level->fill(['name' => $data['name']])->save();
        activity('workbench')->causedBy($request->user())->performedOn($level)->event('level_saved')->log('Workbench level saved');

        return back()->with('success', 'Level saved.');
    }

    public function saveChallenge(Request $request, SkillBuilder $builder, ?Challenge $challenge = null): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $levelId = $challenge !== null ? $challenge->skill_level_id : (int) $request->input('level_id');
        $level = SkillLevel::query()->findOrFail($levelId);
        /** @var User $user */
        $user = $request->user();
        $saved = $builder->save($level, $challenge, (array) $request->input('challenge', []), $user);

        return redirect('/hq/skills?challenge='.$saved['challenge']->uuid)->with('success', $saved['challenge']->status === 'published' ? 'Saved and published: the reference solution passes.' : 'Saved as '.$saved['challenge']->status.'.');
    }

    public function uploadModel(Request $request): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'file' => ['required', 'file', 'max:2048'],
            'licence' => ['required', Rule::in(ModelAsset::LICENCES)],
            'source_url' => ['nullable', 'url:https', 'max:300'],
            'attribution' => [Rule::requiredIf(fn (): bool => $request->input('licence') === 'cc-by'), 'nullable', 'string', 'max:200'],
            'proof' => [Rule::requiredIf(fn (): bool => $request->input('licence') === 'purchased'), 'nullable', 'file', 'mimes:pdf,png,jpg,jpeg', 'max:5120'],
        ]);
        $file = $request->file('file');
        // A GLB starts with the ASCII magic "glTF" (binary glTF 2.0); nothing else is accepted.
        $head = $file !== null ? (string) file_get_contents($file->getRealPath(), false, null, 0, 4) : '';
        if ($file === null || strtolower($file->getClientOriginalExtension()) !== 'glb' || $head !== 'glTF') {
            throw ValidationException::withMessages(['file' => 'Upload a binary glTF (.glb) file.']);
        }
        $uuid = (string) Str::uuid();
        $path = "models/{$uuid}.glb";
        Storage::disk('public')->put($path, (string) file_get_contents($file->getRealPath()));
        $proof = $request->file('proof');
        $proofPath = $proof !== null ? Storage::disk('local')->putFileAs('model-licences', $proof, "{$uuid}.".$proof->extension()) : null;
        $model = ModelAsset::query()->create(['name' => $data['name'], 'path' => $path, 'bytes' => (int) $file->getSize(), 'licence' => $data['licence'], 'source_url' => $data['source_url'] ?? null,
            'attribution' => $data['attribution'] ?? null, 'proof_path' => $proofPath ?: null, 'status' => 'pending']);
        activity('workbench')->causedBy($request->user())->performedOn($model)->withProperties(['licence' => $model->licence])->event('model_uploaded')->log('3D model uploaded');

        return back()->with('success', 'Model uploaded. It can be used once approved.');
    }

    public function modelStatus(Request $request, ModelAsset $model): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $data = $request->validate(['status' => ['required', Rule::in(['approved', 'withdrawn'])]]);
        $model->forceFill(['status' => $data['status'], 'approved_by' => $data['status'] === 'approved' ? $request->user()?->id : $model->approved_by])->save();
        activity('workbench')->causedBy($request->user())->performedOn($model)->withProperties(['status' => $data['status']])->event('model_status')->log('3D model '.$data['status']);

        return back()->with('success', $data['status'] === 'approved' ? 'Model approved.' : 'Model withdrawn.');
    }
}
