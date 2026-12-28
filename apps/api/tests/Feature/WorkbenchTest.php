<?php

use App\Domain\Workbench\WorkbenchEngine;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\PortfolioItem;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;
use Database\Seeders\WorkbenchSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class, WorkbenchSeeder::class]);
    $this->parent = parentUser();
    $this->g = ['Authorization' => 'Bearer '.$this->parent->createToken('phone', ['guardian'])->plainTextToken];
    $this->kid = LearnerProfile::factory()->aged(11)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '6')->value('id'), 'first_name' => 'Thabo', 'onboarded_at' => now()]);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('kid', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
    $this->river = Challenge::query()->where('title->en', 'Beam bridge across the river')->sole();
    $this->stream = Challenge::query()->where('title->en', 'Cross the stream')->sole();
});

function part(string $kind, string $m, int $x, int $y, int $l = 1, int $d = 1): array
{
    return ['kind' => $kind, 'material' => $m, 'length' => $l, 'depth' => $d, 'x' => $x, 'y' => $y, 'z' => 1];
}

it('lists the skill for the learner’s age, with challenges opening one after another', function () {
    $skills = $this->getJson("{$this->base}/skills", $this->child)->assertOk()->json('data');
    expect($skills['can_build'])->toBeTrue()->and($skills['skills'])->toHaveCount(6); // engineering, science (10A), creative (10B), coding (19A), design (19B), entrepreneurship (23A)
    $levels = $skills['skills'][0]['levels'];
    expect($levels[0]['challenges'][0]['state'])->toBe('open')->and($levels[0]['challenges'][1]['state'])->toBe('locked');
    $this->getJson("{$this->base}/challenges/{$this->river->uuid}", $this->child)->assertNotFound(); // still locked

    $little = LearnerProfile::factory()->aged(5)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', 'R')->value('id'), 'onboarded_at' => now()]);
    expect($this->getJson("/api/v1/learners/{$little->uuid}/skills", $this->g)->json('data.skills'))->toBe([]);
});

it('runs the tests on the server: a thin beam sags, a deep one passes and feeds the map and portfolio', function () {
    $show = $this->getJson("{$this->base}/challenges/{$this->stream->uuid}?lang=zu", $this->child)->assertOk()->json('data');
    expect($show['title'])->toBe('Wela umfudlana')->and($show['steps'])->toHaveCount(2)->and($show['steps'][1]['check'])->toBe(['key' => 'load', 'load' => 10])
        ->and($show)->not->toHaveKey('solution');

    $attempt = $this->postJson("{$this->base}/challenges/{$this->stream->uuid}/attempts", [], $this->child)->assertCreated()->json('data.uuid');
    $thin = [part('beam', 'wood', 2, 2, 4, 1)];
    $r = $this->postJson("{$this->base}/challenge-attempts/{$attempt}/test", ['design' => $thin], $this->child)->assertOk()->json('data');
    expect($r['passed'])->toBeFalse()->and(collect($r['result']['checks'])->firstWhere('key', 'load'))->toMatchArray(['message' => 'workbench.check.load.sag', 'params' => ['carries' => 4, 'load' => 10, 'from' => 2, 'to' => 5]]);
    $this->postJson("{$this->base}/challenge-attempts/{$attempt}/hint", [], $this->child)->assertOk();

    $r = $this->postJson("{$this->base}/challenge-attempts/{$attempt}/test", ['design' => [part('beam', 'wood', 2, 2, 4, 2)]], $this->child)->json('data');
    expect($r['passed'])->toBeTrue()->and($r['first_pass'])->toBeTrue()->and($r['next'])->toBe($this->river->uuid);
    $a = ChallengeAttempt::query()->where('uuid', $attempt)->sole();
    expect($a->tests_run)->toBe(2)->and($a->hints_used)->toBe(1)->and($a->passed_at)->not->toBeNull();

    $why = collect($this->getJson("{$this->base}/strength-map", $this->child)->json('data.areas'))->firstWhere('key', 'making')['why'];
    expect(collect($why)->pluck('note'))->toContain('You built “Cross the stream”')->and($why[0]['source'])->toBe('challenge');
    expect(PortfolioItem::query()->where('learner_profile_id', $this->kid->id)->sole()->title['en'])->toBe('Cross the stream');
    $this->getJson("{$this->base}/challenges/{$this->river->uuid}", $this->child)->assertOk(); // now open

    // Passing again adds nothing new.
    $this->postJson("{$this->base}/challenge-attempts/{$attempt}/test", ['design' => [part('beam', 'steel', 2, 2, 4, 1)]], $this->child)->assertJsonPath('data.first_pass', false);
    expect(DB::table('strength_evidence')->where('source', 'challenge')->count())->toBe(2)->and(PortfolioItem::query()->count())->toBe(1);
});

it('never accepts a part the challenge does not allow, or a malformed design', function () {
    $attempt = $this->postJson("{$this->base}/challenges/{$this->stream->uuid}/attempts", [], $this->child)->json('data.uuid');
    $r = $this->postJson("{$this->base}/challenge-attempts/{$attempt}/test", ['design' => [part('pier', 'concrete', 3, 0, 2)]], $this->child)->json('data');
    expect($r['passed'])->toBeFalse()->and($r['result']['checks'][0]['key'])->toBe('allowed');
    $this->postJson("{$this->base}/challenge-attempts/{$attempt}/test", ['design' => [['kind' => 'beam', 'material' => 'wood', 'length' => 9, 'depth' => 1, 'x' => 0, 'y' => 0]]], $this->child)->assertUnprocessable();
    $this->postJson("{$this->base}/challenge-attempts/{$attempt}/test", ['design' => ['a' => part('beam', 'wood', 2, 2, 4, 2)]], $this->child)->assertUnprocessable(); // not a list
});

it('lets the parent look but not build, keeps other families out, and saves the design', function () {
    $this->getJson("{$this->base}/challenges/{$this->stream->uuid}", $this->g)->assertOk()->assertJsonPath('data.can_build', false);
    $this->postJson("{$this->base}/challenges/{$this->stream->uuid}/attempts", [], $this->g)->assertForbidden();

    $attempt = $this->postJson("{$this->base}/challenges/{$this->stream->uuid}/attempts", [], $this->child)->json('data.uuid');
    $this->putJson("{$this->base}/challenge-attempts/{$attempt}", ['design' => [part('beam', 'wood', 2, 2, 3, 1)]], $this->child)->assertOk();
    expect($this->getJson("{$this->base}/challenges/{$this->stream->uuid}", $this->child)->json('data.attempt.design.0.length'))->toBe(3);
    expect($this->postJson("{$this->base}/challenges/{$this->stream->uuid}/attempts", [], $this->child)->json('data.uuid'))->toBe($attempt); // resumes

    $other = LearnerProfile::factory()->aged(11)->create(['guardian_user_id' => parentUser(['email' => 'o@example.co.za', 'phone' => '+27820000009'])->id, 'grade_id' => Grade::where('code', '6')->value('id'), 'onboarded_at' => now()]);
    $this->putJson("/api/v1/learners/{$other->uuid}/challenge-attempts/{$attempt}", ['design' => []], $this->child)->assertForbidden();
});

it('ships launch challenges whose reference solutions pass', function () {
    expect(Challenge::query()->where('engine', 'build')->where('status', 'published')->count())->toBe(5);
    $engine = app(WorkbenchEngine::class);
    foreach (Challenge::query()->where('engine', 'build')->get() as $c) {
        expect($engine->run($c->scene, $c->solution ?? [], $c->tests, $c->parts)['passed'])->toBeTrue();
    }
});

it('serves the Build door and the challenge player on the website (Sprint 9B)', function () {
    app('auth')->shouldUse('web');
    $this->actingAs($this->parent, 'web')->withSession(['learn.child' => $this->kid->uuid]);
    $this->get('/learn/build')->assertOk()->assertInertia(fn ($p) => $p->component('learn/Build'));
    $this->get("/learn/build/{$this->stream->uuid}")->assertOk()->assertInertia(fn ($p) => $p->component('learn/Challenge')->where('challengeUuid', $this->stream->uuid));
    $this->get('/learn/build/not-a-uuid')->assertNotFound();
});
