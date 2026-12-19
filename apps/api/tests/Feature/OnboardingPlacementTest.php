<?php

use App\Domain\Curriculum\CurriculumBuilder;
use App\Domain\Curriculum\LearnerSubjects;
use App\Domain\Placement\PlacementEngine;
use App\Models\ContentItem;
use App\Models\ContentVersion;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\PlacementSession;
use App\Models\Subject;
use App\Models\Topic;
use Database\Seeders\AvatarItemSeeder;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/** Live Maths topics for a grade with published numeric questions whose answer is always 10. */
function mathsWithQuestions(string $gradeCode, int $perTopic = 3): void
{
    $builder = app(CurriculumBuilder::class);
    $rows = ['term,title,weeks'];
    foreach ([1, 2, 3, 4] as $t) {
        $rows[] = "{$t},G{$gradeCode} topic {$t},10";
    }
    $builder->save(Grade::where('code', $gradeCode)->first(), Subject::where('code', 'MATH')->first(), $builder->draftFromCsv(implode("\n", $rows)), 'csv', null, null);
    foreach (Topic::active()->where('grade_id', Grade::where('code', $gradeCode)->value('id'))->get() as $topic) {
        foreach (range(1, $perTopic) as $i) {
            $item = ContentItem::create(['topic_id' => $topic->id, 'type' => 'practice_item', 'difficulty' => ($i % 5) + 1, 'language' => 'en', 'status' => 'published', 'source' => 'ai']);
            $v = ContentVersion::create(['content_item_id' => $item->id, 'number' => 1, 'created_at' => now(), 'body' => [
                'stem' => "{$topic->title} question {$i}: what is 5 + 5?", 'interaction' => 'numeric', 'answer' => '10', 'check_expression' => '5+5', 'solution' => ['5 + 5 = 10'],
            ]]);
            $item->update(['current_version_id' => $v->id, 'published_version_id' => $v->id]);
        }
    }
}

beforeEach(function () {
    seedRoles();
    enableMessaging();
    $this->seed([CurriculumSeeder::class, PlanSeeder::class, AvatarItemSeeder::class]);
    Date::setTestNow('2027-02-10 09:00:00'); // Term 1
    $this->parent = parentUser();
    $this->h = ['Authorization' => 'Bearer '.$this->parent->createToken('phone', ['guardian'])->plainTextToken];
});

afterEach(fn () => Date::setTestNow());

it('walks an 11-year-old through every step and finishes', function () {
    $kid = LearnerProfile::factory()->notOnboarded()->aged(11)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => null]);
    $url = "/api/v1/learners/{$kid->uuid}/onboarding";

    $state = $this->getJson($url, $this->h)->assertOk()->json('data');
    expect($state['mode'])->toBe('child')->and($state['steps'])->toBe(['grade', 'languages', 'avatar', 'goals', 'placement'])
        ->and($state['typical_grade']['code'])->toBe('6');

    $this->postJson("{$url}/finish", [], $this->h)->assertUnprocessable()->assertJsonValidationErrors('steps');

    $this->putJson("{$url}/grade", ['grade_code' => '6'], $this->h)->assertOk();
    $this->putJson("{$url}/languages", ['home' => 'zu', 'additional' => 'zu'], $this->h)->assertUnprocessable()->assertJsonValidationErrors('additional');
    $state = $this->putJson("{$url}/languages", ['home' => 'zu', 'additional' => 'en'], $this->h)->assertOk()->json('data');
    expect($state['subjects']['chosen'])->toContain('ZU_HL', 'EN_FAL', 'MATH')->and($kid->refresh()->home_language)->toBe('zu');

    $this->putJson("{$url}/avatar", [], $this->h)->assertOk();
    $this->putJson("{$url}/goals", ['goals' => ['maths_better', 'reading', 'science', 'curious']], $this->h)->assertUnprocessable();
    $this->putJson("{$url}/goals", ['goals' => ['maths_better', 'reading']], $this->h)->assertOk()->assertJsonPath('data.goals.chosen', ['maths_better', 'reading']);
    $this->putJson("{$url}/placement", ['deferred' => true], $this->h)->assertOk();

    $this->postJson("{$url}/finish", [], $this->h)->assertOk()->assertJsonPath('data.onboarded', true);
    expect($kid->refresh()->onboarded_at)->not->toBeNull();
});

it('asks before a grade far from the child’s age, and only a parent can confirm', function () {
    $kid = LearnerProfile::factory()->notOnboarded()->aged(11)->create(['guardian_user_id' => $this->parent->id]);
    $url = "/api/v1/learners/{$kid->uuid}/onboarding/grade";

    $this->putJson($url, ['grade_code' => '9'], $this->h)->assertUnprocessable()->assertJsonValidationErrors(['grade_code' => 'usually for']);
    $child = ['Authorization' => 'Bearer '.$this->parent->createToken('device', ['learner:'.$kid->uuid])->plainTextToken];
    $this->putJson($url, ['grade_code' => '9', 'confirm' => true], $child)->assertUnprocessable()->assertJsonValidationErrors(['grade_code' => 'Ask a grown-up']);
    $this->putJson($url, ['grade_code' => '9', 'confirm' => true], $this->h)->assertOk();
    expect($kid->refresh()->grade->code)->toBe('9');
});

it('lets a Grade 11 learner pick a maths stream and three electives', function () {
    $kid = LearnerProfile::factory()->notOnboarded()->aged(16)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '11')->value('id')]);
    $url = "/api/v1/learners/{$kid->uuid}/onboarding";

    $state = $this->getJson($url, $this->h)->json('data');
    expect($state['steps'])->toContain('subjects')->and(collect($state['subjects']['electives'])->firstWhere('code', 'PHYS_SCI')['about'])->toContain('Physics');

    $this->putJson("{$url}/subjects", ['maths' => 'MATH', 'electives' => ['PHYS_SCI', 'LIFE_SCI', 'GEOGRAPHY']], $this->h)->assertUnprocessable()->assertJsonValidationErrors('languages');
    $this->putJson("{$url}/languages", ['home' => 'en', 'additional' => 'af'], $this->h)->assertOk();
    $this->putJson("{$url}/subjects", ['maths' => 'MATH_LIT', 'electives' => ['PHYS_SCI', 'LIFE_SCI', 'GEOGRAPHY']], $this->h)->assertOk()
        ->assertJsonCount(7, 'data.subjects.chosen');
    $this->putJson("{$url}/goals", ['goals' => ['exams'], 'aim' => 'Study nursing'], $this->h)->assertOk()->assertJsonPath('data.goals.aim', 'Study nursing');
});

it('keeps ages 1–3 in parent mode with no school subjects or placement', function () {
    $kid = LearnerProfile::factory()->notOnboarded()->aged(2)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', 'EY2')->value('id')]);
    $url = "/api/v1/learners/{$kid->uuid}/onboarding";

    $state = $this->getJson($url, $this->h)->json('data');
    expect($state['mode'])->toBe('parent')->and($state['steps'])->toBe(['grade', 'languages', 'avatar', 'goals'])->and($state['goals']['set'])->toBe('early');

    $this->putJson("{$url}/grade", ['grade_code' => 'EY2'], $this->h)->assertOk();
    $this->putJson("{$url}/languages", ['home' => 'xh'], $this->h)->assertOk();
    expect(DB::table('learner_subjects')->where('learner_profile_id', $kid->id)->count())->toBe(0);
    $this->putJson("{$url}/goals", ['goals' => ['talk_more']], $this->h)->assertOk();
    $this->postJson("{$url}/finish", [], $this->h)->assertOk();
});

it('runs an adaptive placement without ever revealing answers', function () {
    foreach (['4', '5', '6'] as $g) {
        mathsWithQuestions($g);
    }
    $kid = LearnerProfile::factory()->aged(11)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '6')->value('id')]);
    app(LearnerSubjects::class)->choose($kid, ['EN_HL', 'AF_FAL'], $this->parent, true);
    $child = ['Authorization' => 'Bearer '.$this->parent->createToken('device', ['learner:'.$kid->uuid])->plainTextToken];

    $overview = $this->getJson("/api/v1/learners/{$kid->uuid}/placements", $child)->json('data');
    expect(collect($overview)->firstWhere('code', 'MATH')['status'])->toBe('not_started')
        ->and(collect($overview)->firstWhere('code', 'EN_HL')['status'])->toBe('unavailable');

    $start = $this->postJson("/api/v1/learners/{$kid->uuid}/placements", ['subject' => 'MATH'], $child)->assertCreated()->json('data');
    $q = $start['question'];
    expect($q)->not->toHaveKeys(['answer', 'solution', 'check_expression', 'difficulty'])->and($q['progress'])->toBe(['answered' => 0, 'max' => 12]);
    // Term 1 in February: the first question is from this grade's Term 1 topic.
    expect(ContentItem::where('uuid', $q['uuid'])->first()->topic->title)->toBe('G6 topic 1');

    // Wrong, wrong, then right every time: the check steps down, climbs back and stops.
    $answers = ['3', '3'];
    $count = 0;
    while ($q !== null) {
        $res = $this->postJson("/api/v1/learners/{$kid->uuid}/placements/{$start['uuid']}/answers", ['item' => $q['uuid'], 'answer' => $answers[$count] ?? '10', 'ms' => 4000], $child)
            ->assertOk()->assertJsonPath('data.message', 'Thanks!')->json('data');
        expect($res)->not->toHaveKey('correct');
        $q = $res['question'];
        $count++;
    }
    expect($count)->toBeGreaterThanOrEqual(PlacementEngine::MIN)->toBeLessThanOrEqual(PlacementEngine::MAX);

    $session = PlacementSession::where('uuid', $start['uuid'])->first();
    expect($session->status)->toBe('done')->and(DB::table('placement_answers')->where('placement_session_id', $session->id)->where('level', -1)->exists())->toBeTrue();

    // Parent view only.
    $this->getJson("/api/v1/learners/{$kid->uuid}/placements/results", $child)->assertForbidden();
    $results = $this->getJson("/api/v1/learners/{$kid->uuid}/placements/results", $this->h)->assertOk()->json('data.0');
    expect($results['subject']['code'])->toBe('MATH')->and($results['secure_up_to'])->not->toBeNull();
});

it('gives Little Builders a shorter check and lets anyone stop early', function () {
    foreach (['R', '1'] as $g) {
        mathsWithQuestions($g, 4);
    }
    $kid = LearnerProfile::factory()->aged(6)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '1')->value('id')]);
    app(LearnerSubjects::class)->choose($kid, ['EN_HL', 'ZU_FAL'], $this->parent, true);

    $s = $this->postJson("/api/v1/learners/{$kid->uuid}/placements", ['subject' => 'MATH'], $this->h)->json('data');
    expect($s['question']['progress']['max'])->toBe(6);
    $this->postJson("/api/v1/learners/{$kid->uuid}/placements/{$s['uuid']}/answers", ['item' => $s['question']['uuid'], 'answer' => '10'], $this->h)->assertOk();
    $this->postJson("/api/v1/learners/{$kid->uuid}/placements/{$s['uuid']}/finish", [], $this->h)->assertOk()->assertJsonPath('data.message', 'Great, we know where to start.');
    $this->postJson("/api/v1/learners/{$kid->uuid}/placements/{$s['uuid']}/answers", ['item' => $s['question']['uuid'], 'answer' => '10'], $this->h)->assertStatus(409);
});

it('sends a child who has not onboarded to onboarding on the website', function () {
    $kid = LearnerProfile::factory()->notOnboarded()->aged(9)->create(['guardian_user_id' => $this->parent->id]);
    $this->actingAs($this->parent)->post("/learn/open/{$kid->uuid}");
    $this->get('/learn/home')->assertRedirect('/learn/onboarding');
    $this->get('/learn/onboarding')->assertOk()->assertInertia(fn ($p) => $p->component('learn/Onboarding')->where('learner.onboarded', false));
});
