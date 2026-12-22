<?php

use App\Domain\Lessons\LessonBooking;
use App\Domain\Wallet\FamilyWallet;
use App\Models\Grade;
use App\Models\HelpRequest;
use App\Models\LearnerProfile;
use App\Models\Lesson;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class]);
    $mk = function (string $name, array $subjects = ['PHYS_SCI', 'MATH']) {
        $u = User::factory()->create(['name' => $name]);
        $u->assignRole('teacher');
        $t = TeacherProfile::query()->create(['user_id' => $u->id, 'status' => 'approved', 'display_name' => $name, 'subjects' => $subjects, 'grades' => ['10', '11'], 'languages' => ['en'], 'hourly_rate' => 300]);

        return [$t, ['Authorization' => 'Bearer '.$u->createToken('t', ['teacher'])->plainTextToken]];
    };
    [$this->t1, $this->h1] = $mk('Ms Nomsa');
    [$this->t2, $this->h2] = $mk('Mr Pieter');
    [$this->t3, $this->h3] = $mk('Ms Lerato', ['LIFE_SCI']);
    $this->parent = parentUser(['email' => 'mom@example.co.za']);
    $this->teen = LearnerProfile::factory()->aged(16)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '10')->value('id'), 'onboarded_at' => now()]);
    $this->kid = LearnerProfile::factory()->aged(11)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '10')->value('id'), 'onboarded_at' => now()]);
    $this->teenH = ['Authorization' => 'Bearer '.$this->parent->createToken('k1', ['learner:'.$this->teen->uuid])->plainTextToken];
    $this->kidH = ['Authorization' => 'Bearer '.$this->parent->createToken('k2', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->parentH = ['Authorization' => 'Bearer '.$this->parent->createToken('g', ['guardian'])->plainTextToken];
    $this->wallet = app(FamilyWallet::class);
    $this->base = "/api/v1/learners/{$this->teen->uuid}";
});

afterEach(fn () => Carbon::setTestNow());

it('matches a learner with the first on-duty teacher to accept, and holds the price', function () {
    $this->wallet->add($this->parent, 10000, 'topup', null, null, 'seed');
    $this->postJson("{$this->base}/help-now", ['subject' => 'PHYS_SCI', 'question' => 'How do I balance this equation?'], $this->teenH)->assertUnprocessable()->assertJsonValidationErrors('help'); // nobody on duty

    foreach ([$this->h1, $this->h2, $this->h3] as $h) {
        $this->putJson('/api/v1/teacher/duty', ['on' => true], $h)->assertOk()->assertJsonPath('data.on_duty', true);
    }
    expect($this->getJson("{$this->base}/help-now", $this->teenH)->assertOk()->json('data'))->toMatchArray(['allowed' => true, 'price_cents' => 6000, 'teachers_on_duty' => 3, 'wallet_cents' => 10000]);

    $req = $this->postJson("{$this->base}/help-now", ['subject' => 'PHYS_SCI', 'question' => 'How do I balance this equation?', 'lum_summary' => 'Stuck on balancing Fe + O2.'], $this->teenH)->assertCreated()->json('data');
    expect($req['status'])->toBe('open');
    $this->postJson("{$this->base}/help-now", ['subject' => 'PHYS_SCI', 'question' => 'Another one please'], $this->teenH)->assertUnprocessable();
    expect(DB::table('notifications')->where('type', 'help_request')->distinct()->pluck('user_id')->sort()->values()->all())->toBe(collect([$this->t1->user_id, $this->t2->user_id])->sort()->values()->all()); // the Life Sciences teacher is not told

    $open = $this->getJson('/api/v1/teacher/duty', $this->h2)->assertOk()->json('data.requests');
    expect($open)->toHaveCount(1)->and($open[0]['question'])->toBe('How do I balance this equation?')->and($open[0]['net_cents'])->toBe(4800);
    expect($this->getJson('/api/v1/teacher/duty', $this->h3)->json('data.requests'))->toBe([]);
    $this->postJson("/api/v1/teacher/help-requests/{$req['uuid']}/accept", [], $this->h3)->assertNotFound();

    $lesson = $this->postJson("/api/v1/teacher/help-requests/{$req['uuid']}/accept", [], $this->h2)->assertOk()->json('data');
    expect($lesson)->toMatchArray(['kind' => 'help_now', 'minutes' => 15, 'price_cents' => 6000, 'status' => 'confirmed', 'can_join' => true, 'lum_summary' => 'Stuck on balancing Fe + O2.']);
    $this->postJson("/api/v1/teacher/help-requests/{$req['uuid']}/accept", [], $this->h1)->assertUnprocessable()->assertJsonValidationErrors('help');
    expect($this->wallet->balance($this->parent))->toBe(4000);
    $poll = $this->getJson("{$this->base}/help-now/{$req['uuid']}", $this->teenH)->assertOk()->json('data');
    expect($poll['status'])->toBe('matched')->and($poll['lesson']['teacher']['name'])->toBe('Mr Pieter');

    $this->putJson('/api/v1/teacher/duty', ['on' => false], $this->h1)->assertOk()->assertJsonPath('data.on_duty', false);
});

it('lapses after 3 minutes without charging, and checks the wallet and the under-13 switch', function () {
    $this->putJson('/api/v1/teacher/duty', ['on' => true], $this->h1)->assertOk();
    $this->postJson("{$this->base}/help-now", ['subject' => 'PHYS_SCI', 'question' => 'Help with circuits'], $this->teenH)->assertUnprocessable()->assertJsonValidationErrors('wallet');
    $this->wallet->add($this->parent, 6000, 'topup', null, null, 'seed');
    $req = $this->postJson("{$this->base}/help-now", ['subject' => 'PHYS_SCI', 'question' => 'Help with circuits'], $this->teenH)->assertCreated()->json('data');
    Carbon::setTestNow(now()->addMinutes(4));
    expect($this->getJson("{$this->base}/help-now/{$req['uuid']}", $this->teenH)->json('data.status'))->toBe('expired');
    $this->postJson("/api/v1/teacher/help-requests/{$req['uuid']}/accept", [], $this->h1)->assertUnprocessable();
    expect($this->wallet->balance($this->parent))->toBe(6000);

    $kidBase = "/api/v1/learners/{$this->kid->uuid}";
    expect($this->getJson("{$kidBase}/help-now", $this->kidH)->json('data.allowed'))->toBeFalse();
    $this->postJson("{$kidBase}/help-now", ['subject' => 'PHYS_SCI', 'question' => 'Help with circuits'], $this->kidH)->assertUnprocessable();
    $this->putJson("{$kidBase}/help-now/setting", ['allowed' => true], $this->kidH)->assertForbidden();
    $this->putJson("{$kidBase}/help-now/setting", ['allowed' => true], $this->parentH)->assertOk();
    $this->postJson("{$kidBase}/help-now", ['subject' => 'PHYS_SCI', 'question' => 'Help with circuits'], $this->kidH)->assertCreated();

    Carbon::setTestNow(now()->addHours(5));
    expect($this->getJson('/api/v1/teacher/duty', $this->h1)->json('data.on_duty'))->toBeFalse(); // duty ends after 4 hours
});

it('takes ratings only from sessions both joined, moderates comments and shows the average from 3', function () {
    $lesson = function (array $extra = []) {
        return Lesson::query()->create($extra + ['teacher_profile_id' => $this->t1->id, 'learner_profile_id' => $this->teen->id, 'booked_by_user_id' => $this->parent->id, 'payer_user_id' => $this->parent->id,
            'subject_id' => Subject::where('code', 'MATH')->value('id'), 'starts_at' => now()->subDays(2), 'minutes' => 60, 'price_cents' => 30000, 'commission_percent' => 20, 'status' => 'released',
            'learner_joined_at' => now()->subDays(2), 'teacher_joined_at' => now()->subDays(2)]);
    };
    $noShow = $lesson(['teacher_joined_at' => null]);
    $this->postJson("{$this->base}/lessons/{$noShow->uuid}/review", ['rating' => 1], $this->parentH)->assertUnprocessable();
    $old = $lesson(['starts_at' => now()->subDays(20)]);
    $this->postJson("{$this->base}/lessons/{$old->uuid}/review", ['rating' => 5], $this->parentH)->assertUnprocessable();

    $a = $lesson();
    $this->postJson("{$this->base}/lessons/{$a->uuid}/review", ['rating' => 5, 'comment' => 'Brilliant, call her on 082 555 1234 for more!'], $this->parentH)->assertOk()->assertJsonPath('data.can_review', false);
    $this->postJson("{$this->base}/lessons/{$a->uuid}/review", ['rating' => 4], $this->parentH)->assertUnprocessable();
    expect(DB::table('lesson_reviews')->value('comment'))->toContain('[phone]')->not->toContain('555');
    $this->postJson("{$this->base}/lessons/{$lesson()->uuid}/review", ['rating' => 4], $this->teenH)->assertOk();

    $card = fn () => $this->getJson("{$this->base}/teachers/{$this->t1->id}", $this->teenH)->assertOk()->json('data.rating');
    expect($card())->toMatchArray(['average' => null, 'count' => 2, 'reviews' => []]);
    $this->postJson("{$this->base}/lessons/{$lesson()->uuid}/review", ['rating' => 3], $this->parentH)->assertOk();
    expect($card())->toMatchArray(['average' => 4.0, 'count' => 3])->and($card()['reviews'])->toBe([]); // the comment waits for HQ

    [$admin, $secret] = staffWith2fa('hq_admin', 'admin@lumora.co.za');
    app('auth')->forgetGuards();
    signInHq($admin, $secret);
    $id = DB::table('lesson_reviews')->whereNotNull('comment')->value('id');
    $this->get('/hq/lessons')->assertOk()->assertInertia(fn ($p) => $p->where('reviews.0.id', $id));
    $this->put("/hq/reviews/{$id}", ['approve' => true])->assertRedirect();
    app('auth')->forgetGuards();
    $this->flushSession();
    expect($card()['reviews'][0])->toMatchArray(['rating' => 5, 'by' => 'A parent']);

    $this->postJson("/api/v1/teacher/reviews/{$id}/reply", ['reply' => 'Thank you!'], $this->h1)->assertOk();
    $this->postJson("/api/v1/teacher/reviews/{$id}/reply", ['reply' => 'Again'], $this->h1)->assertUnprocessable();
    $this->postJson("/api/v1/teacher/reviews/{$id}/reply", ['reply' => 'Not mine'], $this->h2)->assertUnprocessable();

    // Under 13: the grown-up rates, not the child.
    $kidLesson = $lesson(['learner_profile_id' => $this->kid->id]);
    $this->postJson("/api/v1/learners/{$this->kid->uuid}/lessons/{$kidLesson->uuid}/review", ['rating' => 5], $this->kidH)->assertUnprocessable();
    expect(LessonBooking::APPROVAL_AGE)->toBe(13);
    expect(HelpRequest::query()->count())->toBe(0);
});
