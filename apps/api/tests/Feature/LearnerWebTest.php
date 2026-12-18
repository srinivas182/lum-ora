<?php

use App\Domain\Avatar\AvatarCatalogue;
use App\Domain\Consent\ConsentLedger;
use App\Domain\Identity\ParentPinService;
use App\Jobs\BuildDataExport;
use App\Models\DataExportRequest;
use App\Models\LearnerProfile;
use Database\Seeders\AvatarItemSeeder;
use Database\Seeders\ConsentTextSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    seedRoles();
    enableMessaging();
    $this->seed([PlanSeeder::class, AvatarItemSeeder::class, ConsentTextSeeder::class]);
    $this->parent = parentUser(['phone' => '+27821234567']);
    $this->child = LearnerProfile::factory()->create(['guardian_user_id' => $this->parent->id, 'first_name' => 'Zinhle', 'date_of_birth' => now()->subYears(6)->toDateString()]);
    $this->web = ['Referer' => config('app.url')];
});

it('lets a parent open a child’s world on the website and locks grown-up pages until the PIN', function () {
    app(ParentPinService::class)->set($this->parent, '4826', null, true);
    $this->actingAs($this->parent);

    $this->get('/learn')->assertOk()->assertInertia(fn ($page) => $page->component('learn/Who')->has('account.learners', 1));
    $this->post("/learn/open/{$this->child->uuid}")->assertRedirect('/learn/home');
    $this->get('/learn/home')->assertOk()->assertInertia(fn ($page) => $page->component('learn/Home')->where('learner.uuid', $this->child->uuid)->where('ownLogin', false));
    foreach (['/learn/me', '/learn/avatar', '/learn/portfolio', '/learn/explore'] as $page) {
        $this->get($page)->assertOk();
    }

    // Grown-up pages and family settings are locked while the child is learning.
    $this->get('/parent')->assertRedirect('/learn/home');
    $this->getJson("/api/v1/learners/{$this->child->uuid}/consents", $this->web)->assertForbidden();
    $this->getJson("/api/v1/learners/{$this->child->uuid}/avatar", $this->web)->assertOk();

    $this->post('/learn/leave', ['pin' => '1111'])->assertSessionHasErrors('pin');
    $this->post('/learn/leave', ['pin' => '4826', 'to' => 'parent'])->assertRedirect('/parent');
    $this->get('/parent')->assertOk();
});

it('lets a parent who forgot the PIN leave with a code and a new PIN', function () {
    app(ParentPinService::class)->set($this->parent, '4826', null, true);
    $this->actingAs($this->parent)->post("/learn/open/{$this->child->uuid}");

    $challenge = $this->postJson('/api/v1/me/pin/forgot', [], $this->web)->assertCreated()->json('challenge_id');
    $token = $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $challenge, 'code' => lastSentCode()])->json('verification_token');

    $this->post('/learn/leave', ['verification_token' => $token, 'new_pin' => '7391', 'new_pin_confirmation' => '7391', 'to' => 'parent'])->assertRedirect('/parent');
    app(ParentPinService::class)->check($this->parent->refresh(), '7391');
    expect(true)->toBeTrue();
});

it('resets a forgotten PIN in the app with a code to the parent', function () {
    app(ParentPinService::class)->set($this->parent, '4826', null, true);
    $token = $this->parent->createToken('phone', ['guardian'])->plainTextToken;

    $challenge = $this->withToken($token)->postJson('/api/v1/me/pin/forgot')->assertCreated()->assertJsonPath('code_length', 6)->json('challenge_id');
    $verified = $this->postJson('/api/v1/auth/otp/verify', ['challenge_id' => $challenge, 'code' => lastSentCode()])->json('verification_token');
    $this->withToken($token)->postJson('/api/v1/me/pin', ['pin' => '5182', 'pin_confirmation' => '5182', 'verification_token' => $verified])->assertOk();
    $this->withToken($token)->postJson('/api/v1/me/pin/verify', ['pin' => '5182'])->assertOk();
});

it('never opens another family’s child or a child world for strangers', function () {
    $other = parentUser(['phone' => '+27829876543']);
    $this->actingAs($other)->post("/learn/open/{$this->child->uuid}")->assertForbidden();
    $this->get('/learn/home')->assertRedirect('/learn');
});

it('lists closed profiles for restoring in the app', function () {
    $token = $this->parent->createToken('phone', ['guardian'])->plainTextToken;
    $this->withToken($token)->deleteJson("/api/v1/learners/{$this->child->uuid}", ['confirm_name' => 'Zinhle'])->assertOk();
    $this->withToken($token)->getJson('/api/v1/learners?closed=1')->assertJsonCount(1, 'data')->assertJsonPath('data.0.uuid', $this->child->uuid);
    $this->withToken($token)->getJson('/api/v1/learners')->assertJsonCount(0, 'data');
});

it('builds a readable PDF of the data export and a signed link for the app', function () {
    Storage::fake('local');
    $token = $this->parent->createToken('phone', ['guardian'])->plainTextToken;
    $this->withToken($token)->postJson("/api/v1/learners/{$this->child->uuid}/data-exports")->assertStatus(202);
    $export = DataExportRequest::first();
    (new BuildDataExport($export->id))->handle(app(ConsentLedger::class));
    expect(Storage::disk('local')->get("exports/{$export->id}.pdf"))->toStartWith('%PDF-1.4');

    $url = $this->withToken($token)->postJson("/api/v1/learners/{$this->child->uuid}/data-exports/{$export->id}/link", ['format' => 'pdf'])->assertOk()->json('url');
    $this->app['auth']->forgetGuards();
    $this->get($url)->assertOk()->assertHeader('content-disposition', 'attachment; filename=lumora-Zinhle-data.pdf');
    $this->get(URL::route('exports.signed', ['export' => $export->id, 'format' => 'pdf']))->assertForbidden();
});

it('stores avatar poses and rejects unknown ones', function () {
    $kid = $this->parent->createToken('kid', ['learner:'.$this->child->uuid])->plainTextToken;
    $choice = AvatarCatalogue::DEFAULT_CHOICE;
    $this->withToken($kid)->putJson("/api/v1/learners/{$this->child->uuid}/avatar", ['choice' => ['pose' => 'wave'] + $choice])->assertOk()->assertJsonPath('data.choice.pose', 'wave');
    $this->withToken($kid)->putJson("/api/v1/learners/{$this->child->uuid}/avatar", ['choice' => ['pose' => 'dab'] + $choice])->assertJsonValidationErrors('choice.pose');
    $legacy = $choice;
    unset($legacy['pose']);
    $this->withToken($kid)->putJson("/api/v1/learners/{$this->child->uuid}/avatar", ['choice' => $legacy])->assertOk()->assertJsonPath('data.choice.pose', 'stand');
});
