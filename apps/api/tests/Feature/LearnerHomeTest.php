<?php

use App\Domain\Curriculum\CurriculumBuilder;
use App\Domain\Curriculum\LearnerSubjects;
use App\Domain\Plan\PlanGenerator;
use App\Models\ContentItem;
use App\Models\ContentVersion;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Subject;
use App\Models\Topic;
use Database\Seeders\AvatarItemSeeder;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Support\Facades\Date;

function homeBank(Topic $topic): void
{
    foreach (range(1, 5) as $d) {
        foreach (range(1, 6) as $n) {
            $skill = $n % 2 === 0 ? 'carrying' : 'place value';
            $item = ContentItem::create(['topic_id' => $topic->id, 'type' => 'practice_item', 'difficulty' => $d, 'language' => 'en', 'status' => 'published', 'source' => 'ai', 'skills' => [$skill]]);
            $v = ContentVersion::create(['content_item_id' => $item->id, 'number' => 1, 'created_at' => now(), 'body' => ['stem' => "{$n} add {$d} (t{$topic->id} d{$d} n{$n})", 'interaction' => 'numeric', 'answer' => (string) ($n + $d), 'solution' => ['Add.'], 'skills' => [$skill]]]);
            $item->update(['current_version_id' => $v->id, 'published_version_id' => $v->id]);
        }
    }
}

beforeEach(function () {
    seedRoles();
    enableMessaging();
    $this->seed([CurriculumSeeder::class, PlanSeeder::class, AvatarItemSeeder::class]);
    Date::setTestNow('2027-02-01 08:00:00');
    $b = app(CurriculumBuilder::class);
    $grade = Grade::where('code', '6')->first();
    $b->save($grade, Subject::where('code', 'MATH')->first(), $b->draftFromCsv("term,title\n1,Whole numbers\n1,Patterns\n2,Fractions\n3,Time\n4,Data"), 'csv', null, null);
    $this->topic = Topic::active()->where('title', 'Whole numbers')->first();
    homeBank($this->topic);
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(11)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => $grade->id]);
    app(LearnerSubjects::class)->choose($this->kid, ['EN_HL', 'ZU_FAL'], $this->parent, true);
    app(PlanGenerator::class)->generate($this->kid, 'onboarding');
    $this->h = ['Authorization' => 'Bearer '.$this->parent->createToken('device', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
});

it('gives the whole home in one small call', function () {
    $res = $this->getJson("{$this->base}/home", $this->h)->assertOk();
    expect($res->json('data.available'))->toBeTrue()
        ->and($res->json('data.daily_target'))->toBe(3)
        ->and(count($res->json('data.today')))->toBeLessThanOrEqual(3)
        ->and($res->json('data.today.0.title'))->toBe('Whole numbers')
        ->and($res->json('data.today.0.ready'))->toBeTrue()
        ->and($res->json('data.continue'))->toBeNull()
        ->and(collect($res->json('data.trail'))->pluck('title'))->toContain('Patterns')
        ->and(strlen((string) $res->getContent()))->toBeLessThan(15000);
});

it('lets the parent set the daily target, not the child session', function () {
    $this->putJson("{$this->base}/home", ['daily_target' => 1], $this->h)->assertForbidden();
    $g = ['Authorization' => 'Bearer '.$this->parent->createToken('phone', ['guardian'])->plainTextToken];
    $this->putJson("{$this->base}/home", ['daily_target' => 1], $g)->assertOk()->assertJsonPath('data.daily_target', 1);
    expect($this->getJson("{$this->base}/home", $this->h)->json('data.today'))->toHaveCount(1);
    $this->putJson("{$this->base}/home", ['daily_target' => 9], $g)->assertUnprocessable();
    $this->putJson("{$this->base}/home", ['daily_target' => null], $g)->assertOk()->assertJsonPath('data.daily_target', 3);
});

it('shows where to continue and the weak skill, which opens a focused session', function () {
    $s = $this->postJson("{$this->base}/topics/{$this->topic->uuid}/coach", [], $this->h)->assertCreated()->json('data');
    $q = $s['question'];
    for ($i = 0; $i < 5 && $q; $i++) {
        $q = $this->postJson("{$this->base}/coach/{$s['uuid']}/answers", ['item' => $q['uuid'], 'response' => ['value' => '0']], $this->h)->json('data.question');
    }
    $home = $this->getJson("{$this->base}/home", $this->h)->json('data');
    expect($home['continue']['kind'])->toBe('coach')
        ->and($home['continue']['uuid'])->toBe($s['uuid'])
        ->and($home['continue']['answered'])->toBeGreaterThanOrEqual(5)
        ->and($home['weak'][0]['title'])->toBe('Whole numbers')
        ->and($home['weak'][0]['skill'])->toBeIn(['carrying', 'place value'])
        ->and($home['learning_week']['days'])->toBe(['2027-02-01']); // five answers make a learning day

    $this->postJson("{$this->base}/coach/{$s['uuid']}/finish", [], $this->h);
    $skill = $home['weak'][0]['skill'];
    $f = $this->postJson("{$this->base}/topics/{$this->topic->uuid}/coach", ['focus' => $skill], $this->h)->assertCreated()->json('data');
    $first = ContentItem::where('uuid', $f['question']['uuid'])->first();
    expect($first->skills)->toContain($skill);
});

it('hides other families\' homes', function () {
    $other = parentUser(['phone' => '+27820000777']);
    $this->getJson("{$this->base}/home", ['Authorization' => 'Bearer '.$other->createToken('device')->plainTextToken])->assertForbidden();
});
