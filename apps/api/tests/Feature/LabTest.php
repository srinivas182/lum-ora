<?php

use App\Domain\Workbench\Workbench;
use App\Models\Challenge;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\PortfolioItem;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;
use Database\Seeders\WorkbenchSeeder;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class, WorkbenchSeeder::class]);
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(12)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '7')->value('id'), 'onboarded_at' => now()]);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('kid', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
    $this->pendulum = Challenge::query()->where('title->en', 'What makes a swing slower?')->sole();
});

it('lists Science & Nature with its labs, and never sends the correct answer', function () {
    $skills = collect($this->getJson("{$this->base}/skills", $this->child)->json('data.skills'));
    expect($skills->pluck('key')->all())->toBe(['engineering', 'science', 'creative', 'coding', 'design', 'entrepreneurship']);
    $show = $this->getJson("{$this->base}/challenges/{$this->pendulum->uuid}?lang=zu", $this->child)->assertOk()->json('data');
    expect($show['engine'])->toBe('lab')->and($show['start'])->toBe(['trials' => [], 'answer' => null])
        ->and($show['scene']['model'])->toBe('pendulum')->and($show['tests'][1]['question'])->toStartWith('Yiluphi')
        ->and($show['tests'][1])->not->toHaveKey('correct')->and($show)->not->toHaveKey('solution');
});

it('re-runs the trials on the server, wants a fair test, and rewards the first pass', function () {
    $attempt = $this->postJson("{$this->base}/challenges/{$this->pendulum->uuid}/attempts", [], $this->child)->assertCreated()->json('data');
    expect($attempt['design'])->toBe(['trials' => [], 'answer' => null]);
    $id = $attempt['uuid'];

    $unfair = ['trials' => [['inputs' => ['length' => 50, 'mass' => 100]], ['inputs' => ['length' => 150, 'mass' => 400]], ['inputs' => ['length' => 30, 'mass' => 200]]], 'answer' => 0];
    $r = $this->postJson("{$this->base}/challenge-attempts/{$id}/test", ['design' => $unfair], $this->child)->assertOk()->json('data');
    expect($r['passed'])->toBeFalse()->and(collect($r['result']['checks'])->firstWhere('key', 'fair')['passed'])->toBeFalse();

    // A client claiming a result is ignored: outputs always come from the server's model.
    $fair = ['trials' => [['inputs' => ['length' => 50, 'mass' => 100], 'outputs' => ['period' => 99]], ['inputs' => ['length' => 150, 'mass' => 100]], ['inputs' => ['length' => 150, 'mass' => 400]]], 'answer' => 1];
    $r = $this->postJson("{$this->base}/challenge-attempts/{$id}/test", ['design' => $fair], $this->child)->json('data');
    expect($r['passed'])->toBeFalse()->and(collect($r['result']['checks'])->firstWhere('key', 'answer')['message'])->toBe('workbench.lab.answer.wrong')
        ->and($r['result']['stats']['results'][0]['period'])->toBe(1.42);

    $fair['answer'] = 0;
    $r = $this->postJson("{$this->base}/challenge-attempts/{$id}/test", ['design' => $fair], $this->child)->json('data');
    expect($r['passed'])->toBeTrue()->and($r['first_pass'])->toBeTrue()->and($r['next'])->not->toBeNull();
    expect(PortfolioItem::query()->sole()->title['en'])->toBe('What makes a swing slower?');
    $nature = collect($this->getJson("{$this->base}/strength-map", $this->child)->json('data.areas'))->firstWhere('key', 'nature');
    expect($nature['glow'])->toBeGreaterThan(0);
});

it('refuses a lab design in the wrong shape', function () {
    $id = $this->postJson("{$this->base}/challenges/{$this->pendulum->uuid}/attempts", [], $this->child)->json('data.uuid');
    $this->postJson("{$this->base}/challenge-attempts/{$id}/test", ['design' => [['kind' => 'beam']]], $this->child)->assertUnprocessable();
    $this->postJson("{$this->base}/challenge-attempts/{$id}/test", ['design' => ['trials' => [['inputs' => ['length' => 'long']]], 'answer' => 0]], $this->child)->assertUnprocessable();
    $this->putJson("{$this->base}/challenge-attempts/{$id}", ['design' => ['trials' => [['inputs' => ['length' => 60, 'mass' => 100]]], 'answer' => null]], $this->child)->assertOk();
    expect($this->getJson("{$this->base}/challenges/{$this->pendulum->uuid}", $this->child)->json('data.attempt.design.trials.0.inputs.length'))->toBe(60);
});

it('ships five labs whose reference solutions pass', function () {
    $labs = Challenge::query()->where('engine', 'lab')->get();
    expect($labs)->toHaveCount(5);
    foreach ($labs as $c) {
        expect(app(Workbench::class)->evaluate($c, $c->solution ?? [])['passed'])->toBeTrue();
    }
});
