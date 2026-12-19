<?php

use App\Domain\Assessment\AssessmentEngine;
use App\Domain\Content\ContentEngine;
use App\Domain\Curriculum\CurriculumBuilder;
use App\Domain\Curriculum\LearnerSubjects;
use App\Models\AssessmentAttempt;
use App\Models\ContentItem;
use App\Models\ContentVersion;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Plan;
use App\Models\Subject;
use App\Models\Subscription;
use App\Models\Topic;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Support\Facades\DB;

/** Questions across difficulties and two skills; the answer to "n + d" is n + d. */
function testBank(Topic $topic, int $perLevel = 6): void
{
    foreach (range(1, 5) as $d) {
        foreach (range(1, $perLevel) as $n) {
            $item = ContentItem::create(['topic_id' => $topic->id, 'type' => 'practice_item', 'difficulty' => $d, 'language' => 'en', 'status' => 'published', 'source' => 'ai',
                'interaction' => 'numeric', 'skills' => [$n % 2 ? 'adding' : 'subtracting']]);
            $v = ContentVersion::create(['content_item_id' => $item->id, 'number' => 1, 'created_at' => now(), 'body' => [
                'stem' => "{$n} + {$d} at level {$d}", 'interaction' => 'numeric', 'answer' => (string) ($n + $d), 'solution' => ["{$n} + {$d} = ".($n + $d)],
                'skills' => [$n % 2 ? 'adding' : 'subtracting'], 'misconceptions' => ['numeric' => 'Line up the units first.'],
            ]]);
            $item->update(['current_version_id' => $v->id, 'published_version_id' => $v->id]);
        }
    }
}

function answerFor(array $q): array
{
    return ['value' => ContentItem::where('uuid', $q['uuid'])->first()->publishedVersion->body['answer']];
}

beforeEach(function () {
    seedRoles();
    enableMessaging();
    $this->seed([CurriculumSeeder::class, PlanSeeder::class]);
    $b = app(CurriculumBuilder::class);
    $b->save(Grade::where('code', '5')->first(), Subject::where('code', 'MATH')->first(), $b->draftFromCsv("term,title\n1,Sums\n2,Shapes\n3,Time\n4,Data"), 'csv', null, null);
    $this->topic = Topic::active()->where('title', 'Sums')->first();
    testBank($this->topic);
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(11)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => $this->topic->grade_id]);
    app(LearnerSubjects::class)->choose($this->kid, ['EN_HL', 'AF_FAL'], $this->parent, true);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('device', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->guardian = ['Authorization' => 'Bearer '.$this->parent->createToken('phone', ['guardian'])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
});

it('gives Standard a 5-question check and hides the upgrade from the child', function () {
    $this->getJson("{$this->base}/topics/{$this->topic->uuid}/assessment", $this->child)->assertOk()->assertJsonPath('data.kind', 'check')->assertJsonPath('data.questions', 5);
    $this->postJson("{$this->base}/topics/{$this->topic->uuid}/assessments", ['kind' => 'test'], $this->child)->assertUnprocessable()->assertJsonValidationErrors('kind');

    expect($this->getJson("{$this->base}/assessments", $this->child)->json('data'))->not->toHaveKey('tests_included');
    $this->getJson("{$this->base}/assessments", $this->guardian)->assertJsonPath('data.tests_included', false);
});

it('runs a Premium topic test with no feedback, then marks it by skill with every solution', function () {
    Subscription::create(['learner_profile_id' => $this->kid->id, 'plan_id' => Plan::where('key', 'premium')->value('id'), 'source' => 'web', 'gateway' => 'payfast', 'status' => 'active', 'current_period_end' => now()->addMonth()]);
    $a = $this->postJson("{$this->base}/topics/{$this->topic->uuid}/assessments", [], $this->child)->assertCreated()->json('data');
    expect($a['kind'])->toBe('test')->and($a['question']['progress'])->toBe(['answered' => 0, 'total' => 12])->and($a['question'])->not->toHaveKeys(['answer', 'solution']);

    $attempt = AssessmentAttempt::where('uuid', $a['uuid'])->first();
    $difficulties = ContentItem::whereIn('id', $attempt->items)->pluck('difficulty')->countBy()->all();
    expect(($difficulties[1] ?? 0) + ($difficulties[2] ?? 0))->toBe(3)->and($difficulties[3])->toBe(5)->and(($difficulties[4] ?? 0) + ($difficulties[5] ?? 0))->toBe(4);
    expect(app(AssessmentEngine::class)->inProgress($this->kid))->toBeTrue();

    $q = $a['question'];
    $n = 0;
    while ($q !== null) {
        $skill = ContentItem::where('uuid', $q['uuid'])->first()->skills[0];
        // Right on adding, wrong on subtracting.
        $r = $this->postJson("{$this->base}/assessments/{$a['uuid']}/responses", ['item' => $q['uuid'], 'response' => $skill === 'adding' ? answerFor($q) : ['value' => '0']], $this->child)->assertOk()->json('data');
        expect($r)->not->toHaveKeys(['correct', 'feedback']);
        $q = $r['question'];
        $n++;
    }
    expect($n)->toBe(12);
    $result = $this->postJson("{$this->base}/assessments/{$a['uuid']}/finish", [], $this->child)->assertOk()->json('data');
    $skills = collect($result['skills'])->keyBy('skill');
    expect($skills['adding']['percent'])->toBe(100)->and($skills['subtracting']['percent'])->toBe(0)
        ->and($result['total'])->toBe(12)->and($result['review'][0]['solution'])->not->toBeEmpty()
        ->and($result['next'][0])->toMatchArray(['skill' => 'subtracting', 'action' => 'coach', 'topic' => $this->topic->uuid])
        ->and(app(AssessmentEngine::class)->inProgress($this->kid))->toBeFalse();
});

it('draws fresh questions, never repeating within the last 3 attempts while the bank allows', function () {
    $seen = [];
    foreach (range(1, 3) as $i) {
        $a = $this->postJson("{$this->base}/topics/{$this->topic->uuid}/assessments", [], $this->child)->json('data');
        $items = AssessmentAttempt::where('uuid', $a['uuid'])->first()->items;
        expect(array_intersect($items, $seen))->toBe([]);
        $seen = [...$seen, ...$items];
        $this->postJson("{$this->base}/assessments/{$a['uuid']}/finish", [], $this->child)->assertOk()->assertJsonPath('data.right', 0);
    }
});

it('lets HQ set a per-topic blueprint and flags duplicate questions in the bank', function () {
    [$editor, $secret] = staffWith2fa('content_editor', 'ed@lumora.co.za');
    signInHq($editor, $secret);
    $this->put('/hq/content/blueprints', ['topic_id' => $this->topic->id, 'kind' => 'check', 'bands' => ['easy' => 1, 'medium' => 1, 'hard' => 1], 'minutes' => 4, 'pass_percent' => 60])->assertSessionHas('status');
    $this->put('/hq/content/blueprints', ['kind' => 'check', 'bands' => ['easy' => 1, 'medium' => 0, 'hard' => 0], 'minutes' => 4, 'pass_percent' => 60])->assertSessionHasErrors('bands.easy');
    $this->post('/hq/sign-out');
    $this->getJson("{$this->base}/topics/{$this->topic->uuid}/assessment", $this->child)->assertJsonPath('data.questions', 3)->assertJsonPath('data.minutes', 4);

    $engine = app(ContentEngine::class);
    $first = ContentItem::where('topic_id', $this->topic->id)->first();
    $first->update($engine->tags($first, $first->publishedVersion->body));
    $twin = ContentItem::create(['topic_id' => $this->topic->id, 'type' => 'practice_item', 'difficulty' => 1, 'language' => 'en', 'status' => 'checking', 'source' => 'ai']);
    $v = ContentVersion::create(['content_item_id' => $twin->id, 'number' => 1, 'created_at' => now(), 'body' => $first->publishedVersion->body + []]);
    $twin->update(['current_version_id' => $v->id] + $engine->tags($twin, $v->body));
    $problems = $engine->check($twin, $v, $this->topic->load(['grade', 'subject', 'outcomes']));
    expect($problems[0])->toContain('too close')->and(DB::table('content_checks')->where('check', 'duplicate')->value('result'))->toBe('fail');
});
