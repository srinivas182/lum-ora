<?php

use App\Domain\Curriculum\CurriculumBuilder;
use App\Domain\Progress\LearningDays;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Subject;
use App\Models\Topic;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    seedRoles();
    Date::setTestNow('2027-03-10 08:00:00'); // Wednesday
    $this->parent = parentUser();
    $this->days = app(LearningDays::class);
});

function tokenFor($user, array $abilities): array
{
    return ['Authorization' => 'Bearer '.$user->createToken('device', $abilities)->plainTextToken];
}

it('counts a day after a finished session or three answers, in South African time', function () {
    $kid = LearnerProfile::factory()->aged(10)->create(['guardian_user_id' => $this->parent->id]);
    // Monday: two answers only (does not count). Tuesday 23:30 UTC = Wednesday 01:30 SAST: finished session.
    $this->days->answered($kid->id, Date::parse('2027-03-08 09:00:00'), 40_000);
    $this->days->answered($kid->id, Date::parse('2027-03-08 09:01:00'), 9_000_000);
    $this->days->completed($kid->id, Date::parse('2027-03-09 23:30:00'));
    foreach (range(1, 3) as $i) {
        $this->days->answered($kid->id, Date::parse('2027-03-01 10:00:00'), 60_000);
    }

    $h = tokenFor($this->parent, ['learner:'.$kid->uuid]);
    $data = $this->getJson("/api/v1/learners/{$kid->uuid}/calendar?month=2027-03", $h)->assertOk()->json('data');
    expect(collect($data['days'])->pluck('date')->all())->toBe(['2027-03-01', '2027-03-10'])
        ->and($data['days'][0]['minutes'])->toBe(3)
        ->and($data['week']['days'])->toBe(['2027-03-10'])
        ->and($data['week']['goal'])->toBe(3)
        ->and($data['week']['met'])->toBeFalse()
        ->and(DB::table('learning_days')->where('date', '2027-03-08')->value('seconds'))->toBe(340); // 40 s + capped 300 s
    expect(json_encode($data))->not->toContain('streak');
});

it('names topics mastered this week in the summary', function () {
    $kid = LearnerProfile::factory()->aged(10)->create(['guardian_user_id' => $this->parent->id]);
    $this->seed(CurriculumSeeder::class);
    $b = app(CurriculumBuilder::class);
    $b->save(Grade::where('code', '4')->first(), Subject::where('code', 'MATH')->first(), $b->draftFromCsv("term,title\n1,Fractions\n2,Shapes\n3,Time\n4,Data"), 'csv', null, null);
    $topic = Topic::where('title', 'Fractions')->first();
    DB::table('mastery_events')->insert(['learner_profile_id' => $kid->id, 'topic_id' => $topic->id, 'from' => 'confident', 'to' => 'mastered', 'reason' => 'test', 'created_at' => now()]);
    expect($this->days->week($kid)['mastered'])->toBe(['Fractions']);
});

it('lets the parent set the goal, Rising learners too, but not Little Builders', function () {
    $rising = LearnerProfile::factory()->aged(10)->create(['guardian_user_id' => $this->parent->id]);
    $little = LearnerProfile::factory()->aged(5)->create(['guardian_user_id' => $this->parent->id]);

    $this->putJson("/api/v1/learners/{$rising->uuid}/weekly-goal", ['weekly_goal' => 5], tokenFor($this->parent, ['learner:'.$rising->uuid]))->assertOk()->assertJsonPath('data.goal', 5);
    $lh = tokenFor($this->parent, ['learner:'.$little->uuid]);
    expect($this->getJson("/api/v1/learners/{$little->uuid}/calendar", $lh)->json('data.can_set_goal'))->toBeFalse();
    $this->putJson("/api/v1/learners/{$little->uuid}/weekly-goal", ['weekly_goal' => 2], $lh)->assertForbidden();

    $g = tokenFor($this->parent, ['guardian']);
    $this->putJson("/api/v1/learners/{$little->uuid}/weekly-goal", ['weekly_goal' => 2], $g)->assertOk()->assertJsonPath('data.goal', 2);
    $this->putJson("/api/v1/learners/{$little->uuid}/weekly-goal", ['weekly_goal' => 8], $g)->assertUnprocessable();
});
