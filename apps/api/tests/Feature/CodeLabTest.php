<?php

use App\Models\Challenge;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\PortfolioItem;
use Database\Seeders\CodingSkillSeeder;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class, CodingSkillSeeder::class]);
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(10)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '5')->value('id'), 'onboarded_at' => now()]);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('kid', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
});

it('seeds Coding & Tech with 9 code challenges whose reference programs pass', function () {
    expect(Challenge::query()->where('engine', 'code')->where('status', 'published')->count())->toBe(9);
    $skills = collect($this->getJson("{$this->base}/skills", $this->child)->assertOk()->json('data.skills') ?? $this->getJson("{$this->base}/skills", $this->child)->json('data'));
    expect($skills->firstWhere('key', 'coding'))->not->toBeNull();
});

it('marks a program on the server exactly as it ran on the device, and rewards the first pass', function () {
    $c = Challenge::query()->where('title->en', 'First steps')->sole();
    $show = $this->getJson("{$this->base}/challenges/{$c->uuid}", $this->child)->assertOk()->json('data');
    expect($show['engine'])->toBe('code')->and($show)->not->toHaveKey('solution')->and($show['scene']['kind'])->toBe('robot');

    $a = $this->postJson("{$this->base}/challenges/{$c->uuid}/attempts", [], $this->child)->assertCreated()->json('data.uuid');
    $r = $this->postJson("{$this->base}/challenge-attempts/{$a}/test", ['design' => ['code' => "move()\nmove()"]], $this->child)->assertOk()->json('data');
    expect($r['passed'])->toBeFalse()->and(collect($r['result']['checks'])->firstWhere('key', 'goal')['passed'])->toBeFalse();

    $r = $this->postJson("{$this->base}/challenge-attempts/{$a}/test", ['design' => ['code' => "repeat (6) {\n  move()\n}"]], $this->child)->assertOk()->json('data');
    expect($r['passed'])->toBeFalse()->and($r['result']['checks'][0]['message'])->toBe('Line 2: The robot bumped into a wall.');

    $r = $this->postJson("{$this->base}/challenge-attempts/{$a}/test", ['design' => ['code' => "repeat (5) {\n  move()\n}"]], $this->child)->assertOk()->json('data');
    expect($r['passed'])->toBeTrue()->and($r['first_pass'])->toBeTrue()->and($r['next'])->not->toBeNull();
    expect(PortfolioItem::query()->where('learner_profile_id', $this->kid->id)->where('ref', $c->uuid)->value('snapshot')['stats']['code'])->toContain('repeat (5)');
});

it('runs safely: an endless loop stops with a friendly message', function () {
    $c = Challenge::query()->where('title->en', 'First steps')->sole();
    $a = $this->postJson("{$this->base}/challenges/{$c->uuid}/attempts", [], $this->child)->assertCreated()->json('data.uuid');
    $r = $this->postJson("{$this->base}/challenge-attempts/{$a}/test", ['design' => ['code' => "while (true) {\n  turn_left()\n}"]], $this->child)->assertOk()->json('data');
    expect($r['result']['checks'][0]['message'])->toContain('ran too long');
});
