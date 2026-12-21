<?php

use App\Domain\Lessons\LessonBooking;
use App\Domain\Wallet\FamilyWallet;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Lesson;
use App\Models\TeacherProfile;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class]);
    Carbon::setTestNow(Carbon::parse('2027-02-01 08:00', 'Africa/Johannesburg')); // a Monday
    $this->tUser = User::factory()->create(['name' => 'Nomsa Dube']);
    $this->tUser->assignRole('teacher');
    $this->teacher = TeacherProfile::query()->create(['user_id' => $this->tUser->id, 'status' => 'approved', 'display_name' => 'Ms Nomsa Dube', 'subjects' => ['MATH', 'PHYS_SCI'],
        'grades' => ['5', '11', '12'], 'languages' => ['en', 'zu'], 'province' => 'GP', 'hourly_rate' => 300]);
    $this->th = ['Authorization' => 'Bearer '.$this->tUser->createToken('t', ['teacher'])->plainTextToken];
    $this->putJson('/api/v1/teacher/availability', ['windows' => [['weekday' => 4, 'start' => '16:00', 'end' => '18:00'], ['weekday' => 6, 'start' => '09:00', 'end' => '10:00']]], $this->th)->assertOk();
    $this->parent = parentUser();
    $this->teen = LearnerProfile::factory()->aged(16)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '11')->value('id'), 'onboarded_at' => now()]);
    $this->kid = LearnerProfile::factory()->aged(10)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '5')->value('id'), 'onboarded_at' => now()]);
    $this->teenH = ['Authorization' => 'Bearer '.$this->parent->createToken('k1', ['learner:'.$this->teen->uuid])->plainTextToken];
    $this->kidH = ['Authorization' => 'Bearer '.$this->parent->createToken('k2', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->parentH = ['Authorization' => 'Bearer '.$this->parent->createToken('g', ['guardian'])->plainTextToken];
    $this->wallet = app(FamilyWallet::class);
    $this->thursday = Carbon::parse('2027-02-04 16:00', 'Africa/Johannesburg')->toIso8601String();
});

afterEach(fn () => Carbon::setTestNow());

it('lists approved teachers for the learner’s grade with free times', function () {
    TeacherProfile::query()->create(['user_id' => User::factory()->create()->id, 'status' => 'submitted', 'display_name' => 'Not approved', 'subjects' => ['MATH'], 'grades' => ['11'], 'hourly_rate' => 200]);
    $r = $this->getJson("/api/v1/learners/{$this->teen->uuid}/teachers?subject=MATH", $this->teenH)->assertOk()->json('data');
    expect($r['teachers'])->toHaveCount(1)->and($r['teachers'][0])->toMatchArray(['name' => 'Ms Nomsa Dube', 'price_60' => 30000, 'price_30' => 15000, 'next_free' => $this->thursday])
        ->and($r['needs_parent'])->toBeFalse();
    expect($this->getJson("/api/v1/learners/{$this->teen->uuid}/teachers?subject=ACCOUNTING", $this->teenH)->json('data.teachers'))->toBe([]);
    $slots = $this->getJson("/api/v1/learners/{$this->teen->uuid}/teachers/{$this->teacher->id}", $this->teenH)->assertOk()->json('data.slots');
    expect($slots['60'])->toContain($this->thursday)->and(count($slots['30']))->toBeGreaterThan(count($slots['60']));
    expect($this->getJson('/api/v1/teacher/availability', $this->th)->json('data.windows.0'))->toBe(['weekday' => 4, 'start' => '16:00', 'end' => '18:00']);
});

it('books a teen straight away when the wallet covers it, and refuses when it doesn’t', function () {
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/lessons", ['teacher_id' => $this->teacher->id, 'subject' => 'MATH', 'starts_at' => $this->thursday, 'minutes' => 60], $this->teenH)
        ->assertUnprocessable()->assertJsonValidationErrors('wallet');
    $this->wallet->add($this->parent, 50000, 'topup', null, null, 'Test top-up');
    $lesson = $this->postJson("/api/v1/learners/{$this->teen->uuid}/lessons", ['teacher_id' => $this->teacher->id, 'subject' => 'MATH', 'starts_at' => $this->thursday, 'minutes' => 60, 'note' => 'Trig identities'], $this->teenH)
        ->assertCreated()->json('data');
    expect($lesson)->toMatchArray(['status' => 'confirmed', 'price_cents' => 30000, 'paid' => true])->and($this->wallet->balance($this->parent))->toBe(20000);
    expect(DB::table('notifications')->where('user_id', $this->tUser->id)->where('type', 'lesson_update')->where('channel', 'in_app')->value('title'))->toStartWith('New lesson:');
    // The slot is taken now, for everyone.
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/lessons", ['teacher_id' => $this->teacher->id, 'subject' => 'MATH', 'starts_at' => $this->thursday, 'minutes' => 30], $this->teenH)->assertUnprocessable()->assertJsonValidationErrors('starts_at');
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/lessons", ['teacher_id' => $this->teacher->id, 'subject' => 'ACCOUNTING', 'starts_at' => $this->thursday, 'minutes' => 30], $this->teenH)->assertUnprocessable();
    expect($this->getJson('/api/v1/teacher/lessons', $this->th)->json('data.upcoming.0.note'))->toBe('Trig identities');
});

it('sends under-13 bookings to the parent, who approves and pays from the wallet', function () {
    $this->wallet->add($this->parent, 15000, 'topup', null, null, 'Test top-up');
    $lesson = $this->postJson("/api/v1/learners/{$this->kid->uuid}/lessons", ['teacher_id' => $this->teacher->id, 'subject' => 'MATH', 'starts_at' => $this->thursday, 'minutes' => 30], $this->kidH)
        ->assertCreated()->json('data');
    expect($lesson['status'])->toBe('awaiting_parent')->and($this->wallet->balance($this->parent))->toBe(15000);
    $approval = DB::table('approvals')->where('kind', 'lesson')->sole();
    $this->postJson("/api/v1/approvals/{$approval->uuid}", ['decision' => 'approve'], $this->parentH)->assertOk();
    expect(Lesson::query()->sole())->status->toBe('confirmed')->paid->toBeTrue()->and($this->wallet->balance($this->parent))->toBe(0);
});

it('lets requests lapse after 24 hours and frees the slot', function () {
    $this->postJson("/api/v1/learners/{$this->kid->uuid}/lessons", ['teacher_id' => $this->teacher->id, 'subject' => 'MATH', 'starts_at' => $this->thursday, 'minutes' => 30], $this->kidH)->assertCreated();
    Carbon::setTestNow(now()->addHours(25));
    expect(app(LessonBooking::class)->sweep())->toBe(1);
    expect(Lesson::query()->sole()->status)->toBe('cancelled');
});

it('refunds free cancellations and teacher cancellations, but not late ones', function () {
    $this->wallet->add($this->parent, 90000, 'topup', null, null, 'Test top-up');
    $book = fn (string $at) => $this->postJson("/api/v1/learners/{$this->teen->uuid}/lessons", ['teacher_id' => $this->teacher->id, 'subject' => 'MATH', 'starts_at' => $at, 'minutes' => 60], $this->teenH)->assertCreated()->json('data.uuid');
    $a = $book($this->thursday);
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/lessons/{$a}/cancel", [], $this->teenH)->assertOk()->assertJsonPath('data.status', 'cancelled');
    expect($this->wallet->balance($this->parent))->toBe(90000);

    $b = $book($this->thursday);
    $this->postJson("/api/v1/teacher/lessons/{$b}/cancel", [], $this->th)->assertUnprocessable(); // reason required
    $this->postJson("/api/v1/teacher/lessons/{$b}/cancel", ['reason' => 'Ill'], $this->th)->assertOk();
    expect($this->wallet->balance($this->parent))->toBe(90000);

    $c = $book($this->thursday);
    Carbon::setTestNow(Carbon::parse('2027-02-04 08:00', 'Africa/Johannesburg')); // 8 hours before
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/lessons/{$c}/cancel", [], $this->teenH)->assertOk()->assertJsonPath('data.status', 'completed');
    expect($this->wallet->balance($this->parent))->toBe(60000);
});

it('keeps lessons to approved teachers and older learners', function () {
    $little = LearnerProfile::factory()->aged(6)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', 'R')->value('id'), 'onboarded_at' => now()]);
    $this->getJson("/api/v1/learners/{$little->uuid}/teachers", ['Authorization' => 'Bearer '.$this->parent->createToken('l', ['learner:'.$little->uuid])->plainTextToken])->assertNotFound();
    $this->teacher->forceFill(['status' => 'submitted'])->save();
    $this->getJson('/api/v1/teacher/lessons', $this->th)->assertForbidden();
    $this->getJson("/api/v1/learners/{$this->teen->uuid}/teachers/{$this->teacher->id}", $this->teenH)->assertNotFound();
});
