<?php

use App\Domain\Careers\CareerMatcher;
use App\Domain\Strengths\StrengthMap;
use App\Models\Career;
use App\Models\Grade;
use App\Models\LearnerProfile;
use Database\Seeders\CareerLibrarySeeder;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class, CareerLibrarySeeder::class]);
    // Publish the library as if it had been written and checked.
    foreach (Career::query()->get() as $c) {
        $c->forceFill(['status' => 'published', 'name' => ['en' => $c->title, 'zu' => $c->title.' (zu)'], 'about' => ['en' => "About {$c->title}.", 'zu' => "Mayelana no-{$c->title}."],
            'day' => ['en' => 'A day.', 'zu' => 'Usuku.'], 'skills' => ['en' => ['Skill one', 'Skill two'], 'zu' => ['Ikhono', 'Ikhono 2']],
            'checks' => ['little' => ['en' => "{$c->title}s help us.", 'zu' => 'Basisiza.'] + ($c->slug === 'general-medical-practitioner' ? ['name' => ['en' => 'Doctor', 'zu' => 'Udokotela']] : [])], 'checked_at' => now()->toDateString()])->save();
    }
    $this->parent = parentUser();
    $this->g = ['Authorization' => 'Bearer '.$this->parent->createToken('phone', ['guardian'])->plainTextToken];
    $this->kid = LearnerProfile::factory()->aged(10)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '5')->value('id'), 'first_name' => 'Thabo', 'onboarded_at' => now()]);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('kid', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
});

function builder(LearnerProfile $kid): void
{
    $map = app(StrengthMap::class);
    foreach (['a', 'b', 'c'] as $i => $ref) {
        $map->record($kid, 'making', 'interest', 0.9, 'activity', "act:{$ref}", 'You chose to build the bridge');
        $map->record($kid, 'making', 'ability', 0.8, 'activity', "act:{$ref}#2", 'You did “Put the building steps in order.”');
        $map->record($kid, 'thinking', 'ability', 0.6, 'mastery', "topic:{$i}", 'You mastered Fractions');
    }
}

it('matches a builder to making careers, but always across at least three areas, with Why this?', function () {
    builder($this->kid);
    $data = $this->getJson("{$this->base}/careers", $this->child)->assertOk()->json('data');
    expect($data['world'])->toBe('rising')->and($data['starter'])->toBeFalse()->and($data['can_save'])->toBeTrue();
    $matches = collect($data['matches']);
    expect($matches)->toHaveCount(CareerMatcher::MAX_MATCHES);
    expect($matches->first()['area'])->toBe('making');
    expect($matches->pluck('area')->unique()->count())->toBeGreaterThanOrEqual(3);
    expect($matches->where('area', 'making')->count())->toBe(CareerMatcher::MAX_PER_AREA); // never more than 3 of one kind
    $top = $matches->first()['match'];
    expect($top['level'])->toBe('strong')->and($top['percent'])->toBeNull() // no numbers for 8–13
        ->and($top['why']['areas'][0]['key'])->toBeIn(['making', 'thinking'])
        ->and($top['why']['brightest'])->toBe('Making & building')
        ->and($top['why']['notes'])->not->toBeEmpty();
});

it('gives a starter set (one per area) before there is any evidence, and teens see a percent', function () {
    $data = $this->getJson("{$this->base}/careers", $this->child)->json('data');
    expect($data['starter'])->toBeTrue()->and(collect($data['matches'])->pluck('area')->unique()->count())->toBe(6)
        ->and(collect($data['matches'])->every(fn ($m) => $m['match'] === null))->toBeTrue();

    $teen = LearnerProfile::factory()->aged(15)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '10')->value('id'), 'onboarded_at' => now()]);
    builder($teen);
    $m = $this->getJson("/api/v1/learners/{$teen->uuid}/careers", $this->g)->json('data.matches.0.match');
    expect($m['percent'])->toBeInt()->toBeGreaterThan(50);
});

it('shows ages 1–7 People who help us, never matching', function () {
    $little = LearnerProfile::factory()->aged(5)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', 'R')->value('id'), 'onboarded_at' => now(), 'home_language' => 'zu']);
    builder($little);
    $data = $this->getJson("/api/v1/learners/{$little->uuid}/careers", $this->g)->json('data');
    expect($data['matches'])->toBe([])->and($data['helpers'])->toHaveCount(14)
        ->and(collect($data['helpers'])->firstWhere('slug', 'electrician')['little'])->toBe('Basisiza.'); // isiZulu home language
    expect(collect($data['helpers'])->firstWhere('slug', 'general-medical-practitioner')['name'])->toBe('Udokotela'); // the simple word, not the job title
    $page = $this->getJson("/api/v1/learners/{$little->uuid}/careers/general-medical-practitioner?lang=en", $this->g)->json('data');
    expect($page['match'])->toBeNull()->and($page['name'])->toBe('Doctor');
    expect($this->getJson("/api/v1/learners/{$little->uuid}/helpers?lang=en", $this->g)->json('data.helpers.0.name'))->toBeString();
});

it('shows a career page with subjects, routes, sources and the match; only the learner saves', function () {
    builder($this->kid);
    $page = $this->getJson("{$this->base}/careers/civil-engineer?lang=en", $this->child)->assertOk()->json('data');
    expect(collect($page['subjects'])->where('need', 'required')->pluck('name')->all())->toContain('Mathematics')
        ->and(collect($page['paths'])->pluck('route')->all())->toBe(['university'])
        ->and($page['ofo_code'])->toBe('214201')->and($page['sources'][0]['label'])->toContain('2024')
        ->and($page['match']['why']['areas'][0]['key'])->toBe('making')->and($page['video'])->toBeNull();

    $this->postJson("{$this->base}/careers/civil-engineer/save", [], $this->child)->assertOk();
    $this->postJson("{$this->base}/careers/civil-engineer/save", [], $this->child)->assertOk(); // idempotent
    $this->postJson("{$this->base}/careers/electrician/save", [], $this->g)->assertForbidden(); // the parent looks, the child chooses
    $parentView = $this->getJson("{$this->base}/careers", $this->g)->json('data');
    expect($parentView['can_save'])->toBeFalse()->and(collect($parentView['saved'])->pluck('slug')->all())->toBe(['civil-engineer']);
    $this->deleteJson("{$this->base}/careers/civil-engineer/save", [], $this->child)->assertOk();
    expect(DB::table('saved_careers')->count())->toBe(0);
});

it('lets every career be browsed and searched, but hides withdrawn ones and other families', function () {
    expect(count($this->getJson("{$this->base}/careers?all=1", $this->child)->json('data.careers')))->toBe(Career::query()->count());
    expect(collect($this->getJson("{$this->base}/careers?all=1&q=electri", $this->child)->json('data.careers'))->pluck('slug')->all())->toContain('electrician');
    $nature = collect($this->getJson("{$this->base}/careers?all=1&area=nature", $this->child)->json('data.careers'))->pluck('slug');
    expect($nature)->toContain('veterinarian')->not->toContain('electrician');

    Career::query()->where('slug', 'plumber')->update(['status' => 'withdrawn']);
    $this->getJson("{$this->base}/careers/plumber", $this->child)->assertNotFound();
    $this->postJson("{$this->base}/careers/plumber/save", [], $this->child)->assertNotFound();

    $other = parentUser(['email' => 'other@example.co.za', 'phone' => '+27820000001']);
    $this->getJson("{$this->base}/careers", ['Authorization' => 'Bearer '.$other->createToken('p', ['guardian'])->plainTextToken])->assertForbidden();
});
