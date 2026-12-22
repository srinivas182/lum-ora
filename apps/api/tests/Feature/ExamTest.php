<?php

use App\Domain\Assessment\AssessmentEngine;
use App\Domain\Assessment\ExamEngine;
use App\Domain\Curriculum\CurriculumBuilder;
use App\Domain\Curriculum\LearnerSubjects;
use App\Domain\Universities\Aps;
use App\Models\ContentItem;
use App\Models\ContentVersion;
use App\Models\ExamAttempt;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Plan;
use App\Models\Subject;
use App\Models\Subscription;
use App\Models\Topic;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\ExamPaperSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** A numeric question bank for one topic: "n + d" with answer n + d at every difficulty. */
function examBank(Topic $topic, int $perLevel = 5): void
{
    foreach (range(1, 5) as $d) {
        foreach (range(1, $perLevel) as $n) {
            $item = ContentItem::create(['topic_id' => $topic->id, 'type' => 'practice_item', 'difficulty' => $d, 'language' => 'en', 'status' => 'published', 'source' => 'ai', 'interaction' => 'numeric', 'skills' => ['working']]);
            $v = ContentVersion::create(['content_item_id' => $item->id, 'number' => 1, 'created_at' => now(), 'body' => [
                'stem' => "{$topic->title}: {$n} + {$d}", 'interaction' => 'numeric', 'answer' => (string) ($n + $d), 'solution' => ["{$n} + {$d} = ".($n + $d)], 'skills' => ['working'],
            ]]);
            $item->update(['current_version_id' => $v->id, 'published_version_id' => $v->id]);
        }
    }
}

function examAnswer(array $q, bool $right): array
{
    return ['value' => $right ? ContentItem::where('uuid', $q['uuid'])->first()->publishedVersion->body['answer'] : '0'];
}

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, PlanSeeder::class, ExamPaperSeeder::class]);
    $b = app(CurriculumBuilder::class);
    $b->activate($b->save(Grade::where('code', '12')->first(), Subject::where('code', 'MATH')->first(), $b->draftFromCsv("term,title\n1,Number patterns and sequences\n1,Functions and inverses\n2,Differential calculus\n2,Finance and growth\n3,Probability\n3,Equations and inequalities\n4,Revision and exam practice"), 'csv', null, null), null);
    foreach (Topic::query()->whereHas('subject', fn ($q) => $q->where('code', 'MATH'))->whereHas('grade', fn ($q) => $q->where('code', '12'))->get() as $t) {
        examBank($t);
    }
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(17)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '12')->value('id'), 'onboarded_at' => now()]);
    app(LearnerSubjects::class)->choose($this->kid, ['EN_HL', 'AF_FAL', 'MATH', 'PHYS_SCI', 'LIFE_SCI', 'GEOGRAPHY'], $this->parent, true);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('device', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
});

afterEach(fn () => Carbon::setTestNow());

function premium(LearnerProfile $kid): void
{
    Subscription::create(['learner_profile_id' => $kid->id, 'plan_id' => Plan::where('key', 'premium')->value('id'), 'source' => 'web', 'gateway' => 'payfast', 'status' => 'active', 'current_period_end' => now()->addMonth()]);
}

it('builds a full Mathematics P1 mock to the outline, timed, with Lum off, and marks it by section and topic', function () {
    $paper = collect($this->getJson("{$this->base}/exams", $this->child)->assertOk()->json('data.papers'))->firstWhere('title', 'Mathematics Paper 1');
    expect($paper)->toMatchArray(['minutes' => 180, 'marks' => 150]);
    $this->postJson("{$this->base}/exams", ['kind' => 'mock', 'paper' => $paper['id']], $this->child)->assertUnprocessable()->assertJsonValidationErrors('exam'); // Premium only
    premium($this->kid);

    $a = $this->postJson("{$this->base}/exams", ['kind' => 'mock', 'paper' => $paper['id']], $this->child)->assertCreated()->json('data');
    expect($a['minutes'])->toBe(180)->and($a['marks_total'])->toBeGreaterThanOrEqual(150)->toBeLessThan(160)
        ->and($a['question'])->toHaveKeys(['section', 'marks'])->not->toHaveKeys(['answer', 'solution'])
        ->and(app(AssessmentEngine::class)->inProgress($this->kid))->toBeTrue();
    $this->postJson("{$this->base}/exams", ['kind' => 'timed', 'subject' => 'MATH', 'topics' => [Topic::first()->uuid], 'minutes' => 20], $this->child)->assertUnprocessable(); // one at a time

    $attempt = ExamAttempt::where('uuid', $a['uuid'])->first();
    $sections = collect($attempt->items)->groupBy('section')->map->sum('marks');
    expect($sections->keys()->all())->toBe(['Algebra, equations and inequalities', 'Number patterns and sequences', 'Finance, growth and decay', 'Functions and graphs', 'Differential calculus', 'Probability'])
        ->and($sections['Differential calculus'])->toBeGreaterThanOrEqual(35);
    $calc = Topic::where('title', 'Differential calculus')->value('id');
    expect(collect($attempt->items)->where('section', 'Differential calculus')->pluck('topic_id')->unique()->all())->toBe([$calc]);

    // Right on everything except calculus.
    $q = $a['question'];
    while ($q !== null) {
        $right = ContentItem::where('uuid', $q['uuid'])->value('topic_id') !== $calc;
        $q = $this->postJson("{$this->base}/exams/{$a['uuid']}/responses", ['item' => $q['uuid'], 'response' => examAnswer($q, $right), 'ms' => 4000], $this->child)->assertOk()->json('data.question');
    }
    $r = $this->getJson("{$this->base}/exams/{$a['uuid']}", $this->child)->assertOk()->json('data');
    expect($r['status'])->toBe('done')->and($r['result']['topics'][0])->toMatchArray(['title' => 'Differential calculus', 'percent' => 0])
        ->and($r['result']['level'])->toBe(Aps::level((int) floor($r['result']['percent'])))
        ->and($r['result']['review'][0]['memo'])->not->toBeEmpty()
        ->and(app(AssessmentEngine::class)->inProgress($this->kid))->toBeFalse();
});

it('pauses once, keeps the time left, and hands the paper in when time is up', function () {
    Carbon::setTestNow('2027-05-10 09:00:00');
    premium($this->kid);
    $topic = Topic::where('title', 'Probability')->first();
    $a = $this->postJson("{$this->base}/exams", ['kind' => 'timed', 'subject' => 'MATH', 'topics' => [$topic->uuid], 'minutes' => 20], $this->child)->assertCreated()->json('data');
    expect($a['seconds_left'])->toBe(1200);
    $q = $a['question'];
    $this->postJson("{$this->base}/exams/{$a['uuid']}/responses", ['item' => $q['uuid'], 'response' => examAnswer($q, true)], $this->child)->assertOk();

    Carbon::setTestNow('2027-05-10 09:05:00');
    $this->postJson("{$this->base}/exams/{$a['uuid']}/pause", [], $this->child)->assertOk()->assertJsonPath('data.status', 'paused')->assertJsonPath('data.seconds_left', 900);
    Carbon::setTestNow('2027-05-10 11:00:00'); // the power is back two hours later
    expect(app(AssessmentEngine::class)->inProgress($this->kid))->toBeFalse();
    $this->postJson("{$this->base}/exams/{$a['uuid']}/resume", [], $this->child)->assertOk()->assertJsonPath('data.seconds_left', 900)->assertJsonPath('data.can_pause', false);
    $this->postJson("{$this->base}/exams/{$a['uuid']}/pause", [], $this->child)->assertUnprocessable();

    Carbon::setTestNow('2027-05-10 11:16:00');
    $q = $this->getJson("{$this->base}/exams/{$a['uuid']}", $this->child)->json('data');
    expect($q['status'])->toBe('done')->and($q['result']['out_of_time'])->toBeTrue()->and($q['result']['answered'])->toBe(1);
    expect(app(ExamEngine::class)->sweep())->toBe(0);
});

it('builds a term test weighted across that term’s topics, and keeps mocks to Grade 12', function () {
    premium($this->kid);
    $a = $this->postJson("{$this->base}/exams", ['kind' => 'term', 'subject' => 'MATH', 'term' => 2], $this->child)->assertCreated()->json('data');
    $topics = Topic::whereIn('id', collect(ExamAttempt::where('uuid', $a['uuid'])->first()->items)->pluck('topic_id'))->pluck('title')->sort()->values()->all();
    expect($topics)->toBe(['Differential calculus', 'Finance and growth'])->and($a['title'])->toBe('Mathematics · Term 2 test')->and($a['minutes'])->toBe(60);
    $this->postJson("{$this->base}/exams/{$a['uuid']}/finish", [], $this->child)->assertOk()->assertJsonPath('data.result.marks', 0);

    $this->postJson("{$this->base}/exams", ['kind' => 'term', 'subject' => 'HISTORY', 'term' => 1], $this->child)->assertUnprocessable()->assertJsonValidationErrors('subject');
    $grade11 = LearnerProfile::factory()->aged(16)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '11')->value('id'), 'onboarded_at' => now()]);
    premium($grade11);
    $h = ['Authorization' => 'Bearer '.$this->parent->createToken('d2', ['learner:'.$grade11->uuid])->plainTextToken];
    expect($this->getJson("/api/v1/learners/{$grade11->uuid}/exams", $h)->json('data.papers'))->toBe([]);
    $this->postJson("/api/v1/learners/{$grade11->uuid}/exams", ['kind' => 'mock', 'paper' => DB::table('exam_papers')->value('id')], $h)->assertUnprocessable();
});

it('lets HQ content editors change a paper outline; the total is the sum of its sections', function () {
    [$admin, $secret] = staffWith2fa('hq_admin', 'admin@lumora.co.za');
    app('auth')->forgetGuards();
    signInHq($admin, $secret);
    $id = DB::table('exam_papers')->where('title', 'Mathematics Paper 1')->value('id');
    $this->get('/hq/exams')->assertOk()->assertInertia(fn ($p) => $p->component('hq/Exams')->where('canEdit', true)->has('papers', 14));
    $this->put("/hq/exams/{$id}", ['title' => 'Mathematics Paper 1', 'minutes' => 150, 'sections' => [['title' => 'Calculus', 'marks' => 100, 'keywords' => ['Calculus']], ['title' => 'Probability', 'marks' => 50, 'keywords' => []]]])->assertRedirect();
    $row = DB::table('exam_papers')->find($id);
    expect($row->minutes)->toBe(150)->and($row->total_marks)->toBe(150)->and(json_decode($row->sections, true)[0]['keywords'])->toBe(['calculus']);
    $this->put("/hq/exams/{$id}", ['title' => 'Too long', 'minutes' => 150, 'sections' => [['title' => 'A', 'marks' => 200], ['title' => 'B', 'marks' => 200]]])->assertSessionHasErrors('sections');
});
