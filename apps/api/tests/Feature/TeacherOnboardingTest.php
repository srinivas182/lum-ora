<?php

use App\Models\TeacherDocument;
use App\Models\TeacherProfile;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class]);
    $this->teacher = User::factory()->create(['email' => 'teacher@example.co.za', 'phone' => '+27820001111', 'name' => 'Nomsa Dube']);
    $this->teacher->assignRole('teacher');
    $this->h = ['Authorization' => 'Bearer '.$this->teacher->createToken('app', ['teacher'])->plainTextToken];
    $this->profile = ['display_name' => 'Ms Nomsa Dube', 'bio' => 'Maths teacher for 8 years in Soweto.', 'subjects' => ['MATH', 'PHYS_SCI'], 'grades' => ['10', '11', '12'],
        'languages' => ['en', 'zu'], 'province' => 'GP', 'hourly_rate' => 300, 'sace_number' => '1234567', 'demo_url' => 'https://www.youtube.com/watch?v=abc123', 'demo_notes' => 'Grade 11 trig'];
    $this->complete = function (): void {
        $this->putJson('/api/v1/teacher/profile', $this->profile, $this->h)->assertOk();
        foreach (['id_document', 'qualification', 'sace', 'police_clearance'] as $k) {
            $this->post("/api/v1/teacher/documents/{$k}", ['file' => UploadedFile::fake()->create("{$k}.pdf", 200, 'application/pdf')], $this->h + ['Accept' => 'application/json'])->assertCreated();
        }
    };
});

it('signs teachers up with their own role and sends them to the teacher portal', function () {
    enableMessaging();
    $token = verifiedToken('082 000 2222', 'sign_up');
    $this->postJson('/api/v1/auth/register', ['verification_token' => $token, 'name' => 'Sipho K', 'accept_terms' => true, 'role' => 'teacher'])->assertCreated();
    $u = User::query()->where('phone', '+27820002222')->sole();
    expect($u->hasRole('teacher'))->toBeTrue()->and($u->hasRole('parent'))->toBeFalse();
    expect(DB::table('personal_access_tokens')->where('tokenable_id', $u->id)->value('abilities'))->toBe('["teacher"]');

    // Teachers sign in on the website and land in the teacher portal.
    $this->actingAs($u, 'web')->get('/teach')->assertOk()->assertInertia(fn ($p) => $p->component('teach/Apply'));
});

it('builds an application, keeps documents encrypted, and only submits when complete', function () {
    $this->getJson('/api/v1/teacher/profile', $this->h)->assertOk()->assertJsonPath('data.profile.status', 'draft')->assertJsonPath('data.options.rate.min', 150);
    $this->putJson('/api/v1/teacher/profile', ['hourly_rate' => 5000] + $this->profile, $this->h)->assertUnprocessable()->assertJsonValidationErrors('hourly_rate');
    $this->putJson('/api/v1/teacher/profile', ['sace_number' => 'ABC'] + $this->profile, $this->h)->assertUnprocessable();
    $this->postJson('/api/v1/teacher/submit', [], $this->h)->assertUnprocessable();

    ($this->complete)();
    $doc = TeacherDocument::query()->where('kind', 'sace')->sole();
    expect(Storage::disk('local')->get($doc->path))->not->toContain('%PDF'); // encrypted at rest
    $this->post('/api/v1/teacher/documents/passport_photo', ['file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], $this->h + ['Accept' => 'application/json'])->assertNotFound();
    $this->post('/api/v1/teacher/documents/id_document', ['file' => UploadedFile::fake()->create('x.exe', 10, 'application/octet-stream')], $this->h + ['Accept' => 'application/json'])->assertUnprocessable();

    $this->postJson('/api/v1/teacher/submit', [], $this->h)->assertOk()->assertJsonPath('data.profile.status', 'submitted');
    expect(DB::table('notifications')->where('user_id', $this->teacher->id)->where('type', 'teacher_application')->where('channel', 'in_app')->value('title'))->toBe('Application received');
    // After submitting, documents are locked and only bio, languages and rate change.
    $this->post('/api/v1/teacher/documents/sace', ['file' => UploadedFile::fake()->create('s.pdf', 10, 'application/pdf')], $this->h + ['Accept' => 'application/json'])->assertUnprocessable();
    $this->putJson('/api/v1/teacher/profile', ['subjects' => ['ACCOUNTING'], 'hourly_rate' => 350] + $this->profile, $this->h)->assertOk();
    expect(TeacherProfile::query()->sole())->subjects->toBe(['MATH', 'PHYS_SCI'])->hourly_rate->toBe(350);
});

it('lets HQ open documents, score the demo and approve only when everything is checked', function () {
    ($this->complete)();
    $this->postJson('/api/v1/teacher/submit', [], $this->h)->assertOk();
    $p = TeacherProfile::query()->sole();
    [$admin, $secret] = staffWith2fa('hq_admin', 'admin@lumora.co.za');
    app('auth')->forgetGuards();
    signInHq($admin, $secret);
    $this->get("/hq/teachers?t={$p->id}")->assertOk()->assertInertia(fn ($pg) => $pg->component('hq/Teachers')->where('current.user.phone', '+27820001111')->has('current.documents', 4));
    $doc = TeacherDocument::query()->where('kind', 'id_document')->sole();
    $this->get("/hq/teachers/documents/{$doc->id}")->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    expect(DB::table('activity_log')->where('event', 'teacher_document_viewed')->count())->toBe(1);

    $this->put("/hq/teachers/{$p->id}/decision", ['decision' => 'approve'])->assertSessionHasErrors('decision');
    foreach (TeacherDocument::query()->get() as $d) {
        $this->put("/hq/teachers/documents/{$d->id}", ['status' => 'accepted'])->assertRedirect();
    }
    $this->put("/hq/teachers/{$p->id}/decision", ['decision' => 'approve'])->assertSessionHasErrors('decision'); // demo not scored
    $this->put("/hq/teachers/{$p->id}/demo", ['scores' => ['knowledge' => 5, 'clarity' => 4, 'warmth' => 2, 'language' => 4]])->assertRedirect();
    $this->put("/hq/teachers/{$p->id}/decision", ['decision' => 'approve'])->assertSessionHasErrors('decision'); // a 2 blocks approval
    $this->put("/hq/teachers/{$p->id}/demo", ['scores' => ['knowledge' => 5, 'clarity' => 4, 'warmth' => 4, 'language' => 4], 'note' => 'Clear and kind.'])->assertRedirect();
    $this->put("/hq/teachers/{$p->id}/decision", ['decision' => 'changes'])->assertSessionHasErrors('note');
    $this->put("/hq/teachers/{$p->id}/decision", ['decision' => 'approve'])->assertRedirect();
    expect($p->refresh()->status)->toBe('approved')->and($p->decided_by_user_id)->toBe($admin->id);
    expect(DB::table('notifications')->where('user_id', $this->teacher->id)->where('channel', 'in_app')->orderByDesc('id')->value('title'))->toBe('You’re approved to teach on Lumora');
});

it('lets a rejected document be replaced after changes are requested', function () {
    ($this->complete)();
    $this->postJson('/api/v1/teacher/submit', [], $this->h)->assertOk();
    $p = TeacherProfile::query()->sole();
    [$admin, $secret] = staffWith2fa('hq_admin', 'admin@lumora.co.za');
    app('auth')->forgetGuards();
    signInHq($admin, $secret);
    $doc = TeacherDocument::query()->where('kind', 'police_clearance')->sole();
    $this->put("/hq/teachers/documents/{$doc->id}", ['status' => 'rejected'])->assertSessionHasErrors('note');
    $this->put("/hq/teachers/documents/{$doc->id}", ['status' => 'rejected', 'note' => 'Older than 6 months'])->assertRedirect();
    $this->put("/hq/teachers/{$p->id}/decision", ['decision' => 'changes', 'note' => 'Please upload a police clearance from the last 6 months.'])->assertRedirect();

    app('auth')->forgetGuards();
    $this->flushSession();
    $view = $this->getJson('/api/v1/teacher/profile', $this->h)->assertOk()->json('data.profile');
    expect($view['status'])->toBe('changes_requested')->and($view['missing'])->toBe(['Police clearance (SAPS) not older than 6 months']);
    $this->post('/api/v1/teacher/documents/police_clearance', ['file' => UploadedFile::fake()->create('new.pdf', 100, 'application/pdf')], $this->h + ['Accept' => 'application/json'])->assertCreated();
    $this->postJson('/api/v1/teacher/submit', [], $this->h)->assertOk();
});

it('keeps teacher routes to teachers and vetting to admin and support', function () {
    $parent = parentUser();
    $this->getJson('/api/v1/teacher/profile', ['Authorization' => 'Bearer '.$parent->createToken('g', ['guardian'])->plainTextToken])->assertForbidden();
    [$editor, $s] = staffWith2fa('content_editor', 'editor@lumora.co.za');
    signInHq($editor, $s);
    $this->get('/hq/teachers')->assertForbidden();
});
