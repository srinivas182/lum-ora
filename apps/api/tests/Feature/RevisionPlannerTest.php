<?php

use App\Domain\Curriculum\CurriculumBuilder;
use App\Domain\Curriculum\LearnerSubjects;
use App\Domain\Plan\RevisionPlanner;
use App\Models\AssessmentAttempt;
use App\Models\ContentItem;
use App\Models\ContentVersion;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Subject;
use App\Models\Topic;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    Carbon::setTestNow('2027-05-03 08:00:00'); // Monday, Term 2
    seedRoles();
    $this->seed([CurriculumSeeder::class, PlanSeeder::class]);
    $b = app(CurriculumBuilder::class);
    $b->activate($b->save(Grade::where('code', '11')->first(), Subject::where('code', 'MATH')->first(), $b->draftFromCsv("term,title\n1,Exponents\n1,Equations\n2,Trigonometry\n2,Measurement\n3,Probability\n4,Statistics"), 'csv', null, null), null);
    foreach (['Exponents' => 2, 'Equations' => 3, 'Trigonometry' => 5, 'Measurement' => 1, 'Probability' => 2, 'Statistics' => 2] as $t => $w) {
        Topic::where('title', $t)->update(['weight' => $w]);
    }
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(16)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '11')->value('id'), 'onboarded_at' => now()]);
    app(LearnerSubjects::class)->choose($this->kid, ['EN_HL', 'AF_FAL', 'MATH', 'PHYS_SCI', 'LIFE_SCI', 'GEOGRAPHY'], $this->parent, true);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('device', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
    $this->topic = fn (string $title) => Topic::where('title', $title)->firstOrFail();
});

afterEach(fn () => Carbon::setTestNow());

/** Records past test answers for a topic: $right of $n correct. */
function testAnswers(LearnerProfile $kid, Topic $topic, int $right, int $n): void
{
    $item = ContentItem::create(['topic_id' => $topic->id, 'type' => 'practice_item', 'difficulty' => 3, 'language' => 'en', 'status' => 'published', 'source' => 'ai']);
    $v = ContentVersion::create(['content_item_id' => $item->id, 'number' => 1, 'created_at' => now(), 'body' => ['stem' => 'x']]);
    $attempt = AssessmentAttempt::query()->create(['learner_profile_id' => $kid->id, 'topic_id' => $topic->id, 'kind' => 'test', 'language' => 'en', 'status' => 'done', 'items' => [$item->id], 'started_at' => now()->subDays(3)]);
    foreach (range(1, $n) as $i) {
        DB::table('assessment_responses')->insert(['learner_profile_id' => $kid->id, 'assessment_attempt_id' => $attempt->id, 'topic_id' => $topic->id, 'content_item_id' => $item->id, 'content_version_id' => $v->id,
            'difficulty' => 3, 'response' => '{}', 'correct' => $i <= $right, 'partial' => 0, 'answered_at' => now()->subDays(3)]);
    }
}

it('plans the weakest topics first, spaced, at most 2 a day, only from topics up to the exam term', function () {
    testAnswers($this->kid, ($this->topic)('Trigonometry'), 1, 5);   // 20%: weakest
    testAnswers($this->kid, ($this->topic)('Exponents'), 5, 5);      // 100%
    DB::table('topic_mastery')->insert(['learner_profile_id' => $this->kid->id, 'topic_id' => ($this->topic)('Exponents')->id, 'level' => 'mastered', 'created_at' => now(), 'updated_at' => now()]);

    $v = $this->putJson("{$this->base}/revision/exams", ['exams' => [['subject' => 'MATH', 'label' => 'Paper 1', 'date' => '2027-06-07']]], $this->child)->assertOk()->json('data');
    expect($v['exams'][0])->toMatchArray(['subject_code' => 'MATH', 'label' => 'Paper 1', 'days' => 35]);
    $sessions = collect($v['sessions']);
    expect($sessions->first())->toMatchArray(['date' => '2027-05-04', 'round' => 'first', 'reason' => 'You got 20% in recent tests'])->and($sessions->first()['topic']['title'])->toBe('Trigonometry');
    expect($sessions->pluck('topic.title')->unique()->values()->all())->not->toContain('Probability')->not->toContain('Statistics'); // terms 3 and 4 aren't in a June exam
    expect($sessions->countBy('date')->max())->toBeLessThanOrEqual(2)
        ->and($sessions->max('date'))->toBeLessThan('2027-06-07')
        ->and($sessions->where('topic.title', 'Trigonometry')->pluck('date')->all())->toBe(['2027-05-04', '2027-05-07', '2027-05-14'])
        ->and($sessions->first()['minutes'])->toBe(30)
        ->and($sessions->last()['topic']['title'])->toBe('Exponents'); // mastered and 100%: last

    // The learning calendar shows the planned days.
    expect($this->getJson("{$this->base}/calendar?month=2027-05", $this->child)->assertOk()->json('data.revision'))->toContain('2027-05-04');
});

it('lets the learner move and tick off sessions, and keeps them when the plan is rebuilt', function () {
    $v = $this->putJson("{$this->base}/revision/exams", ['exams' => [['subject' => 'MATH', 'date' => '2027-05-20']]], $this->child)->assertOk()->json('data');
    $first = $v['sessions'][0];
    $this->putJson("{$this->base}/revision/sessions/{$first['uuid']}", ['date' => '2027-05-25'], $this->child)->assertUnprocessable(); // after the exam
    $full = collect($v['sessions'])->countBy('date')->filter(fn ($n, $d) => $n >= 2 && $d !== $first['date'])->keys()->first();
    expect($full)->not->toBeNull();
    $this->putJson("{$this->base}/revision/sessions/{$first['uuid']}", ['date' => $full], $this->child)->assertUnprocessable();
    $this->putJson("{$this->base}/revision/sessions/{$first['uuid']}", ['date' => '2027-05-19'], $this->child)->assertOk();
    $second = $v['sessions'][1];
    $this->putJson("{$this->base}/revision/sessions/{$second['uuid']}", ['status' => 'done'], $this->child)->assertOk();

    app(RevisionPlanner::class)->build($this->kid);
    $after = collect($this->getJson("{$this->base}/revision", $this->child)->json('data.sessions'))->keyBy('uuid');
    expect($after[$first['uuid']]['date'])->toBe('2027-05-19')->and($after[$second['uuid']]['status'])->toBe('done');

    $this->putJson("{$this->base}/revision/exams", ['exams' => [['subject' => 'MATH', 'date' => '2027-05-20'], ['subject' => 'MATH', 'label' => 'Paper 2', 'date' => '2027-05-27']]], $this->child)->assertOk();
    $firsts = collect($this->getJson("{$this->base}/revision", $this->child)->json('data.sessions'))->where('round', 'first')->countBy('topic.title');
    expect($firsts->max())->toBe(1); // two papers in one subject don't plan a topic twice
});

it('suggests exam dates from the school calendar and refuses dates in the past or other subjects', function () {
    DB::table('school_terms')->insert(['year' => 2027, 'term' => 2, 'starts_on' => '2027-04-06', 'ends_on' => '2027-06-25', 'created_at' => now(), 'updated_at' => now()]);
    $s = $this->getJson("{$this->base}/revision", $this->child)->assertOk()->json('data.suggested');
    expect(collect($s)->pluck('subject_code')->sort()->values()->all())->toContain('MATH')->and($s[0]['date'])->toBe('2027-06-11');
    $v = $this->postJson("{$this->base}/revision/suggested", [], $this->child)->assertOk()->json('data');
    expect(collect($v['exams'])->firstWhere('subject_code', 'MATH')['source'])->toBe('school')->and($v['suggested'])->toBe([]);

    $this->putJson("{$this->base}/revision/exams", ['exams' => [['subject' => 'MATH', 'date' => '2027-04-01']]], $this->child)->assertUnprocessable();
    $this->putJson("{$this->base}/revision/exams", ['exams' => [['subject' => 'HISTORY', 'date' => '2027-06-01']]], $this->child)->assertUnprocessable();
});
