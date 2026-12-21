<?php

use App\Domain\Universities\UniversityData;
use App\Models\Career;
use App\Models\Grade;
use App\Models\Institution;
use App\Models\LearnerProfile;
use App\Models\Programme;
use Database\Seeders\CareerLibrarySeeder;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class, CareerLibrarySeeder::class]);
    Career::query()->where('slug', 'civil-engineer')->update(['status' => 'published']);
    [$this->editor, $secret] = staffWith2fa('content_editor', 'editor@lumora.co.za');
    $this->secret = $secret;
    $this->wits = Institution::query()->where('slug', 'wits')->sole();
    $this->wits->forceFill(['short_name' => 'Wits'])->save();
    $this->programme = [
        'institution_id' => $this->wits->id, 'name' => 'BSc (Engineering) Civil Engineering', 'faculty' => 'Engineering and the Built Environment', 'qualification' => 'degree',
        'nqf_level' => 8, 'min_aps' => 42, 'aps_maths_lit' => null, 'duration_years' => 4, 'source_url' => 'https://www.wits.ac.za/ebe/', 'requirements_year' => 2027, 'notes' => null,
        'requirements' => [['subject' => 'MATH', 'min_level' => 5, 'alt_group' => null], ['subject' => 'PHYS_SCI', 'min_level' => 5, 'alt_group' => null], ['subject' => 'EN_HL', 'min_level' => 5, 'alt_group' => 'A'], ['subject' => 'EN_FAL', 'min_level' => 5, 'alt_group' => 'A']],
        'careers' => ['civil-engineer'],
    ];
});

it('seeds the 26 public universities with a default APS rule and no programmes', function () {
    expect(Institution::query()->count())->toBe(26)
        ->and(Institution::query()->where('type', 'university_of_technology')->count())->toBe(6)
        ->and($this->wits->aps_rules['subjects'])->toBe(6)->and($this->wits->aps_rules_verified_at)->toBeNull()
        ->and(Programme::query()->count())->toBe(0);
});

it('lets HQ add a programme as a draft, verify it by name, and shows it on the career page', function () {
    signInHq($this->editor, $this->secret);
    $this->get('/hq/universities?u=wits')->assertOk()->assertInertia(fn ($p) => $p->component('hq/Universities')->where('current', 'wits')->has('institutions', 26));
    $this->post('/hq/programmes', $this->programme)->assertRedirect();
    $p = Programme::query()->sole();
    expect($p->status)->toBe('draft')->and($p->verified_at)->toBeNull();

    $parent = parentUser();
    $kid = LearnerProfile::factory()->aged(15)->create(['guardian_user_id' => $parent->id, 'grade_id' => Grade::where('code', '10')->value('id'), 'onboarded_at' => now()]);
    $child = ['Authorization' => 'Bearer '.$parent->createToken('kid', ['learner:'.$kid->uuid])->plainTextToken];
    $asKid = function () {
        app('auth')->forgetGuards();
        $this->flushSession();
    };
    $asHq = function () {
        app('auth')->forgetGuards();
        app('auth')->shouldUse('web');
        $this->actingAs($this->editor->fresh(), 'web')->withSession(['hq_2fa_passed' => true, 'hq.two_factor' => true]);
    };
    $asKid();
    expect($this->getJson("/api/v1/learners/{$kid->uuid}/careers/civil-engineer", $child)->assertOk()->json('data.where_to_study'))->toBe([]);

    $asHq();
    $this->put("/hq/programmes/{$p->id}/verify", ['action' => 'verify'])->assertRedirect();
    $p->refresh();
    expect($p->status)->toBe('published')->and($p->verified_by_user_id)->toBe($this->editor->id);

    $asKid();
    $study = $this->getJson("/api/v1/learners/{$kid->uuid}/careers/civil-engineer", $child)->assertOk()->json('data.where_to_study');
    expect($study)->toHaveCount(1)->and($study[0]['institution']['short_name'])->toBe('Wits')->and($study[0]['min_aps'])->toBe(42)->and($study[0]['stale'])->toBeFalse()
        ->and(collect($study[0]['requirements'])->map(fn ($g) => collect($g)->pluck('code')->all())->all())->toContain(['EN_HL', 'EN_FAL'])->toContain(['MATH']);

    // Changing a fact sends it back to draft: learners never see unchecked data.
    $asHq();
    $this->put("/hq/programmes/{$p->id}", ['min_aps' => 44] + $this->programme)->assertRedirect();
    expect($p->refresh()->status)->toBe('draft')->and($p->verified_at)->toBeNull();
    // Saving without a change keeps it as it is.
    $this->put("/hq/programmes/{$p->id}/verify", ['action' => 'verify']);
    $this->put("/hq/programmes/{$p->id}", ['min_aps' => 44] + $this->programme);
    expect($p->refresh()->status)->toBe('published');
    expect(DB::table('activity_log')->where('log_name', 'universities')->where('event', 'programme_verified')->count())->toBe(2);
});

it('marks programmes not checked for 12 months as stale', function () {
    $p = Programme::query()->forceCreate(['institution_id' => $this->wits->id, 'name' => 'BSc Civil', 'qualification' => 'degree', 'min_aps' => 40, 'source_url' => 'https://www.wits.ac.za', 'requirements_year' => 2026, 'status' => 'published', 'verified_at' => now()->subMonths(13)]);
    $p->careers()->attach(Career::query()->where('slug', 'civil-engineer')->value('id'));
    $study = app(UniversityData::class)->whereToStudy(Career::query()->where('slug', 'civil-engineer')->sole());
    expect($study[0]['stale'])->toBeTrue();
});

it('imports programmes from CSV as drafts, with one-of groups and clear errors', function () {
    signInHq($this->editor, $this->secret);
    $csv = "institution,name,faculty,qualification,nqf_level,min_aps,aps_maths_lit,duration_years,source_url,requirements_year,requirements,careers\n"
        ."Wits,BSc (Engineering) Civil Engineering,EBE,degree,8,42,,4,https://www.wits.ac.za/ebe/,2027,MATH:5;PHYS_SCI:5;EN_HL:5|EN_FAL:5,civil-engineer\n"
        ."tut,Diploma in Civil Engineering,Engineering,diploma,6,24,,3,https://www.tut.ac.za,2027,MATH:4|TECH_MATH:4;PHYS_SCI:4|TECH_SCI:4,civil-engineer\n"
        ."Nowhere,Bad,,degree,7,30,,3,https://example.com,2027,,\n"
        ."UP,Broken,,degree,7,30,,3,https://www.up.ac.za,2027,NOPE:5,\n";
    $this->post('/hq/programmes/import', ['file' => UploadedFile::fake()->createWithContent('p.csv', $csv)])->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, '2 new') && str_contains($s, 'Line 4') && str_contains($s, 'Line 5'));
    expect(Programme::query()->count())->toBe(2)->and(Programme::query()->where('status', 'draft')->count())->toBe(2);
    $tut = Programme::query()->where('qualification', 'diploma')->sole();
    expect(DB::table('programme_subject_requirements')->where('programme_id', $tut->id)->whereNotNull('alt_group')->distinct()->pluck('alt_group')->sort()->values()->all())->toBe(['A', 'B']);

    // Re-importing updates rather than duplicates.
    $this->post('/hq/programmes/import', ['file' => UploadedFile::fake()->createWithContent('p.csv', $csv)])->assertSessionHas('status', fn ($s) => str_contains($s, '2 updated'));
    expect(Programme::query()->count())->toBe(2);
});

it('saves APS counting rules per university and keeps them within the allowed choices', function () {
    signInHq($this->editor, $this->secret);
    $this->put('/hq/universities/uct', ['short_name' => 'UCT', 'website' => 'https://www.uct.ac.za', 'active' => true, 'aps_rules' => ['subjects' => 6, 'life_orientation' => 'exclude', 'scale' => 'percent', 'notes' => 'Faculty Points Score'], 'aps_rules_verified' => true])->assertRedirect();
    $uct = Institution::query()->where('slug', 'uct')->sole();
    expect($uct->aps_rules['scale'])->toBe('percent')->and($uct->aps_rules_verified_at)->not->toBeNull();
    $this->put('/hq/universities/uct', ['short_name' => 'UCT', 'active' => true, 'aps_rules' => ['subjects' => 9, 'life_orientation' => 'sometimes', 'scale' => 'x']])->assertSessionHasErrors(['aps_rules.subjects', 'aps_rules.life_orientation', 'aps_rules.scale']);
});

it('keeps university admin to content staff', function () {
    [$support, $s] = staffWith2fa('support', 'support@lumora.co.za');
    signInHq($support, $s);
    $this->get('/hq/universities')->assertForbidden();
    $this->post('/hq/programmes', $this->programme)->assertForbidden();
});
