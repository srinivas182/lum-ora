<?php

use App\Domain\Badges\Badges;
use App\Models\Challenge;
use App\Models\Grade;
use App\Models\LearnerProfile;
use Database\Seeders\AvatarItemSeeder;
use Database\Seeders\BadgeSeeder;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;
use Database\Seeders\WorkbenchSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class, WorkbenchSeeder::class, AvatarItemSeeder::class]);
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(12)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '7')->value('id'), 'onboarded_at' => now()]);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('kid', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->guardian = ['Authorization' => 'Bearer '.$this->parent->createToken('app', ['guardian'])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
    $this->pass = function (string $title): array {
        $c = Challenge::query()->where('title->en', $title)->sole();
        $id = $this->postJson("{$this->base}/challenges/{$c->uuid}/attempts", [], $this->child)->assertCreated()->json('data.uuid');

        return $this->postJson("{$this->base}/challenge-attempts/{$id}/test", ['design' => $c->solution], $this->child)->assertOk()->json('data');
    };
});

it('seeds bilingual badges with rules and avatar items', function () {
    $b = DB::table('badges')->where('key', 'first_challenge')->first();
    expect(json_decode($b->title, true))->toBe(['en' => 'First build', 'zu' => 'Ukwakha kokuqala'])
        ->and(json_decode($b->rule, true))->toEqual(['event' => 'challenge_passed', 'count' => 1])->and($b->avatar_item_key)->toBe('sunnies');
    expect(DB::table('badges')->count())->toBe(11);
});

it('celebrates a first Workbench pass once, with the avatar item it unlocks', function () {
    $r = ($this->pass)('Cross the stream');
    expect($r['passed'])->toBeTrue()->and(collect($r['celebrate'])->pluck('key')->all())->toBe(['first_challenge'])
        ->and($r['celebrate'][0]['item'])->toBe(['key' => 'sunnies', 'name' => 'Sunglasses'])
        ->and($r['celebrate'][0]['title']['zu'])->toBe('Ukwakha kokuqala');
    expect(DB::table('learner_avatar_items')->join('avatar_items', 'avatar_items.id', '=', 'avatar_item_id')->where('learner_profile_id', $this->kid->id)->pluck('avatar_items.key')->all())->toContain('sunnies');
    expect(DB::table('notifications')->where('learner_profile_id', $this->kid->id)->where('type', 'new_badge')->count())->toBeGreaterThanOrEqual(1);

    // Passing the same challenge again celebrates nothing new.
    expect(($this->pass)('Cross the stream')['celebrate'])->toBe([]);

    // The learner sees it until it is marked seen; a parent never uses up the moment.
    $unseen = $this->getJson("{$this->base}/celebrations", $this->child)->json('data');
    expect(collect($unseen)->pluck('key')->all())->toBe(['first_challenge'])->and($unseen[0]['item']['key'])->toBe('sunnies');
    expect($this->getJson("{$this->base}/celebrations", $this->guardian)->assertOk()->json('data'))->toBe([]);
    $this->postJson("{$this->base}/badges/seen", [], $this->child)->assertOk();
    expect($this->getJson("{$this->base}/celebrations", $this->child)->json('data'))->toBe([]);
});

it('counts labs, makes, levels, skills and skills tried from real passes', function () {
    ($this->pass)('Cross the stream');
    ($this->pass)('Beam bridge across the river');
    $r = ($this->pass)('Bridge on a budget');
    expect(collect($r['celebrate'])->pluck('key')->all())->toBe(['three_challenges', 'level_complete']);
    $r = ($this->pass)('What makes a swing slower?');
    expect(collect($r['celebrate'])->pluck('key')->all())->toBe(['first_lab']);
    $counts = app(Badges::class)->workbenchCounts($this->kid);
    expect($counts)->toMatchArray(['challenge_passed' => 4, 'lab_passed' => 1, 'make_passed' => 0, 'level_complete' => 1, 'skill_complete' => 0, 'skills_tried' => 2]);
});

it('builds the portfolio for the learner and the family, with lab results', function () {
    ($this->pass)('Cross the stream');
    ($this->pass)('What makes a swing slower?');
    $p = $this->getJson("{$this->base}/portfolio", $this->child)->assertOk()->json('data');
    expect($p['projects'])->toHaveCount(2)->and($p['milestones']['challenges'])->toBe(2)->and($p['milestones']['labs'])->toBe(1);
    $lab = collect($p['projects'])->firstWhere('engine', 'lab');
    expect($lab['lab']['model'])->toBe('pendulum')->and($lab['lab']['results'])->not->toBeEmpty()->and($lab['lab']['answer']['en'])->not->toBeEmpty();
    $build = collect($p['projects'])->firstWhere('engine', 'build');
    expect($build['build']['scene'])->not->toBeNull()->and($build['build']['design'])->not->toBeEmpty();
    expect(collect($p['badges'])->pluck('key')->all())->toContain('first_challenge', 'first_lab')
        ->and(collect($p['still_to_earn'])->pluck('key')->all())->toContain('first_make')
        ->and(collect($p['avatar_items'])->pluck('key')->all())->toContain('sunnies');
    $this->getJson("{$this->base}/portfolio", $this->guardian)->assertOk()->assertJsonPath('data.milestones.challenges', 2);

    $stranger = ['Authorization' => 'Bearer '.parentUser(['email' => 'other@example.co.za', 'phone' => '+27829999999'])->createToken('app', ['guardian'])->plainTextToken];
    $this->getJson("{$this->base}/portfolio", $stranger)->assertForbidden();
});

it('lets HQ edit badge wording, rule and item, and add a badge', function () {
    [$editor, $secret] = staffWith2fa('content_editor', 'editor@lumora.co.za');
    signInHq($editor, $secret);
    $this->get('/hq/badges')->assertOk()->assertInertia(fn ($page) => $page->component('hq/Badges')->has('badges', 11));
    $id = DB::table('badges')->where('key', 'first_challenge')->value('id');
    $this->put("/hq/badges/{$id}", ['icon' => '🔧', 'title' => ['en' => 'First fix', 'zu' => ''], 'about' => ['en' => 'Passed a challenge.', 'zu' => ''], 'rule' => ['event' => 'challenge_passed', 'count' => 2], 'avatar_item_key' => 'trophy', 'sort' => 10, 'active' => true])->assertSessionHasNoErrors();
    $b = DB::table('badges')->find($id);
    expect(json_decode($b->title, true))->toBe(['en' => 'First fix', 'zu' => 'First fix'])->and($b->source)->toBe('hq')->and($b->avatar_item_key)->toBe('trophy');

    // Learning-engine badges keep their rule.
    $fixed = DB::table('badges')->where('key', 'first_session')->value('id');
    $this->put("/hq/badges/{$fixed}", ['icon' => '👣', 'title' => ['en' => 'First steps'], 'about' => ['en' => 'Finished a session.'], 'rule' => ['event' => 'lab_passed', 'count' => 9], 'sort' => 1, 'active' => true])->assertSessionHasNoErrors();
    expect(json_decode(DB::table('badges')->find($fixed)->rule, true)['event'])->toBe('session_done');

    $this->post('/hq/badges', ['key' => 'ten_challenges', 'icon' => '🏗️', 'title' => ['en' => 'Ten builds'], 'about' => ['en' => 'Passed ten challenges.'], 'rule' => ['event' => 'challenge_passed', 'count' => 10], 'sort' => 20, 'active' => true])->assertSessionHasNoErrors();
    $this->post('/hq/badges', ['key' => 'bad', 'icon' => 'x', 'title' => ['en' => 'X'], 'about' => ['en' => 'X'], 'rule' => ['event' => 'points', 'count' => 1], 'sort' => 1, 'active' => true])->assertSessionHasErrors(['rule.event']);
    expect(DB::table('badges')->where('key', 'ten_challenges')->exists())->toBeTrue();
    // A re-seed never overwrites HQ's wording.
    (new BadgeSeeder)->run();
    expect(json_decode(DB::table('badges')->find($id)->title, true)['en'])->toBe('First fix');
});
