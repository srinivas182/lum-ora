<?php

use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Subject;
use Database\Seeders\BadgeSeeder;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class, BadgeSeeder::class]);
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(16)->create(['first_name' => 'Thandi', 'guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '11')->value('id'), 'onboarded_at' => now()]);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('kid', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->guardian = ['Authorization' => 'Bearer '.$this->parent->createToken('app', ['guardian'])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
    $math = Subject::where('code', 'MATH')->value('id');
    DB::table('learner_subjects')->insert(['learner_profile_id' => $this->kid->id, 'subject_id' => $math, 'grade_id' => $this->kid->grade_id, 'chosen_at' => now()]);
    DB::table('learner_marks')->insert(['learner_profile_id' => $this->kid->id, 'subject_id' => $math, 'current' => 78, 'created_at' => now(), 'updated_at' => now()]);
    $this->cv = ['display_name' => 'Thandi M.', 'headline' => 'Future civil engineer', 'about' => 'I love building things and solving problems.',
        'activities' => [['title' => 'Science Olympiad', 'where' => 'School', 'year' => '2026', 'detail' => 'Top 10 in the district']], 'contact_email' => 'thandi@example.co.za',
        'sections' => ['school' => true, 'subjects' => true, 'marks' => false, 'strengths' => true, 'projects' => true, 'badges' => true, 'careers' => true, 'activities' => true]];
});

it('builds a CV from Lumora and the learner’s own words, with marks off by default', function () {
    $this->putJson("{$this->base}/cv", $this->cv, $this->child)->assertOk();
    $doc = $this->getJson("{$this->base}/cv", $this->child)->assertOk()->json('data.document');
    expect($doc)->toMatchArray(['name' => 'Thandi M.', 'headline' => 'Future civil engineer', 'contact_email' => 'thandi@example.co.za'])
        ->and($doc['subjects'][0])->toBe(['name' => 'Mathematics', 'mark' => null])->and($doc['activities'][0]['title'])->toBe('Science Olympiad');
    $this->putJson("{$this->base}/cv", ['sections' => ['marks' => true] + $this->cv['sections']] + $this->cv, $this->child)->assertOk();
    expect($this->getJson("{$this->base}/cv", $this->child)->json('data.document.subjects.0.mark'))->toBe(78);

    $pdf = $this->get("{$this->base}/cv/pdf", $this->child)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(substr((string) $pdf->getContent(), 0, 4))->toBe('%PDF');

    // The website downloads it in the learner's own session.
    app('auth')->forgetGuards();
    $this->actingAs($this->parent, 'web')->withSession(['learn.child' => $this->kid->uuid])->get('/learn/cv/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
});

it('keeps contact e-mail for 16+, blocks unsafe text, and lets only the learner edit', function () {
    $young = LearnerProfile::factory()->aged(14)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '9')->value('id'), 'onboarded_at' => now()]);
    $yh = ['Authorization' => 'Bearer '.$this->parent->createToken('y', ['learner:'.$young->uuid])->plainTextToken];
    $this->putJson("/api/v1/learners/{$young->uuid}/cv", $this->cv, $yh)->assertOk();
    expect($this->getJson("/api/v1/learners/{$young->uuid}/cv", $yh)->json('data.document.contact_email'))->toBeNull();

    $this->putJson("{$this->base}/cv", ['about' => 'shit school'] + $this->cv, $this->child)->assertUnprocessable();
    $this->putJson("{$this->base}/cv", $this->cv, $this->guardian)->assertForbidden();
    expect($this->getJson("{$this->base}/cv", $this->guardian)->assertOk()->json('data.can_edit'))->toBeFalse();
    $this->get("{$this->base}/cv/pdf", $this->guardian)->assertOk();

    $little = LearnerProfile::factory()->aged(11)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '5')->value('id'), 'onboarded_at' => now()]);
    $lh = ['Authorization' => 'Bearer '.$this->parent->createToken('l', ['learner:'.$little->uuid])->plainTextToken];
    $this->getJson("/api/v1/learners/{$little->uuid}/cv", $lh)->assertNotFound();
});

it('shares the CV by an expiring, revocable link and tells the parent', function () {
    $this->putJson("{$this->base}/cv", $this->cv, $this->child)->assertOk();
    $this->postJson("{$this->base}/cv/links", ['days' => 5], $this->child)->assertUnprocessable();
    $made = $this->postJson("{$this->base}/cv/links", ['days' => 30], $this->child)->assertCreated()->json('data');
    $token = basename($made['url']);
    expect(strlen($token))->toBe(32)->and(DB::table('cv_share_links')->value('token_hash'))->toBe(hash('sha256', $token));
    expect(DB::table('notifications')->where('user_id', $this->parent->id)->where('type', 'cv_shared')->exists())->toBeTrue();

    app('auth')->forgetGuards();
    $page = $this->get("/cv/{$token}")->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    expect($page->getContent())->toContain('Thandi M.')->toContain('Future civil engineer')->not->toContain('Thandi@');
    $this->get("/cv/{$token}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(DB::table('cv_share_links')->value('views'))->toBe(2);

    $this->deleteJson("{$this->base}/cv/links/{$made['link']['id']}", [], $this->child)->assertOk();
    $this->get("/cv/{$token}")->assertNotFound();
    $this->get('/cv/'.str_repeat('a', 32))->assertNotFound();

    $this->travel(31)->days();
    $again = basename($this->postJson("{$this->base}/cv/links", ['days' => 7], $this->child)->json('data.url'));
    $this->travel(8)->days();
    $this->get("/cv/{$again}")->assertNotFound();
});
