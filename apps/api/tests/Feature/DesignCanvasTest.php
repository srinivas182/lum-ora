<?php

use App\Models\Challenge;
use App\Models\Grade;
use App\Models\LearnerProfile;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\DesignSkillSeeder;
use Database\Seeders\StrengthMapSeeder;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class, DesignSkillSeeder::class]);
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(14)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '9')->value('id'), 'onboarded_at' => now()]);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('kid', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
});

it('catches pale text, passes once fixed, and puts the design in the portfolio', function () {
    expect(Challenge::query()->where('engine', 'design')->where('status', 'published')->count())->toBe(9);
    $c = Challenge::query()->where('title->en', 'Fix the poster')->sole();
    $show = $this->getJson("{$this->base}/challenges/{$c->uuid}", $this->child)->assertOk()->json('data');
    expect($show['engine'])->toBe('design')->and($show)->not->toHaveKey('solution');

    $a = $this->postJson("{$this->base}/challenges/{$c->uuid}/attempts", [], $this->child)->assertCreated()->json('data.uuid');
    $start = $c->start;
    $r = $this->postJson("{$this->base}/challenge-attempts/{$a}/test", ['design' => $start], $this->child)->assertOk()->json('data');
    $contrast = collect($r['result']['checks'])->firstWhere('key', 'contrast');
    expect($r['passed'])->toBeFalse()->and($contrast['ids'])->toContain('h')->and($contrast['message'])->toContain('1.25:1');

    $fixed = $c->solution;
    $fixed['elements'][3]['text'] = '<b>Join us</b>';
    $r = $this->postJson("{$this->base}/challenge-attempts/{$a}/test", ['design' => $fixed], $this->child)->assertOk()->json('data');
    expect($r['passed'])->toBeTrue()->and($r['first_pass'])->toBeTrue();

    $port = collect($this->getJson("{$this->base}/portfolio", $this->child)->assertOk()->json('data.projects'))->firstWhere('challenge', $c->uuid);
    expect($port['design']['artboard']['w'])->toBe(600)->and($port['design']['doc']['elements'][3]['text'])->toBe('Join us'); // tags removed
});

it('refuses a malformed design', function () {
    $c = Challenge::query()->where('title->en', 'Fix the poster')->sole();
    $a = $this->postJson("{$this->base}/challenges/{$c->uuid}/attempts", [], $this->child)->assertCreated()->json('data.uuid');
    $this->postJson("{$this->base}/challenge-attempts/{$a}/test", ['design' => ['background' => 'red', 'elements' => []]], $this->child)->assertUnprocessable();
    $this->postJson("{$this->base}/challenge-attempts/{$a}/test", ['design' => ['background' => '#ffffff', 'elements' => [['id' => 'x', 'type' => 'script', 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 1, 'fill' => '#000000']]]], $this->child)->assertUnprocessable();
});
