<?php

use App\Domain\Access\Role;
use App\Domain\Consent\ConsentLedger;
use App\Domain\Consent\ConsentPurpose;
use App\Domain\Schools\SchoolHub;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class]);
    $this->hq = User::factory()->create(['email' => 'hq@lumora.co.za']);
    $this->hq->assignRole('hq_admin');
    $this->hub = app(SchoolHub::class);
    $this->grade7 = Grade::where('code', '7')->value('id');
    $this->school = $this->hub->createSchool(['name' => 'Sunrise Primary', 'seats' => 2, 'licence_ends_on' => now()->addYear()->toDateString()], $this->hq);
    $this->member = function (School $school, string $email, Role $role): User {
        $url = $this->hub->invite($school, $email, $role, $this->hq)['url'];

        return $this->hub->accept($this->hub->findOpenInvitation(basename($url)), 'Ms '.ucfirst(strtok($email, '@')), 'a-strong-passphrase-1');
    };
    $this->admin = ($this->member)($this->school, 'principal@sunrise.co.za', Role::SchoolAdmin);
    $this->class = $this->hub->saveClass($this->school, null, 'Grade 7B', $this->grade7, null, $this->admin);
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(12)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => $this->grade7, 'onboarded_at' => now()]);
    $this->guardian = ['Authorization' => 'Bearer '.$this->parent->createToken('app', ['guardian'])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}/school";
});

it('lets HQ create a school, set seats and invite the first school admin who signs in to School Hub', function () {
    [$staff, $secret] = staffWith2fa('hq_admin', 'admin@lumora.co.za');
    signInHq($staff, $secret);
    $this->post('/hq/schools', ['name' => 'Hillview High', 'emis_number' => '500123456', 'province' => 'KZN', 'seats' => 40, 'licence_ends_on' => now()->addMonths(10)->toDateString()])->assertRedirect('/hq/schools');
    $hill = School::where('name', 'Hillview High')->sole();
    $this->post("/hq/schools/{$hill->uuid}/invite", ['email' => 'head@hillview.co.za'])->assertSessionHas('status', fn ($s) => str_contains($s, '/school/invite/'));
    $this->get('/hq/schools')->assertOk()->assertInertia(fn ($page) => $page->component('hq/Schools')->has('schools', 2)->where('schools.0.invitations.0.email', 'head@hillview.co.za'));
    $this->put("/hq/schools/{$hill->uuid}", ['name' => 'Hillview High', 'seats' => 0, 'licence_ends_on' => now()->addMonths(10)->toDateString(), 'status' => 'active'])->assertSessionHasErrors('seats');
    $this->post('/hq/sign-out');

    $url = $this->hub->invite($hill, 'head@hillview.co.za', Role::SchoolAdmin, $this->hq)['url'];
    $this->get(parse_url($url, PHP_URL_PATH))->assertOk()->assertInertia(fn ($page) => $page->component('school/AcceptInvite')->where('invitation.school', 'Hillview High')->where('invitation.existing', false));
    $this->post(parse_url($url, PHP_URL_PATH), ['name' => 'Mr Head', 'password' => 'a-strong-passphrase-1', 'password_confirmation' => 'a-strong-passphrase-1'])->assertRedirect('/school');
    $this->get('/school')->assertOk()->assertInertia(fn ($page) => $page->component('school/Hub')->where('school.name', 'Hillview High')->where('role', 'school_admin'));
    $this->post('/sign-out');
    $this->postJson('/session', ['identifier' => 'head@hillview.co.za', 'password' => 'a-strong-passphrase-1'])->assertOk()->assertJsonPath('redirect', '/school');
});

it('lets a school admin invite educators and create classes; educators see only their own classes', function () {
    $this->actingAs($this->admin)->post('/school/staff/invitations', ['email' => 'teacher@sunrise.co.za', 'role' => 'school_educator'])->assertSessionHasNoErrors();
    $educator = ($this->member)($this->school, 'teacher2@sunrise.co.za', Role::SchoolEducator);
    $this->actingAs($this->admin)->post('/school/classes', ['name' => 'Grade 7C', 'grade_id' => $this->grade7, 'educator_id' => $educator->id])->assertSessionHasNoErrors();
    $mine = SchoolClass::where('name', 'Grade 7C')->sole();
    expect($mine->code)->toMatch('/^[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{6}$/');

    $this->actingAs($educator)->get('/school')->assertOk()->assertInertia(fn ($page) => $page->where('role', 'school_educator')->has('classes', 1)->where('classes.0.name', 'Grade 7C')->where('staff', []));
    $this->actingAs($educator)->post('/school/classes', ['name' => 'Sneaky'])->assertForbidden();
    $this->actingAs($educator)->post('/school/staff/invitations', ['email' => 'x@sunrise.co.za', 'role' => 'school_admin'])->assertForbidden();

    $old = $mine->code;
    $this->actingAs($this->admin)->post("/school/classes/{$mine->uuid}/code")->assertSessionHasNoErrors();
    expect($mine->fresh()->code)->not->toBe($old);
    $this->actingAs($this->admin)->delete("/school/staff/{$educator->id}")->assertSessionHasNoErrors();
    expect($mine->fresh()->educator_user_id)->toBeNull();
    $this->actingAs($educator)->get('/school')->assertRedirect('/sign-in');
});

it('links a child with a class code and consent, with no duplicates and within seats', function () {
    $this->getJson($this->base, $this->guardian)->assertOk()->assertJsonPath('data.school', null)->assertJsonPath('data.can_change', true);
    $this->postJson("{$this->base}/lookup", ['code' => 'ZZZZZZ'], $this->guardian)->assertUnprocessable()->assertJsonValidationErrors('code');
    $code = strtolower(substr($this->class->code, 0, 3).' '.substr($this->class->code, 3));
    $this->postJson("{$this->base}/lookup", ['code' => $code], $this->guardian)->assertOk()->assertJsonPath('data.school', 'Sunrise Primary')->assertJsonPath('data.class', 'Grade 7B');
    $this->postJson($this->base, ['code' => $code], $this->guardian)->assertUnprocessable()->assertJsonValidationErrors('consent');
    $this->postJson($this->base, ['code' => $code, 'consent' => true], $this->guardian)->assertCreated()->assertJsonPath('data.school.class', 'Grade 7B');

    expect(app(ConsentLedger::class)->isGranted($this->kid, ConsentPurpose::SchoolSharing))->toBeTrue();
    expect(DB::table('notifications')->where('user_id', $this->parent->id)->where('type', 'school_linked')->exists())->toBeTrue();
    $this->postJson($this->base, ['code' => $code, 'consent' => true], $this->guardian)->assertUnprocessable();
    app('auth')->shouldUse('web');
    $this->actingAs($this->admin)->get('/school')->assertInertia(fn ($page) => $page->where('school.used', 1)->where('classes.0.learners.0.name', $this->kid->first_name));

    app('auth')->forgetGuards();

    // Seats: the school has 2; a third learner is refused.
    foreach (['+27820000001', '+27820000002'] as $i => $phone) {
        $p = parentUser(['email' => "p{$i}@example.co.za", 'phone' => $phone]);
        $kid = LearnerProfile::factory()->aged(12)->create(['guardian_user_id' => $p->id, 'grade_id' => $this->grade7]);
        $h = ['Authorization' => 'Bearer '.$p->createToken('app', ['guardian'])->plainTextToken];
        $r = $this->postJson("/api/v1/learners/{$kid->uuid}/school", ['code' => $this->class->code, 'consent' => true], $h);
        $i === 0 ? $r->assertCreated() : $r->assertUnprocessable()->assertJsonPath('errors.code.0', 'This school has used all its School Hub places. Please let the school know.');
    }

    // Moving class in the same school uses no new seat; leaving keeps the learner's own data.
    $other = $this->hub->saveClass($this->school, null, 'Grade 7A', $this->grade7, null, $this->admin);
    $this->postJson($this->base, ['code' => $other->code, 'consent' => true], $this->guardian)->assertCreated()->assertJsonPath('data.school.class', 'Grade 7A');
    $this->deleteJson($this->base, [], $this->guardian)->assertOk();
    expect(DB::table('school_learners')->where('learner_profile_id', $this->kid->id)->whereNull('left_at')->exists())->toBeFalse()
        ->and(LearnerProfile::find($this->kid->id))->not->toBeNull();
});

it('keeps schools apart: another school never sees or touches these learners or classes', function () {
    $this->postJson($this->base, ['code' => $this->class->code, 'consent' => true], $this->guardian)->assertCreated();
    $other = $this->hub->createSchool(['name' => 'Valley High', 'seats' => 10, 'licence_ends_on' => now()->addYear()->toDateString()], $this->hq);
    $otherAdmin = ($this->member)($other, 'head@valley.co.za', Role::SchoolAdmin);
    $this->hub->saveClass($other, null, 'Grade 7V', $this->grade7, null, $otherAdmin);

    app('auth')->shouldUse('web');
    $this->actingAs($otherAdmin)->get('/school')->assertOk()->assertInertia(fn ($page) => $page->where('school.name', 'Valley High')->has('classes', 1)->where('classes.0.learners', []));
    $this->actingAs($otherAdmin)->put("/school/classes/{$this->class->uuid}", ['name' => 'Hijacked'])->assertNotFound();
    $this->actingAs($otherAdmin)->post("/school/classes/{$this->class->uuid}/code")->assertNotFound();
    $this->actingAs($otherAdmin)->delete("/school/staff/{$this->admin->id}")->assertNotFound();
    $this->actingAs($otherAdmin)->post("/school/switch/{$this->school->uuid}")->assertNotFound();
    $this->actingAs($otherAdmin, 'web')->getJson("/api/v1/learners/{$this->kid->uuid}/portfolio")->assertForbidden();
    expect($this->class->fresh()->name)->toBe('Grade 7B');

    // One school at a time.
    app('auth')->forgetGuards();
    $code = SchoolClass::where('school_id', $other->id)->value('code');
    $this->postJson($this->base, ['code' => $code, 'consent' => true], $this->guardian)->assertUnprocessable()->assertJsonPath('errors.code.0', "{$this->kid->first_name} is already linked to Sunrise Primary. Leave that school first.");
});

it('lets a teen on their own login link, but never a child session', function () {
    $child = ['Authorization' => 'Bearer '.$this->parent->createToken('kid', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->getJson($this->base, $child)->assertOk()->assertJsonPath('data.can_change', false);
    $this->postJson("{$this->base}/lookup", ['code' => $this->class->code], $child)->assertForbidden();

    $teenUser = User::factory()->create(['phone' => '+27831112222']);
    $teenUser->assignRole('learner');
    $teen = LearnerProfile::factory()->create(['guardian_user_id' => $this->parent->id, 'user_id' => $teenUser->id, 'date_of_birth' => now()->subYears(15)->toDateString(), 'grade_id' => $this->grade7]);
    $t = ['Authorization' => 'Bearer '.$teenUser->createToken('app', ['guardian'])->plainTextToken];
    $this->postJson("/api/v1/learners/{$teen->uuid}/school", ['code' => $this->class->code, 'consent' => true], $t)->assertCreated();
    expect(DB::table('consents')->where('learner_profile_id', $teen->id)->where('purpose', 'school_sharing')->value('changed_by_user_id'))->toBe($teenUser->id);
});

it('ends the link when school sharing is withdrawn, and stops new links when a licence ends', function () {
    $this->postJson($this->base, ['code' => $this->class->code, 'consent' => true], $this->guardian)->assertCreated();
    app(ConsentLedger::class)->record($this->kid, $this->parent, ConsentPurpose::SchoolSharing, false);
    expect(DB::table('school_learners')->where('learner_profile_id', $this->kid->id)->value('left_reason'))->toBe('consent_withdrawn');

    $this->school->forceFill(['licence_ends_on' => now()->subDay()])->save();
    $this->postJson("{$this->base}/lookup", ['code' => $this->class->code], $this->guardian)->assertUnprocessable()->assertJsonPath('errors.code.0', 'This school’s School Hub is not active at the moment. Please check with the school.');
});

it('lets a parent who teaches join with their existing account, and refuses HQ emails', function () {
    $url = $this->hub->invite($this->school, $this->parent->email ?? 'parent@example.co.za', Role::SchoolEducator, $this->hq)['url'];
    $path = parse_url($url, PHP_URL_PATH);
    $this->post($path, ['password' => 'wrong-password'])->assertSessionHasErrors('password');
    expect(fn () => $this->hub->invite($this->school, 'hq@lumora.co.za', Role::SchoolAdmin, $this->hq))->toThrow(ValidationException::class);
});
