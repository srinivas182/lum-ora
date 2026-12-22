<?php

use App\Models\Career;
use App\Models\TeacherDocument;
use App\Models\TeacherProfile;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class]);
    Career::query()->create(['slug' => 'civil-engineer', 'title' => 'Civil engineer', 'status' => 'published']);
    $this->profile = ['display_name' => 'Thabo Nkosi', 'bio' => 'I grew up in Tembisa and now build bridges.', 'job_title' => 'Civil engineer', 'organisation' => 'City of Joburg',
        'areas' => ['making', 'thinking'], 'careers' => ['civil-engineer'], 'languages' => ['en', 'zu'], 'province' => 'GP', 'volunteer' => true];
});

it('signs mentors up, applies with mentor steps and documents, and lets HQ vet them with an intro call', function () {
    enableMessaging();
    $token = verifiedToken('082 000 3333', 'sign_up');
    $this->postJson('/api/v1/auth/register', ['verification_token' => $token, 'name' => 'Thabo Nkosi', 'accept_terms' => true, 'role' => 'mentor'])->assertCreated();
    $u = User::query()->where('phone', '+27820003333')->sole();
    expect($u->hasRole('mentor'))->toBeTrue()->and($u->hasRole('teacher'))->toBeFalse();
    $h = ['Authorization' => 'Bearer '.$u->createToken('app', ['teacher'])->plainTextToken];

    $r = $this->getJson('/api/v1/teacher/profile', $h)->assertOk();
    expect($r->json('data.profile.kind'))->toBe('mentor')->and($r->json('data.profile.documents'))->toHaveCount(3)->and($r->json('data.options.areas'))->not->toBeEmpty();
    $this->actingAs($u, 'web')->get('/teach')->assertOk()->assertInertia(fn ($p) => $p->component('teach/Apply')->where('kind', 'mentor'));
    app('auth')->forgetGuards();

    // A paid mentor needs a rate inside HQ's range; a volunteer has none.
    $this->putJson('/api/v1/teacher/profile', ['volunteer' => false, 'hourly_rate' => 5] + $this->profile, $h)->assertUnprocessable()->assertJsonValidationErrors('hourly_rate');
    $this->putJson('/api/v1/teacher/profile', ['areas' => ['nonsense']] + $this->profile, $h)->assertUnprocessable();
    $this->putJson('/api/v1/teacher/profile', ['hourly_rate' => 300] + $this->profile, $h)->assertOk()->assertJsonPath('data.profile.volunteer', true)->assertJsonPath('data.profile.hourly_rate', null);
    $this->post('/api/v1/teacher/documents/sace', ['file' => UploadedFile::fake()->create('s.pdf', 10, 'application/pdf')], $h + ['Accept' => 'application/json'])->assertNotFound();
    foreach (['id_document', 'police_clearance', 'experience'] as $k) {
        $this->post("/api/v1/teacher/documents/{$k}", ['file' => UploadedFile::fake()->create("{$k}.pdf", 100, 'application/pdf')], $h + ['Accept' => 'application/json'])->assertCreated();
    }
    $this->postJson('/api/v1/teacher/submit', [], $h)->assertOk()->assertJsonPath('data.profile.status', 'submitted');
    // Mentors never get Help Now duty.
    $this->getJson('/api/v1/teacher/duty', $h)->assertForbidden();

    $p = TeacherProfile::query()->sole();
    [$admin, $secret] = staffWith2fa('hq_admin', 'admin@lumora.co.za');
    app('auth')->forgetGuards();
    signInHq($admin, $secret);
    $this->get('/hq/teachers?kind=mentor')->assertOk()->assertInertia(fn ($pg) => $pg->where('kind', 'mentor')->has('teachers', 1)->has('criteria', 3));
    $this->get('/hq/teachers')->assertInertia(fn ($pg) => $pg->has('teachers', 0)->where('kindCounts.mentor', 1));
    foreach (TeacherDocument::query()->get() as $d) {
        $this->put("/hq/teachers/documents/{$d->id}", ['status' => 'accepted'])->assertRedirect();
    }
    $this->put("/hq/teachers/{$p->id}/decision", ['decision' => 'approve'])->assertSessionHasErrors('decision'); // intro call not scored
    $this->put("/hq/teachers/{$p->id}/demo", ['scores' => ['safe' => 5, 'experience' => 4, 'communication' => 4]])->assertRedirect();
    $this->put("/hq/teachers/{$p->id}/decision", ['decision' => 'approve'])->assertRedirect()->assertSessionHasNoErrors();
    expect($p->refresh()->status)->toBe('approved')->and($u->refresh()->hasRole('mentor'))->toBeTrue();
    expect(DB::table('notifications')->where('user_id', $u->id)->where('channel', 'in_app')->latest('id')->value('title'))->toBe('You’re approved to mentor on Lumora');
});
