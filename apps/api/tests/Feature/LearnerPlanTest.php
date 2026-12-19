<?php

use App\Domain\Curriculum\CurriculumBuilder;
use App\Domain\Curriculum\LearnerSubjects;
use App\Domain\Curriculum\SchoolCalendar;
use App\Domain\Plan\PlanGenerator;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\PlacementSession;
use App\Models\Subject;
use App\Models\Topic;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

function liveMaths(string $grade, array $titlesByTerm): void
{
    $rows = ['term,title,weeks'];
    foreach ($titlesByTerm as $term => $titles) {
        foreach ($titles as $t) {
            $rows[] = "{$term},{$t},".intdiv(10, count($titles));
        }
    }
    $b = app(CurriculumBuilder::class);
    $b->save(Grade::where('code', $grade)->first(), Subject::where('code', 'MATH')->first(), $b->draftFromCsv(implode("\n", $rows)), 'csv', null, null);
}

beforeEach(function () {
    seedRoles();
    enableMessaging();
    $this->seed(CurriculumSeeder::class);
    Date::setTestNow('2027-05-12 10:00:00'); // Term 2 by the usual months
    liveMaths('5', [1 => ['Whole numbers 5', 'Patterns 5'], 2 => ['Common fractions 5', 'Shapes 5'], 3 => ['Measurement 5'], 4 => ['Data 5']]);
    liveMaths('6', [1 => ['Whole numbers 6', 'Number sentences 6'], 2 => ['Common fractions 6', 'Decimals 6', 'Geometry 6'], 3 => ['Time 6'], 4 => ['Probability 6']]);
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(11)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '6')->value('id')]);
    app(LearnerSubjects::class)->choose($this->kid, ['EN_HL', 'ZU_FAL'], $this->parent, true);
    $this->h = ['Authorization' => 'Bearer '.$this->parent->createToken('phone', ['guardian'])->plainTextToken];
    $this->topic = fn (string $title) => Topic::active()->where('title', $title)->first();
});

afterEach(fn () => Date::setTestNow());

it('builds this term’s path with catch-up placed before the topic that needs it', function () {
    $fractions6 = ($this->topic)('Common fractions 6');
    $fractions5 = ($this->topic)('Common fractions 5');
    $whole6 = ($this->topic)('Whole numbers 6');
    DB::table('topic_prerequisites')->insert(['topic_id' => ($this->topic)('Decimals 6')->id, 'requires_topic_id' => $fractions5->id, 'strength' => 'essential']);
    PlacementSession::create([
        'learner_profile_id' => $this->kid->id, 'subject_id' => $fractions6->subject_id, 'grade_id' => $this->kid->grade_id, 'language' => 'en',
        'status' => 'done', 'state' => [], 'started_at' => now(), 'finished_at' => now(),
        'gaps' => [['topic_id' => $fractions5->id, 'level' => -1, 'confidence' => 1.0], ['topic_id' => $whole6->id, 'level' => 0, 'confidence' => 0.5], ['topic_id' => $fractions6->id, 'level' => 0, 'confidence' => 1.0]],
    ]);

    $data = $this->getJson("/api/v1/learners/{$this->kid->uuid}/plan", $this->h)->assertOk()->json('data');
    $maths = collect($data['subjects'])->firstWhere('code', 'MATH');
    expect($data['term'])->toBe(2)
        ->and(collect($maths['items'])->pluck('title')->all())->toBe(['Whole numbers 6', 'Common fractions 6', 'Common fractions 5', 'Decimals 6', 'Geometry 6'])
        // An earlier-term gap with no prerequisite link goes before the term's first topic.
        ->and($maths['items'][0])->toMatchArray(['kind' => 'catch_up', 'reason' => 'Needed for Common fractions 6'])
        ->and($maths['items'][1])->toMatchArray(['kind' => 'grade', 'needs_work' => true])
        // A linked gap goes just before the topic that needs it.
        ->and($maths['items'][2])->toMatchArray(['kind' => 'catch_up', 'reason' => 'Needed for Decimals 6', 'grade' => 'Grade 5'])
        ->and($data['today'][0]['kind'])->toBe('catch_up')
        ->and(collect($data['subjects'])->firstWhere('code', 'EN_HL'))->toMatchArray(['items' => [], 'total' => 0]);

    // The catch-up lesson opens; another Grade 5 topic does not.
    $this->getJson("/api/v1/learners/{$this->kid->uuid}/topics/{$fractions5->uuid}/lesson", $this->h)->assertOk()->assertJsonPath('data.coming_soon', true);
    $this->getJson("/api/v1/learners/{$this->kid->uuid}/topics/".($this->topic)('Shapes 5')->uuid.'/lesson', $this->h)->assertNotFound();
});

it('keeps finished items when the plan is rebuilt, and moves on when the term changes', function () {
    $plans = app(PlanGenerator::class);
    $plans->generate($this->kid, 'onboarding');
    $fractions = ($this->topic)('Common fractions 6');
    DB::table('plan_items')->where('topic_id', $fractions->id)->update(['status' => 'done', 'done_at' => now()]);

    $plans->generate($this->kid, 'subjects');
    expect(DB::table('learner_plans')->where('learner_profile_id', $this->kid->id)->where('status', 'active')->count())->toBe(1)
        ->and(DB::table('plan_items')->join('learner_plans', 'learner_plans.id', '=', 'plan_items.learner_plan_id')->where('learner_plans.status', 'active')->where('topic_id', $fractions->id)->value('plan_items.status'))->toBe('done');

    expect($plans->refreshIfTermChanged($this->kid))->toBeFalse();
    Date::setTestNow('2027-07-20');
    $this->artisan('plans:refresh')->assertSuccessful();
    $data = $this->getJson("/api/v1/learners/{$this->kid->uuid}/plan", $this->h)->json('data');
    expect($data['term'])->toBe(3)->and(collect($data['subjects'])->firstWhere('code', 'MATH')['items'][0]['title'])->toBe('Time 6');
});

it('follows the school calendar HQ sets, looking ahead in the holidays', function () {
    [$editor, $secret] = staffWith2fa('content_editor', 'ed@lumora.co.za');
    signInHq($editor, $secret);
    $terms = [['starts_on' => '2027-01-14', 'ends_on' => '2027-03-27'], ['starts_on' => '2027-04-08', 'ends_on' => '2027-06-26'], ['starts_on' => '2027-07-21', 'ends_on' => '2027-10-02'], ['starts_on' => '2027-10-12', 'ends_on' => '2027-12-10']];
    $this->put('/hq/curriculum/calendar', ['year' => 2027, 'terms' => [...array_slice($terms, 0, 3), ['starts_on' => '2027-09-01', 'ends_on' => '2027-12-10']]])->assertSessionHasErrors('terms.3.starts_on');
    $this->put('/hq/curriculum/calendar', ['year' => 2027, 'terms' => $terms])->assertSessionHas('status');

    $cal = app(SchoolCalendar::class);
    expect($cal->current(Carbon::parse('2027-04-01')))->toBe(['year' => 2027, 'term' => 2])
        ->and($cal->current(Carbon::parse('2027-07-01')))->toBe(['year' => 2027, 'term' => 3])
        ->and($cal->current(Carbon::parse('2027-12-20')))->toBe(['year' => 2028, 'term' => 1])
        ->and($cal->current(Carbon::parse('2028-05-01')))->toBe(['year' => 2028, 'term' => 2]);
});

it('shows the plan and topic pages on the website, and the plan to the parent only through the parent view', function () {
    $this->actingAs($this->parent)->post("/learn/open/{$this->kid->uuid}");
    $this->get('/learn/learn')->assertOk()->assertInertia(fn ($p) => $p->component('learn/Plan'));
    $this->get('/learn/topics/'.($this->topic)('Decimals 6')->uuid)->assertOk()->assertInertia(fn ($p) => $p->component('learn/Topic'));
    $this->get('/learn/topics/not-a-uuid')->assertNotFound();
});

it('gives children under Grade R no school plan', function () {
    $baby = LearnerProfile::factory()->aged(2)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', 'EY2')->value('id')]);
    $this->getJson("/api/v1/learners/{$baby->uuid}/plan", $this->h)->assertOk()->assertJsonPath('data.available', false);
});
