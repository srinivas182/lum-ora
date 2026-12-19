<?php

use App\Domain\Curriculum\CurriculumBuilder;
use App\Domain\Strengths\StrengthMap;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Subject;
use App\Models\Topic;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class]);
    $this->parent = parentUser();
    $this->g = ['Authorization' => 'Bearer '.$this->parent->createToken('phone', ['guardian'])->plainTextToken];
    $this->kid = LearnerProfile::factory()->aged(10)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '5')->value('id'), 'first_name' => 'Thabo']);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('device', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->map = app(StrengthMap::class);
    $this->area = fn (LearnerProfile $l, string $key): array => collect($this->map->forLearner($l)['areas'])->firstWhere('key', $key);
});

it('never shows a confident result from one activity, and grows confidence with independent evidence', function () {
    $this->map->record($this->kid, 'making', 'interest', 1, 'activity', 'act:1#1', 'You chose to build the bridge');
    $this->map->record($this->kid, 'making', 'interest', 1, 'activity', 'act:1#2', 'You chose to fix the bike');
    $this->map->record($this->kid, 'making', 'interest', 1, 'activity', 'act:1#3', 'You chose the toolbox');
    $making = ($this->area)($this->kid, 'making');
    expect($making['confidence'])->toBe('low')->and($making['glow'])->toBe(3)
        ->and($making['says'])->toBe('Something is starting here. Let’s find out more.')
        ->and($making['interest'])->toBeNull(); // no numbers under 14 (S7-3)

    $this->map->record($this->kid, 'making', 'interest', 1, 'activity', 'act:2#1', 'You chose to build a robot');
    expect(($this->area)($this->kid, 'making')['confidence'])->toBe('medium');

    foreach (range(1, 4) as $i) {
        $this->map->record($this->kid, 'making', 'ability', 1, 'mastery', "topic:{$i}", "You mastered topic {$i}");
    }
    $making = ($this->area)($this->kid, 'making');
    expect($making['confidence'])->toBe('high')->and($making['says'])->toBe('You really shine at Making & building!')
        ->and(collect($making['why'])->pluck('note'))->toContain('You mastered topic 4')
        ->and(($this->area)($this->kid, 'nature')['says'])->toBe('Let’s find out more.');
});

it('fades old evidence with the half-life and shows numbers only from 14', function () {
    $teen = LearnerProfile::factory()->aged(15)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '10')->value('id')]);
    $this->map->record($teen, 'thinking', 'ability', 1, 'activity', 'a', 'Old puzzle', 1.0, now()->subMonths(24));
    $this->map->record($teen, 'thinking', 'ability', -1, 'activity', 'b', 'New puzzle');
    // weights 1 × 0.25 and 1: (0.25 − 1) / 1.25 = −0.6
    expect(($this->area)($teen, 'thinking')['ability'])->toBe(-0.6)->and($this->map->forLearner($teen)['numbers'])->toBeTrue();
});

it('turns mastered and confident topics into ability evidence for the subject’s areas', function () {
    $b = app(CurriculumBuilder::class);
    $b->save(Grade::where('code', '6')->first(), Subject::where('code', 'MATH')->first(), $b->draftFromCsv("term,title\n1,Whole numbers"), 'csv', null, null);
    $topic = Topic::query()->where('title', 'Whole numbers')->firstOrFail(); // Mathematics → Thinking & solving (weight 1)
    $this->map->fromMastery($this->kid, $topic, 'practising');
    expect(DB::table('strength_evidence')->count())->toBe(0);
    $this->map->fromMastery($this->kid, $topic, 'confident');
    $this->map->fromMastery($this->kid, $topic, 'mastered'); // replaces, doesn't double count
    $row = DB::table('strength_evidence')->where('source', 'mastery')->sole();
    expect((float) $row->value)->toBe(1.0)->and($row->note)->toBe("You mastered {$topic->title}")
        ->and((float) $row->weight)->toBe(0.6);
});

it('serves the map to the child and the parent, and only the parent can reset it', function () {
    $this->map->record($this->kid, 'creating', 'interest', 1, 'activity', 'x', 'You chose to draw');
    $this->getJson("/api/v1/learners/{$this->kid->uuid}/strength-map", $this->child)->assertOk()
        ->assertJsonPath('data.numbers', false)->assertJsonPath('data.can_reset', false)->assertJsonCount(6, 'data.areas');
    $this->getJson("/api/v1/learners/{$this->kid->uuid}/strength-map?lang=zu", $this->g)->assertOk()
        ->assertJsonPath('data.areas.2.name', 'Ukudala nokuveza')->assertJsonPath('data.can_reset', true);
    $other = parentUser(['email' => 'other@example.co.za', 'phone' => '+27821112222']);
    $this->getJson("/api/v1/learners/{$this->kid->uuid}/strength-map", ['Authorization' => 'Bearer '.$other->createToken('phone', ['guardian'])->plainTextToken])->assertForbidden();

    $this->deleteJson("/api/v1/learners/{$this->kid->uuid}/strength-map", [], $this->child)->assertForbidden();
    $this->deleteJson("/api/v1/learners/{$this->kid->uuid}/strength-map", [], $this->g)->assertOk();
    expect(DB::table('strength_evidence')->count())->toBe(0);
});

it('saves monthly snapshots for how the map changed', function () {
    Date::setTestNow('2027-02-15 10:00:00');
    $this->map->record($this->kid, 'nature', 'interest', 1, 'activity', 'x', 'You chose the frogs');
    Date::setTestNow('2027-03-01 03:00:00');
    $this->artisan('strengths:snapshot')->assertSuccessful();
    expect($this->map->history($this->kid))->toEqual([['month' => '2027-02', 'areas' => ['thinking' => ['glow' => 0, 'confidence' => 'low'], 'making' => ['glow' => 0, 'confidence' => 'low'], 'creating' => ['glow' => 0, 'confidence' => 'low'], 'people' => ['glow' => 0, 'confidence' => 'low'], 'nature' => ['glow' => 3, 'confidence' => 'low'], 'leading' => ['glow' => 0, 'confidence' => 'low']]]]);
});

it('lets HQ content editors set the wording and subject map; reviewers only look', function () {
    [$editor, $secret] = staffWith2fa('content_editor', 'editor@lumora.co.za');
    signInHq($editor, $secret);
    $this->get('/hq/strengths')->assertOk();
    $area = DB::table('strength_areas')->where('key', 'people')->value('id');
    $text = ['en' => 'People & helping', 'zu' => 'Abantu nokusiza'];
    $this->put("/hq/strengths/areas/{$area}", ['name' => $text, 'description' => $text, 'explore' => $text, 'icon' => '🤝', 'colour' => '#2BB673', 'active' => true])->assertRedirect();
    expect(json_decode((string) DB::table('strength_areas')->where('id', $area)->value('name'), true))->toBe($text);

    $music = Subject::where('code', 'MUSIC')->firstOrFail();
    $creating = DB::table('strength_areas')->where('key', 'creating')->value('id');
    $this->put("/hq/strengths/subjects/{$music->id}", ['weights' => [$creating => 0.5, $area => 0.3, 999 => 1]])->assertRedirect();
    expect(DB::table('subject_strength_areas')->where('subject_id', $music->id)->pluck('weight', 'strength_area_id')->map(fn ($w) => (float) $w)->all())->toEqual([$creating => 0.5, $area => 0.3]);

    $this->post('/hq/sign-out');
    [$reviewer, $s2] = staffWith2fa('content_reviewer', 'reviewer@lumora.co.za');
    signInHq($reviewer, $s2);
    $this->get('/hq/strengths')->assertOk();
    $this->put("/hq/strengths/subjects/{$music->id}", ['weights' => []])->assertForbidden();
});
