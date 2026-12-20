<?php

use App\Models\Challenge;
use App\Models\ModelAsset;
use App\Models\Skill;
use App\Models\SkillLevel;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;
use Database\Seeders\WorkbenchSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class, WorkbenchSeeder::class]);
    Storage::fake('public');
    Storage::fake('local');
    [$editor, $secret] = staffWith2fa('content_editor', 'editor@lumora.co.za');
    signInHq($editor, $secret);
});

function towerChallenge(array $solution, string $status = 'published'): array
{
    return [
        'title' => ['en' => 'Twin towers', 'zu' => 'Imibhoshongo emibili'], 'brief' => ['en' => 'Build a tower 4 high.', 'zu' => 'Yakha umbhoshongo ophakeme ngo-4.'], 'minutes' => 6, 'status' => $status,
        'scene' => ['width' => 6, 'height' => 8, 'depth' => 3, 'ground' => [0, 0, 0, 0, 0, 0]],
        'parts' => [['kind' => 'block', 'materials' => ['stone']]],
        'tests' => [['key' => 'stability', 'height' => 4]],
        'steps' => [['text' => ['en' => 'Stack blocks.', 'zu' => 'Fundela amabhulokhi.'], 'hint' => ['en' => 'Keep it straight.', 'zu' => 'Yigcine iqondile.'], 'check' => ['key' => 'placed', 'kind' => 'block', 'min' => 2]]],
        'start' => [], 'solution' => $solution, 'model_ids' => [],
    ];
}

function blocks(int $n): array
{
    return array_map(fn (int $y): array => ['kind' => 'block', 'material' => 'stone', 'length' => 1, 'depth' => 1, 'x' => 2, 'y' => $y, 'z' => 1], range(0, $n - 1));
}

it('creates a skill and level, and publishes a challenge only when the reference solution passes', function () {
    $this->post('/hq/skills', ['key' => 'crafts', 'name' => ['en' => 'Crafts', 'zu' => 'Ukwakha Ngobuciko'], 'description' => ['en' => 'Make things.', 'zu' => 'Yenza izinto.'],
        'icon' => '🎨', 'colour' => '#E86A92', 'areas' => ['creating' => 1, 'magic' => 1], 'age_from' => 8, 'age_to' => 18, 'status' => 'published'])->assertSessionHasErrors('areas');
    $this->post('/hq/skills', ['key' => 'crafts', 'name' => ['en' => 'Crafts', 'zu' => 'Ukwakha Ngobuciko'], 'description' => ['en' => 'Make things.', 'zu' => 'Yenza izinto.'],
        'icon' => '🎨', 'colour' => '#E86A92', 'areas' => ['creating' => 1, 'making' => 0.5], 'age_from' => 8, 'age_to' => 18, 'status' => 'published'])->assertRedirect();
    $skill = Skill::query()->where('key', 'crafts')->sole();
    expect($skill->source)->toBe('hq')->and($skill->areas)->toEqual(['creating' => 1.0, 'making' => 0.5]);
    $this->post("/hq/skills/{$skill->id}/levels", ['name' => ['en' => 'Towers', 'zu' => 'Imibhoshongo']])->assertRedirect();
    $level = SkillLevel::query()->where('skill_id', $skill->id)->sole();

    $this->post('/hq/skills/challenges', ['level_id' => $level->id, 'challenge' => towerChallenge(blocks(2))])->assertSessionHasErrors('solution');
    $this->post('/hq/skills/challenges', ['level_id' => $level->id, 'challenge' => towerChallenge(blocks(2), 'draft')])->assertRedirect();
    $c = Challenge::query()->where('skill_level_id', $level->id)->sole();
    expect($c->status)->toBe('draft')->and($c->version)->toBe(1)->and($c->source)->toBe('hq')
        ->and($c->steps[0]['check'])->toEqual(['key' => 'placed', 'kind' => 'block', 'min' => 2])->and($c->solution[1]['y'])->toBe(1);

    $this->put("/hq/skills/challenges/{$c->uuid}", ['challenge' => towerChallenge(blocks(4))])->assertRedirect("/hq/skills?challenge={$c->uuid}");
    expect($c->refresh()->status)->toBe('published')->and($c->version)->toBe(1); // only the solution changed

    $changed = towerChallenge(blocks(5));
    $changed['tests'] = [['key' => 'stability', 'height' => 5]];
    $this->put("/hq/skills/challenges/{$c->uuid}", ['challenge' => $changed])->assertRedirect();
    expect($c->refresh()->version)->toBe(2); // new rules start learners afresh

    $this->get("/hq/skills?challenge={$c->uuid}")->assertOk()->assertInertia(fn ($p) => $p->component('hq/Skills')->where('selected.version', 2)->has('skills', 4));
});

it('refuses impossible scenes and bridge tests without a river', function () {
    $level = SkillLevel::query()->firstOrFail();
    $bad = towerChallenge(blocks(4));
    $bad['scene']['ground'] = [0, 0, 0];
    $this->post('/hq/skills/challenges', ['level_id' => $level->id, 'challenge' => $bad])->assertSessionHasErrors('scene.ground');
    $bad = towerChallenge(blocks(4));
    $bad['tests'] = [['key' => 'load', 'load' => 10]];
    $this->post('/hq/skills/challenges', ['level_id' => $level->id, 'challenge' => $bad])->assertSessionHasErrors('scene.road');
    $bad = towerChallenge(blocks(4));
    $bad['start'] = [['kind' => 'beam', 'material' => 'steel', 'length' => 2, 'depth' => 1, 'x' => 0, 'y' => 0]];
    $this->post('/hq/skills/challenges', ['level_id' => $level->id, 'challenge' => $bad])->assertSessionHasErrors('start'); // not an allowed part
});

it('keeps HQ edits when the launch content is seeded again', function () {
    $river = Challenge::query()->where('title->en', 'Beam bridge across the river')->sole();
    $body = towerChallenge([]);
    $edit = array_merge($body, ['title' => ['en' => 'Beam bridge across the river', 'zu' => 'Ibhuloho (HQ)'], 'brief' => $river->brief, 'scene' => $river->scene, 'parts' => $river->parts, 'tests' => $river->tests,
        'steps' => $river->steps, 'solution' => $river->solution]);
    $this->put("/hq/skills/challenges/{$river->uuid}", ['challenge' => $edit])->assertRedirect();
    $this->seed(WorkbenchSeeder::class);
    expect($river->refresh()->title['zu'])->toBe('Ibhuloho (HQ)');
});

it('accepts only real GLB models with a licence record, and only approved ones in challenges', function () {
    $this->post('/hq/skills/models', ['name' => 'Tree', 'file' => UploadedFile::fake()->createWithContent('tree.glb', 'not a model'), 'licence' => 'cc0'])->assertSessionHasErrors('file');
    $this->post('/hq/skills/models', ['name' => 'Tree', 'file' => UploadedFile::fake()->createWithContent('tree.glb', "glTF\x02\x00\x00\x00rest"), 'licence' => 'purchased'])->assertSessionHasErrors('proof');
    $this->post('/hq/skills/models', ['name' => 'Tree', 'file' => UploadedFile::fake()->createWithContent('tree.glb', "glTF\x02\x00\x00\x00rest"), 'licence' => 'cc-by', 'attribution' => 'Tree by A. Artist', 'source_url' => 'https://example.org/tree'])->assertRedirect();
    $model = ModelAsset::query()->sole();
    Storage::disk('public')->assertExists($model->path);
    expect($model->status)->toBe('pending');

    $level = SkillLevel::query()->firstOrFail();
    $with = towerChallenge(blocks(4));
    $with['model_ids'] = [$model->uuid];
    $this->post('/hq/skills/challenges', ['level_id' => $level->id, 'challenge' => $with])->assertSessionHasErrors('model_ids');
    $this->post("/hq/skills/models/{$model->uuid}/status", ['status' => 'approved'])->assertRedirect();
    expect($model->refresh()->approved_by)->not->toBeNull();
    $this->post('/hq/skills/challenges', ['level_id' => $level->id, 'challenge' => $with])->assertRedirect();
});

it('lets reviewers look but not change anything', function () {
    auth('web')->logout();
    [$reviewer, $secret] = staffWith2fa('content_reviewer', 'reviewer@lumora.co.za');
    signInHq($reviewer, $secret);
    $this->get('/hq/skills')->assertOk()->assertInertia(fn ($p) => $p->where('canEdit', false));
    $this->post('/hq/skills/challenges', ['level_id' => SkillLevel::query()->value('id'), 'challenge' => towerChallenge(blocks(4))])->assertForbidden();
});

it('builds a lab without code and publishes it only when the reference trials and answer pass (Sprint 10A)', function () {
    $level = SkillLevel::query()->whereHas('skill', fn ($q) => $q->where('key', 'science'))->where('number', 1)->sole();
    $lab = ['engine' => 'lab', 'title' => ['en' => 'Longer shadows', 'zu' => 'Izithunzi ezinde'], 'brief' => ['en' => 'Move the sun.', 'zu' => 'Hambisa ilanga.'], 'minutes' => 6, 'status' => 'published',
        'scene' => ['model' => 'shadow', 'variables' => [['key' => 'angle', 'min' => 10, 'max' => 80, 'step' => 10, 'unit' => '°', 'start' => 40]]],
        'trials_min' => 3, 'one_change' => false, 'question' => ['en' => 'When is the shadow longest?', 'zu' => 'Sinini isithunzi side kakhulu?'],
        'options' => [['en' => 'Low sun', 'zu' => 'Ilanga eliphansi'], ['en' => 'High sun', 'zu' => 'Ilanga eliphezulu']], 'correct' => 0,
        'steps' => [['text' => ['en' => 'Run 3 trials.', 'zu' => 'Yenza izivivinyo ezi-3.'], 'hint' => ['en' => '', 'zu' => ''], 'check' => ['key' => 'trials', 'min' => 3]]],
        'solution' => ['trials' => [['inputs' => ['angle' => 20]], ['inputs' => ['angle' => 50]]], 'answer' => 0]];
    $this->post('/hq/skills/challenges', ['level_id' => $level->id, 'challenge' => $lab])->assertSessionHasErrors('solution'); // only 2 trials
    $lab['scene']['variables'][0]['key'] = 'length';
    $this->post('/hq/skills/challenges', ['level_id' => $level->id, 'challenge' => $lab])->assertSessionHasErrors('scene.variables.0'); // not a shadow variable
    $lab['scene']['variables'][0]['key'] = 'angle';
    $lab['solution']['trials'][] = ['inputs' => ['angle' => 80]];
    $this->post('/hq/skills/challenges', ['level_id' => $level->id, 'challenge' => $lab])->assertRedirect();
    $c = Challenge::query()->where('title->en', 'Longer shadows')->sole();
    expect($c->engine)->toBe('lab')->and($c->status)->toBe('published')->and($c->tests[1]['correct'])->toBe(0)->and($c->scene['variables'][0]['step'])->toBe(10);
});

it('builds a Make & show challenge without code (Sprint 10B)', function () {
    $level = SkillLevel::query()->whereHas('skill', fn ($q) => $q->where('key', 'creative'))->where('number', 1)->sole();
    $make = ['engine' => 'make', 'title' => ['en' => 'Kite', 'zu' => 'Ikhayithi'], 'brief' => ['en' => 'Make a kite from a plastic bag.', 'zu' => 'Yenza ikhayithi ngesikhwama sepulasitiki.'], 'minutes' => 40, 'status' => 'published',
        'materials' => [['en' => 'A plastic bag', 'zu' => 'Isikhwama sepulasitiki']], 'safety' => ['en' => 'Fly it far from power lines.', 'zu' => 'Yindizise kude nezintambo zikagesi.'],
        'kinds' => ['photo', 'rocket'], 'evidence_min' => 1, 'reflection_words' => 8,
        'steps' => [['text' => ['en' => 'Show your kite.', 'zu' => 'Bonisa ikhayithi lakho.'], 'hint' => ['en' => '', 'zu' => ''], 'check' => ['key' => 'evidence', 'min' => 1]]]];
    $this->post('/hq/skills/challenges', ['level_id' => $level->id, 'challenge' => $make])->assertSessionHasErrors('kinds.1');
    $make['kinds'] = ['photo', 'video'];
    $this->post('/hq/skills/challenges', ['level_id' => $level->id, 'challenge' => $make])->assertRedirect();
    $c = Challenge::query()->where('title->en', 'Kite')->sole();
    expect($c->engine)->toBe('make')->and($c->status)->toBe('published')->and($c->scene['evidence']['kinds'])->toBe(['photo', 'video'])
        ->and($c->tests)->toEqual([['key' => 'evidence', 'min' => 1], ['key' => 'reflection', 'min_words' => 8]]);
});
