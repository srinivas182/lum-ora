<?php

use App\Models\Career;
use App\Models\Grade;
use App\Models\LearnerProfile;
use Database\Seeders\AvatarItemSeeder;
use Database\Seeders\CareerLibrarySeeder;
use Database\Seeders\CareerSimulationSeeder;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class, CareerLibrarySeeder::class, AvatarItemSeeder::class]);
    Career::query()->update(['status' => 'published']);
    (new CareerSimulationSeeder)->run();
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(14)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '9')->value('id'), 'onboarded_at' => now()]);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('kid', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
});

it('lists maths choices, electives and the learner’s saved careers first', function () {
    $this->postJson("{$this->base}/careers/registered-nurse-community-health/save", [], $this->child)->assertOk();
    $o = $this->getJson("{$this->base}/subject-guide", $this->child)->assertOk()->json('data');
    expect(collect($o['maths'])->pluck('code')->all())->toBe(['MATH', 'MATH_LIT', 'TECH_MATH'])
        ->and(collect($o['electives'])->pluck('code'))->toContain('PHYS_SCI', 'LIFE_SCI', 'IT')
        ->and($o['careers'][0])->toMatchArray(['slug' => 'registered-nurse-community-health', 'why' => 'saved']);
});

it('shows which careers each combination keeps open, with plain warnings', function () {
    $careers = ['civil-engineer', 'registered-nurse-community-health', 'software-developer'];
    $r = $this->postJson("{$this->base}/subject-guide/compare", ['careers' => $careers, 'combos' => [
        ['maths' => 'MATH', 'electives' => ['PHYS_SCI', 'LIFE_SCI', 'GEOGRAPHY']],
        ['maths' => 'MATH_LIT', 'electives' => ['TOURISM', 'BUSINESS', 'LIFE_SCI']],
        ['maths' => 'TECH_MATH', 'electives' => ['TECH_SCI', 'CIVIL_TECH', 'EGD']],
    ]], $this->child)->assertOk()->json('data.combos');
    $by = fn (array $combo) => collect($combo['careers'])->keyBy('slug');
    expect($r[0]['open'])->toBe(3)->and($r[0]['warnings'])->toBe([]);
    expect($by($r[1])['civil-engineer']['status'])->toBe('closed')->and($by($r[1])['civil-engineer']['missing'])->toContain('Mathematics', 'Physical Sciences')
        ->and($by($r[1])['registered-nurse-community-health']['status'])->toBe('open')->and($r[1]['warnings'])->toBe(['maths_lit']);
    expect($by($r[2])['civil-engineer']['status'])->toBe('closed') // Physical Sciences still required
        ->and($by($r[2])['software-developer']['status'])->toBe('partly')->and($r[2]['warnings'])->toBe(['tech_maths']);
    expect($by($r[0])['civil-engineer']['helpful'])->toBe([]);

    $this->postJson("{$this->base}/subject-guide/compare", ['careers' => $careers, 'combos' => [['maths' => 'MATH', 'electives' => ['PHYS_SCI', 'PHYS_SCI', 'IT']]]], $this->child)->assertUnprocessable();
    $this->postJson("{$this->base}/subject-guide/compare", ['careers' => $careers, 'combos' => [['maths' => 'MATH', 'electives' => ['PHYS_SCI']]]], $this->child)->assertUnprocessable();
});

it('ships all three launch simulations with their outfits', function () {
    $list = $this->getJson("{$this->base}/simulations", $this->child)->assertOk()->json('data.simulations');
    expect(collect($list)->pluck('key')->all())->toBe(['civil-engineer-footbridge', 'nurse-community-clinic', 'software-developer-booking-app']);
    expect($this->getJson("{$this->base}/careers/software-developer", $this->child)->json('data.simulation.key'))->toBe('software-developer-booking-app');
    $run = $this->postJson("{$this->base}/simulations/software-developer-booking-app/runs", [], $this->child)->assertCreated()->json('data.uuid');
    $earned = $this->postJson("{$this->base}/simulation-runs/{$run}/finish", ['reflection' => 'A taxi app for my town.'], $this->child)->assertOk()->json('data.earned');
    expect(collect($earned)->pluck('key')->all())->toBe(['laptop']);
    expect(DB::table('avatar_items')->where('key', 'laptop')->value('milestone'))->toBe('career_explored');
});
