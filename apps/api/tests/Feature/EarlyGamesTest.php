<?php

use App\Models\Grade;
use App\Models\LearnerProfile;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class]);
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(5)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', 'R')->value('id'), 'onboarded_at' => now()]);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('kid', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->guardian = ['Authorization' => 'Bearer '.$this->parent->createToken('app', ['guardian'])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}/games";
});

it('starts every game at level 1 and moves up quietly after two good rounds', function () {
    $this->getJson($this->base, $this->child)->assertOk()->assertJsonPath('data.games.counting.level', 1)->assertJsonPath('data.games.shapes.max', 4);
    $this->postJson("{$this->base}/counting/plays", ['level' => 2, 'correct' => 5, 'total' => 5, 'seconds' => 60], $this->child)->assertUnprocessable();
    $this->postJson("{$this->base}/counting/plays", ['level' => 1, 'correct' => 5, 'total' => 5, 'seconds' => 60], $this->child)->assertCreated()->assertJsonPath('data.level', 1);
    $this->postJson("{$this->base}/counting/plays", ['level' => 1, 'correct' => 4, 'total' => 5, 'seconds' => 70], $this->child)->assertCreated()->assertJsonPath('data.level', 2);
    $this->postJson("{$this->base}/counting/plays", ['level' => 2, 'correct' => 1, 'total' => 5, 'seconds' => 70, 'language' => 'zu'], $this->child)->assertCreated()->assertJsonPath('data.level', 1);
    $this->postJson("{$this->base}/counting/plays", ['level' => 1, 'correct' => 6, 'total' => 5, 'seconds' => 70], $this->child)->assertUnprocessable();
});

it('counts the play as learning, adds Strength Map evidence, and gives the Little player badge after five', function () {
    foreach (['sounds', 'counting', 'shapes', 'songs', 'counting'] as $i => $game) {
        $r = $this->postJson("{$this->base}/{$game}/plays", ['level' => 1, 'correct' => 4, 'total' => 4, 'seconds' => 90], $this->child)->assertCreated();
    }
    expect(collect($r->json('data.celebrate'))->pluck('key')->all())->toBe(['little_player']);
    $day = DB::table('learning_days')->where('learner_profile_id', $this->kid->id)->first();
    expect((int) $day->items)->toBe(20)->and((int) $day->seconds)->toBe(450)->and($day->completed ?? $day->sessions ?? true)->toBeTruthy();
    expect(DB::table('strength_evidence')->where('learner_profile_id', $this->kid->id)->where('source', 'game')->count())->toBeGreaterThanOrEqual(6);
});

it('only lets the child’s own session play, while the parent can see levels', function () {
    $this->getJson($this->base, $this->guardian)->assertOk();
    $this->postJson("{$this->base}/counting/plays", ['level' => 1, 'correct' => 5, 'total' => 5, 'seconds' => 60], $this->guardian)->assertForbidden();
    $this->postJson("{$this->base}/chess/plays", ['level' => 1, 'correct' => 5, 'total' => 5, 'seconds' => 60], $this->child)->assertNotFound();
    $stranger = ['Authorization' => 'Bearer '.parentUser(['email' => 's@example.co.za', 'phone' => '+27820001111'])->createToken('app', ['guardian'])->plainTextToken];
    $this->getJson($this->base, $stranger)->assertForbidden();
});
