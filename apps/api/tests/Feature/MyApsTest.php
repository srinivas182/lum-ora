<?php

use App\Domain\Universities\UniversityData;
use App\Models\Grade;
use App\Models\Institution;
use App\Models\LearnerProfile;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class]);
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(16)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '11')->value('id'), 'onboarded_at' => now()]);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('kid', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
    $staff = User::factory()->create();
    $data = app(UniversityData::class);
    $wits = Institution::query()->where('slug', 'wits')->sole();
    $uct = Institution::query()->where('slug', 'uct')->sole();
    $uct->forceFill(['aps_rules' => ['subjects' => 6, 'life_orientation' => 'exclude', 'scale' => 'percent', 'notes' => 'FPS'], 'aps_rules_verified_at' => now()])->save();
    $base = ['faculty' => null, 'nqf_level' => 8, 'aps_maths_lit' => null, 'duration_years' => 4, 'source_url' => 'https://example.ac.za', 'requirements_year' => 2027, 'notes' => null, 'careers' => []];
    foreach ([
        [$wits, 'BSc Civil Engineering', 'degree', 42, [['subject' => 'MATH', 'min_level' => 6], ['subject' => 'PHYS_SCI', 'min_level' => 6]]],
        [$wits, 'BA General', 'degree', 34, [['subject' => 'EN_HL', 'min_level' => 5, 'alt_group' => 'A'], ['subject' => 'EN_FAL', 'min_level' => 5, 'alt_group' => 'A']]],
        [$uct, 'BSc Computer Science', 'degree', 400, [['subject' => 'MATH', 'min_level' => 6]]],
    ] as [$inst, $name, $q, $aps, $req]) {
        $data->verify($data->saveProgramme(null, ['institution_id' => $inst->id, 'name' => $name, 'qualification' => $q, 'min_aps' => $aps, 'requirements' => $req] + $base, $staff), $staff);
    }
    // A draft is never used.
    $data->saveProgramme(null, ['institution_id' => $wits->id, 'name' => 'Draft programme', 'qualification' => 'degree', 'min_aps' => 10, 'requirements' => []] + $base, $staff);
});

it('shows APS per university now and aiming for, and programmes within reach with gaps', function () {
    $marks = [['subject' => 'EN_HL', 'current' => 72, 'target' => 75], ['subject' => 'ZU_FAL', 'current' => 81], ['subject' => 'MATH', 'current' => 64, 'target' => 72],
        ['subject' => 'PHYS_SCI', 'current' => 58, 'target' => 70], ['subject' => 'LIFE_SCI', 'current' => 91], ['subject' => 'GEOGRAPHY', 'current' => 45], ['subject' => 'LO', 'current' => 85]];
    $r = $this->putJson("{$this->base}/aps/marks", ['marks' => $marks], $this->child)->assertOk()->json('data');
    $wits = collect($r['universities'])->firstWhere('slug', 'wits');
    $uct = collect($r['universities'])->firstWhere('slug', 'uct');
    expect($r['universities'])->toHaveCount(26)->and($wits['aps'])->toBe(32)->and($wits['aps_target'])->toBe(35)->and($wits['rules_checked'])->toBeNull()
        ->and($uct['scale'])->toBe('percent')->and($uct['aps'])->toBe(411)->and($uct['rules_checked'])->not->toBeNull();
    $p = collect($r['programmes'])->keyBy('name');
    expect($p)->toHaveCount(3)->and($p->has('Draft programme'))->toBeFalse();
    expect($p['BA General']['now']['status'])->toBe('close') // APS 32 vs 34, English 6 ✓
        ->and($p['BSc Computer Science']['now']['status'])->toBe('close') // FPS 411 ✓, Maths 5 vs 6
        ->and($p['BSc Computer Science']['now']['missing'][0])->toMatchArray(['need' => 6, 'have' => 5])
        ->and($p['BSc Computer Science']['target']['status'])->toBe('meets')
        ->and($p['BSc Civil Engineering']['now']['status'])->toBe('not_yet')
        ->and($p['BSc Civil Engineering']['now']['aps_short'])->toBe(10);
    expect($r['programmes'][0]['now']['status'])->not->toBe('not_yet');

    // Marks are kept, and a parent sees them too.
    $g = ['Authorization' => 'Bearer '.$this->parent->createToken('app', ['guardian'])->plainTextToken];
    expect($this->getJson("{$this->base}/aps", $g)->assertOk()->json('data.marks'))->toHaveCount(7);
});

it('starts from the learner’s subjects and validates marks', function () {
    expect($this->getJson("{$this->base}/aps", $this->child)->assertOk()->json('data.programmes'))->toBe([]);
    $this->putJson("{$this->base}/aps/marks", ['marks' => [['subject' => 'MATH', 'current' => 120]]], $this->child)->assertUnprocessable();
    $this->putJson("{$this->base}/aps/marks", ['marks' => [['subject' => 'NOPE', 'current' => 50]]], $this->child)->assertUnprocessable();
    $this->putJson("{$this->base}/aps/marks", ['marks' => [['subject' => 'MATH', 'current' => 50], ['subject' => 'MATH', 'current' => 60]]], $this->child)->assertUnprocessable();
});

it('is not for 1–7 year olds or strangers', function () {
    $little = LearnerProfile::factory()->aged(6)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', 'R')->value('id'), 'onboarded_at' => now()]);
    $h = ['Authorization' => 'Bearer '.$this->parent->createToken('k2', ['learner:'.$little->uuid])->plainTextToken];
    $this->getJson("/api/v1/learners/{$little->uuid}/aps", $h)->assertNotFound();
    $stranger = parentUser(['email' => 'x@example.co.za', 'phone' => '+27820000001']);
    $this->getJson("{$this->base}/aps", ['Authorization' => 'Bearer '.$stranger->createToken('g', ['guardian'])->plainTextToken])->assertForbidden();
});
