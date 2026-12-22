<?php

use App\Domain\Family\Approvals;
use App\Domain\Strengths\StrengthMap;
use App\Domain\Wallet\FamilyWallet;
use App\Models\Career;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Lesson;
use App\Models\TeacherProfile;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class]);
    Carbon::setTestNow(Carbon::parse('2027-02-01 08:00', 'Africa/Johannesburg')); // a Monday
    $this->career = Career::query()->create(['slug' => 'civil-engineer', 'title' => 'Civil engineer', 'status' => 'published']);
    $mk = function (string $name, array $areas, array $over = []): array {
        $u = User::factory()->create(['name' => $name]);
        $u->assignRole('mentor');
        $p = TeacherProfile::query()->create($over + ['user_id' => $u->id, 'kind' => 'mentor', 'status' => 'approved', 'display_name' => $name, 'job_title' => 'Professional', 'areas' => $areas,
            'careers' => [], 'languages' => ['en'], 'province' => 'GP', 'volunteer' => true]);
        $h = ['Authorization' => 'Bearer '.$u->createToken('m', ['teacher'])->plainTextToken];
        test()->putJson('/api/v1/teacher/availability', ['windows' => [['weekday' => 3, 'start' => '15:00', 'end' => '18:00'], ['weekday' => 5, 'start' => '15:00', 'end' => '17:00']]], $h)->assertOk();

        return [$u, $p, $h];
    };
    [$this->mUser, $this->mentor, $this->mh] = $mk('Thabo Nkosi', ['making', 'thinking'], ['job_title' => 'Civil engineer', 'careers' => ['civil-engineer']]);
    [, $this->other] = $mk('Lerato M', ['people'], ['volunteer' => false, 'hourly_rate' => 300]);
    $this->parent = parentUser();
    $this->teen = LearnerProfile::factory()->aged(15)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '10')->value('id'), 'onboarded_at' => now()]);
    $this->kid = LearnerProfile::factory()->aged(11)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '6')->value('id'), 'onboarded_at' => now()]);
    $this->teenH = ['Authorization' => 'Bearer '.$this->parent->createToken('k1', ['learner:'.$this->teen->uuid])->plainTextToken];
    $this->kidH = ['Authorization' => 'Bearer '.$this->parent->createToken('k2', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->parentH = ['Authorization' => 'Bearer '.$this->parent->createToken('g', ['guardian'])->plainTextToken];
    $map = app(StrengthMap::class);
    foreach (range(1, 3) as $i) {
        $map->record($this->teen, 'making', 'ability', 1.0, 'challenge', "t{$i}", 'Built a bridge');
    }
    $map->record($this->teen, 'thinking', 'ability', 1.0, 'challenge', 'x', 'Solved a puzzle');
    DB::table('saved_careers')->insert(['learner_profile_id' => $this->teen->id, 'career_id' => $this->career->id, 'created_at' => now()]);
    $this->wednesday = Carbon::parse('2027-02-03 15:00', 'Africa/Johannesburg')->toIso8601String();
});

afterEach(fn () => Carbon::setTestNow());

it('ranks mentors by the learner’s strengths and saved careers, for ages 13–18 only', function () {
    $r = $this->getJson("/api/v1/learners/{$this->teen->uuid}/mentors", $this->teenH)->assertOk()->json('data');
    expect($r['mentors'])->toHaveCount(2)->and($r['mentors'][0]['name'])->toBe('Thabo Nkosi')
        ->and($r['mentors'][0]['why_areas'])->toContain('Making & building')->and($r['mentors'][0]['why_careers'])->toBe(['Civil engineer'])
        ->and($r['top_areas'][0]['key'])->toBe('making');
    expect($this->getJson("/api/v1/learners/{$this->teen->uuid}/mentors?free=1", $this->teenH)->json('data.mentors'))->toHaveCount(1);
    $this->getJson("/api/v1/learners/{$this->kid->uuid}/mentors", $this->kidH)->assertNotFound();
    // Mentors never show as teachers.
    expect($this->getJson("/api/v1/learners/{$this->teen->uuid}/teachers?any_grade=1", $this->teenH)->json('data.teachers'))->toBe([]);
    $this->getJson("/api/v1/learners/{$this->teen->uuid}/teachers/{$this->mentor->id}", $this->teenH)->assertNotFound();
    $slots = $this->getJson("/api/v1/learners/{$this->teen->uuid}/mentors/{$this->mentor->id}", $this->teenH)->assertOk()->json('data.slots.30');
    expect($slots)->toContain($this->wednesday);
});

it('needs the parent for every learner booking, costs nothing with a volunteer, and limits 2 a week', function () {
    $s = $this->postJson("/api/v1/learners/{$this->teen->uuid}/mentoring", ['mentor_id' => $this->mentor->id, 'focus' => 'Becoming a civil engineer', 'starts_at' => $this->wednesday, 'minutes' => 30], $this->teenH)
        ->assertCreated()->json('data');
    expect($s)->toMatchArray(['kind' => 'mentoring', 'status' => 'awaiting_parent', 'price_cents' => 0, 'subject' => 'Mentoring: Becoming a civil engineer']);
    $approval = DB::table('approvals')->where('kind', 'lesson')->sole();
    expect(app(Approvals::class)->pendingFor($this->parent)[0]['summary'])->toContain('Mentoring with Thabo Nkosi (Civil engineer)');
    $this->postJson("/api/v1/approvals/{$approval->uuid}", ['decision' => 'approve'], $this->parentH)->assertOk();
    expect(Lesson::query()->sole())->status->toBe('confirmed')->paid->toBeFalse()->and(app(FamilyWallet::class)->balance($this->parent))->toBe(0);

    // A parent books directly; the third session in a week is refused.
    $at = fn (string $t) => Carbon::parse($t, 'Africa/Johannesburg')->toIso8601String();
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/mentoring", ['mentor_id' => $this->mentor->id, 'focus' => 'Maths', 'starts_at' => $at('2027-02-05 15:00'), 'minutes' => 30], $this->parentH)->assertCreated()->assertJsonPath('data.status', 'confirmed');
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/mentoring", ['mentor_id' => $this->mentor->id, 'focus' => 'Maths', 'starts_at' => $at('2027-02-05 16:00'), 'minutes' => 30], $this->parentH)->assertUnprocessable()->assertJsonValidationErrors('starts_at');
    // A paid mentor needs money in the wallet.
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/mentoring", ['mentor_id' => $this->other->id, 'focus' => 'Nursing', 'starts_at' => $at('2027-02-10 15:00'), 'minutes' => 30], $this->parentH)->assertUnprocessable()->assertJsonValidationErrors('wallet');
    $this->postJson("/api/v1/learners/{$this->kid->uuid}/mentoring", ['mentor_id' => $this->mentor->id, 'focus' => 'Anything', 'starts_at' => $at('2027-02-10 15:00'), 'minutes' => 30], $this->kidH)->assertNotFound();
});

it('lets the mentor write notes after the session that the family reads', function () {
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/mentoring", ['mentor_id' => $this->mentor->id, 'focus' => 'Engineering', 'starts_at' => $this->wednesday, 'minutes' => 30], $this->parentH)->assertCreated();
    $lesson = Lesson::query()->sole();
    $body = ['summary' => 'We talked about how engineers use maths every day.', 'next_steps' => 'Try the bridge challenge.', 'links' => [['type' => 'career', 'ref' => 'civil-engineer'], ['type' => 'career', 'ref' => 'nope']]];
    $this->putJson("/api/v1/teacher/lessons/{$lesson->uuid}/notes", $body, $this->mh)->assertUnprocessable(); // not yet happened
    $this->travelTo(Carbon::parse('2027-02-03 16:00', 'Africa/Johannesburg'));
    $this->putJson("/api/v1/teacher/lessons/{$lesson->uuid}/notes", $body, $this->mh)->assertOk()->assertJsonPath('data.notes.links.0.ref', 'civil-engineer')->assertJsonCount(1, 'data.notes.links');
    expect(DB::table('notifications')->where('user_id', $this->parent->id)->where('channel', 'in_app')->where('title', 'Notes from Thabo Nkosi')->exists())->toBeTrue();
    $past = $this->getJson("/api/v1/learners/{$this->teen->uuid}/mentors", $this->teenH)->json('data.sessions');
    expect(collect([...$past['upcoming'], ...$past['past']])->first()['notes']['next_steps'])->toBe('Try the bridge challenge.');
    // Another mentor can't write them; after 48 hours they are locked.
    $otherH = ['Authorization' => 'Bearer '.$this->other->user->createToken('o', ['teacher'])->plainTextToken];
    $this->putJson("/api/v1/teacher/lessons/{$lesson->uuid}/notes", $body, $otherH)->assertNotFound();
    $this->travel(49)->hours();
    $this->putJson("/api/v1/teacher/lessons/{$lesson->uuid}/notes", $body, $this->mh)->assertUnprocessable();
});
