<?php

use App\Domain\Consent\ConsentLedger;
use App\Domain\Consent\ConsentPurpose;
use App\Domain\Platform\PlatformSettings;
use App\Models\Consent;
use App\Models\ConsentText;
use App\Models\DataExportRequest;
use App\Models\LearnerProfile;
use App\Models\User;
use Database\Seeders\ConsentTextSeeder;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    seedRoles();
    enableMessaging();
    $this->parent = parentUser();
    $this->token = $this->parent->createToken('phone', ['guardian'])->plainTextToken;
});

/** Date of birth for someone who turns $age today minus $days. */
function bornYearsAgo(int $age, int $days = 0): string
{
    return now()->subYears($age)->subDays($days)->toDateString();
}

/** @return array<string, bool> */
function allConsents(bool $optional = true): array
{
    return collect(ConsentPurpose::cases())->mapWithKeys(fn ($p) => [$p->value => $p->isRequired() ? true : $optional])->all();
}

function addChild(string $name, string $dob, array $extra = []): TestResponse
{
    return test()->withToken(test()->token)->postJson('/api/v1/learners', $extra + ['first_name' => $name, 'date_of_birth' => $dob, 'consents' => allConsents()]);
}

it('adds siblings and puts each one in the right world', function () {
    addChild('Lwazi', bornYearsAgo(6))->assertCreated()->assertJsonPath('data.world.key', 'little')->assertJsonPath('data.world.name', 'Sunny Clay');
    addChild('Thabo', bornYearsAgo(11))->assertCreated()->assertJsonPath('data.world.key', 'rising');
    addChild('Amahle', bornYearsAgo(15))->assertCreated()->assertJsonPath('data.world.key', 'future')->assertJsonPath('data.can_have_own_login', true);

    $this->withToken($this->token)->getJson('/api/v1/learners')->assertOk()->assertJsonCount(3, 'data');
    $this->withToken($this->token)->getJson('/api/v1/auth/me')->assertJsonCount(3, 'data.learners');
});

it('stores the grade and home language', function () {
    $this->seed(CurriculumSeeder::class);
    addChild('Thabo', bornYearsAgo(11), ['grade_code' => '6', 'home_language' => 'zu'])
        ->assertCreated()->assertJsonPath('data.grade.code', '6')->assertJsonPath('data.home_language', 'zu');

    addChild('Sipho', bornYearsAgo(9), ['grade_code' => 'X9'])->assertJsonValidationErrors('grade_code');
});

it('accepts ages 1 to 18 only', function () {
    addChild('Baby', now()->subMonths(6)->toDateString())->assertJsonValidationErrors('date_of_birth');
    addChild('Future', now()->addDay()->toDateString())->assertJsonValidationErrors('date_of_birth');
    addChild('Adult', bornYearsAgo(19))->assertJsonValidationErrors('date_of_birth');
    addChild('Toddler', bornYearsAgo(1))->assertCreated();
    addChild('Matric', bornYearsAgo(18, 300))->assertCreated();
});

it('requires the account consent and records every purpose separately', function () {
    addChild('Thabo', bornYearsAgo(11), ['consents' => ['account' => false]])->assertJsonValidationErrors('consents.account');

    $uuid = addChild('Thabo', bornYearsAgo(11), ['consents' => ['account' => true, 'ai_tutor' => true]])->json('data.uuid');
    $learner = LearnerProfile::where('uuid', $uuid)->first();

    expect(Consent::where('learner_profile_id', $learner->id)->count())->toBe(count(ConsentPurpose::cases()))
        ->and(app(ConsentLedger::class)->current($learner))->toMatchArray(['account' => true, 'ai_tutor' => true, 'marketing' => false]);
});

it('warns about a possible duplicate and lets the parent confirm', function () {
    addChild('Thabo', bornYearsAgo(11))->assertCreated();
    addChild('thabo', bornYearsAgo(11))->assertStatus(409)->assertJson(['reason' => 'possible_duplicate']);
    addChild('Thabo', bornYearsAgo(11), ['confirm_duplicate' => true])->assertCreated();
});

it('limits children per parent to the HQ setting', function () {
    app(PlatformSettings::class)->set('max_learners_per_guardian', 2);
    addChild('A', bornYearsAgo(5))->assertCreated();
    addChild('B', bornYearsAgo(7))->assertCreated();
    addChild('C', bornYearsAgo(9))->assertJsonValidationErrors('first_name');
});

it('shows the Consent & Privacy Centre with draft wording and keeps full history', function () {
    $this->seed(ConsentTextSeeder::class);
    $uuid = addChild('Thabo', bornYearsAgo(11), ['consents' => allConsents(false)])->json('data.uuid');

    $this->withToken($this->token)->getJson("/api/v1/learners/{$uuid}/consents")->assertOk()
        ->assertJsonPath('policy_version', ConsentLedger::POLICY_VERSION)
        ->assertJsonPath('purposes.0.purpose', 'account')
        ->assertJsonPath('purposes.0.required', true)
        ->assertJsonPath('purposes.1.is_draft', true);

    $this->travel(1)->minutes();
    $this->withToken($this->token)->postJson("/api/v1/learners/{$uuid}/consents", ['purpose' => 'ai_tutor', 'granted' => true])->assertOk()
        ->assertJsonPath('purposes.1.granted', true);
    $this->travel(1)->minutes();
    $this->withToken($this->token)->postJson("/api/v1/learners/{$uuid}/consents", ['purpose' => 'ai_tutor', 'granted' => false])->assertOk();

    $history = $this->withToken($this->token)->getJson("/api/v1/learners/{$uuid}/consents/history")->assertOk()->json('data');
    expect(collect($history)->where('purpose', 'ai_tutor')->pluck('granted')->all())->toBe([false, true, false])
        ->and($history[0]['source'])->toBe('centre')
        ->and($history[0]['changed_by'])->toBe($this->parent->name);

    $this->withToken($this->token)->postJson("/api/v1/learners/{$uuid}/consents", ['purpose' => 'account', 'granted' => false])
        ->assertJsonValidationErrors('purpose');
});

it('keeps old-version consents during the grace period, then asks again', function () {
    $uuid = addChild('Thabo', bornYearsAgo(11))->json('data.uuid');
    $learner = LearnerProfile::where('uuid', $uuid)->first();
    Consent::query()->getQuery()->update(['policy_version' => '2026-01']); // pretend they were given under an older policy
    ConsentText::create(['policy_version' => ConsentLedger::POLICY_VERSION, 'purpose' => 'ai_tutor', 'locale' => 'en', 'title' => 't', 'body' => 'b', 'is_draft' => false, 'published_at' => now()]);
    $ledger = app(ConsentLedger::class);

    expect($ledger->needsReconsent($learner))->toBeTrue()->and($ledger->isGranted($learner, ConsentPurpose::AiTutor))->toBeTrue();
    $this->travel(91)->days();
    expect($ledger->isGranted($learner, ConsentPurpose::AiTutor))->toBeFalse()
        ->and($ledger->isGranted($learner, ConsentPurpose::Account))->toBeTrue();
});

it('blocks consent-gated routes until the parent allows the purpose', function () {
    Route::middleware(['api', 'auth:sanctum', 'consent:ai_tutor'])->get('/api/test/{learner}/ai', fn () => ['ok' => true]);
    $uuid = addChild('Thabo', bornYearsAgo(11), ['consents' => allConsents(false)])->json('data.uuid');

    $this->withToken($this->token)->getJson("/api/test/{$uuid}/ai")->assertForbidden()->assertJson(['reason' => 'consent_required']);
    $this->withToken($this->token)->postJson("/api/v1/learners/{$uuid}/consents", ['purpose' => 'ai_tutor', 'granted' => true]);
    $this->withToken($this->token)->getJson("/api/test/{$uuid}/ai")->assertOk();
});

it('closes a profile (withdrawing consent) and restores it within 30 days', function () {
    $uuid = addChild('Thabo', bornYearsAgo(11))->json('data.uuid');

    $this->withToken($this->token)->deleteJson("/api/v1/learners/{$uuid}", ['confirm_name' => 'wrong'])->assertJsonValidationErrors('confirm_name');
    $this->withToken($this->token)->deleteJson("/api/v1/learners/{$uuid}", ['confirm_name' => 'Thabo'])->assertOk();

    $learner = LearnerProfile::withTrashed()->where('uuid', $uuid)->first();
    expect($learner->trashed())->toBeTrue()->and(app(ConsentLedger::class)->isGranted($learner, ConsentPurpose::Account))->toBeFalse();
    $this->withToken($this->token)->getJson('/api/v1/learners')->assertJsonCount(0, 'data');

    $this->withToken($this->token)->postJson("/api/v1/learners/{$uuid}/restore")->assertOk();
    expect($learner->refresh()->trashed())->toBeFalse();

    $this->withToken($this->token)->deleteJson("/api/v1/learners/{$uuid}", ['confirm_name' => 'Thabo']);
    $this->travel(31)->days();
    $this->withToken($this->token)->postJson("/api/v1/learners/{$uuid}/restore")->assertJsonValidationErrors('learner');
});

it('gives a 13+ learner their own login and refuses it for under-13s', function () {
    $teen = addChild('Amahle', bornYearsAgo(15))->json('data.uuid');
    $child = addChild('Thabo', bornYearsAgo(12, 300))->json('data.uuid');

    $this->withToken($this->token)->postJson("/api/v1/learners/{$child}/login", ['destination' => '0831112222'])->assertJsonValidationErrors('learner');

    $start = $this->withToken($this->token)->postJson("/api/v1/learners/{$teen}/login", ['destination' => '0831112222'])->assertCreated();
    $this->withToken($this->token)->postJson("/api/v1/learners/{$teen}/login/confirm", ['challenge_id' => $start->json('challenge_id'), 'code' => lastSentCode()])
        ->assertOk()->assertJsonPath('data.has_own_login', true);

    // The teen signs in on their own phone and lands straight in their own profile.
    $code = verifiedToken('0831112222', 'sign_in');
    $login = $this->postJson('/api/v1/auth/login', ['verification_token' => $code])->assertOk()
        ->assertJsonPath('account.roles', ['learner'])->assertJsonPath('account.learners.0.uuid', $teen);

    // The teen cannot manage consents or other children.
    $this->withToken($login->json('token'))->getJson("/api/v1/learners/{$teen}")->assertOk();
    $this->withToken($login->json('token'))->postJson("/api/v1/learners/{$teen}/consents", ['purpose' => 'marketing', 'granted' => true])->assertForbidden();
    $this->withToken($login->json('token'))->getJson("/api/v1/learners/{$child}")->assertForbidden();

    // The parent removes the login; the teen's devices are signed out.
    $this->withToken($this->token)->deleteJson("/api/v1/learners/{$teen}/login")->assertOk()->assertJsonPath('data.has_own_login', false);
    expect(User::where('phone', '+27831112222')->exists())->toBeFalse();
});

it('opens a child session that can only see that child', function () {
    $lwazi = addChild('Lwazi', bornYearsAgo(6))->json('data.uuid');
    $thabo = addChild('Thabo', bornYearsAgo(11))->json('data.uuid');

    $child = $this->withToken($this->token)->postJson("/api/v1/learners/{$lwazi}/session", ['device_name' => 'Family tablet'])
        ->assertCreated()->assertJsonPath('learner.world.key', 'little')->json('token');

    $this->withToken($child)->getJson("/api/v1/learners/{$lwazi}")->assertOk();
    $this->withToken($child)->getJson("/api/v1/learners/{$thabo}")->assertForbidden();
    $this->withToken($child)->getJson('/api/v1/learners')->assertForbidden();
    $this->withToken($child)->patchJson("/api/v1/learners/{$lwazi}", ['first_name' => 'X'])->assertForbidden();
    $this->withToken($child)->getJson("/api/v1/learners/{$lwazi}/consents")->assertForbidden();
});

it('never lets one parent see another family', function () {
    $uuid = addChild('Thabo', bornYearsAgo(11))->json('data.uuid');
    $other = parentUser(['phone' => '+27830000001'])->createToken('x', ['guardian'])->plainTextToken;

    $this->withToken($other)->getJson("/api/v1/learners/{$uuid}")->assertForbidden();
    $this->withToken($other)->getJson("/api/v1/learners/{$uuid}/consents")->assertForbidden();
    $this->withToken($other)->deleteJson("/api/v1/learners/{$uuid}", ['confirm_name' => 'Thabo'])->assertForbidden();
});

it('sets, checks and locks the parent PIN', function () {
    $this->withToken($this->token)->postJson('/api/v1/me/pin', ['pin' => '1234', 'pin_confirmation' => '1234'])->assertJsonValidationErrors('pin');
    $this->withToken($this->token)->postJson('/api/v1/me/pin', ['pin' => '4826', 'pin_confirmation' => '4826'])->assertOk();
    $this->withToken($this->token)->postJson('/api/v1/me/pin', ['pin' => '7391', 'pin_confirmation' => '7391'])->assertJsonValidationErrors('current_pin');

    $this->withToken($this->token)->postJson('/api/v1/me/pin/verify', ['pin' => '4826'])->assertOk();
    foreach (range(1, 4) as $i) {
        $this->withToken($this->token)->postJson('/api/v1/me/pin/verify', ['pin' => '0000'])->assertStatus(422);
    }
    $this->withToken($this->token)->postJson('/api/v1/me/pin/verify', ['pin' => '0000'])->assertStatus(423);
    $this->withToken($this->token)->postJson('/api/v1/me/pin/verify', ['pin' => '4826'])->assertStatus(423);

    $this->travel(16)->minutes();
    $this->withToken($this->token)->postJson('/api/v1/me/pin/verify', ['pin' => '4826'])->assertOk();
});

it('resets a forgotten PIN with a fresh sign-in code', function () {
    $this->withToken($this->token)->postJson('/api/v1/me/pin', ['pin' => '4826', 'pin_confirmation' => '4826'])->assertOk();
    $verification = verifiedToken('0821234567', 'sign_in');

    $this->withToken($this->token)->postJson('/api/v1/me/pin', ['pin' => '7391', 'pin_confirmation' => '7391', 'verification_token' => $verification])->assertOk();
    $this->withToken($this->token)->postJson('/api/v1/me/pin/verify', ['pin' => '7391'])->assertOk();
});

it('lists signed-in devices and signs one out', function () {
    $tablet = $this->parent->createToken('Tablet', ['guardian']);

    $devices = $this->withToken($this->token)->getJson('/api/v1/me/devices')->assertOk()->json('data');
    expect($devices)->toHaveCount(2)->and(collect($devices)->firstWhere('current', true)['name'])->toBe('phone');

    $this->withToken($this->token)->deleteJson('/api/v1/me/devices/'.$tablet->accessToken->id)->assertOk();
    expect($this->parent->tokens()->count())->toBe(1);
});

it('exports a child’s data for the parent to download', function () {
    $uuid = addChild('Thabo', bornYearsAgo(11))->json('data.uuid');

    $export = $this->withToken($this->token)->postJson("/api/v1/learners/{$uuid}/data-exports")->assertStatus(202)->json();
    expect(DataExportRequest::find($export['id'])->status)->toBe('ready');

    $download = $this->withToken($this->token)->get("/api/v1/learners/{$uuid}/data-exports/{$export['id']}/download")->assertOk();
    $json = json_decode($download->streamedContent(), true);
    expect($json['profile']['first_name'])->toBe('Thabo')->and($json['consent_history'])->not->toBeEmpty()
        ->and($json['learning'])->toHaveKeys(['goals', 'subjects', 'topic_mastery', 'mastery_history', 'badges', 'coaching_sessions', 'checks_and_tests', 'answers', 'lum_ai_conversations', 'learning_days'])
        ->and($json['learning']['weekly_goal'])->toBe(3);

    $this->withToken($this->token)->postJson("/api/v1/learners/{$uuid}/data-exports")->assertStatus(429);
    $this->travel(8)->days();
    $this->withToken($this->token)->get("/api/v1/learners/{$uuid}/data-exports/{$export['id']}/download")->assertNotFound();
});

it('lets a teen invite a parent, who signs up and finds the child pre-filled', function () {
    Http::swap(new HttpFactory);
    enableMessaging();

    $this->postJson('/api/v1/parent-invitations', ['first_name' => 'Thabo', 'date_of_birth' => bornYearsAgo(10), 'parent_destination' => '0845556666'])
        ->assertJsonValidationErrors('date_of_birth');
    $this->postJson('/api/v1/parent-invitations', ['first_name' => 'Amahle', 'date_of_birth' => bornYearsAgo(15), 'parent_destination' => '0845556666'])
        ->assertCreated()->assertJson(['sent_to' => '+27 84 ••• 6666']);

    $sms = collect(Http::recorded())->first(fn ($pair) => str_contains($pair[0]->url(), 'bulksms'));
    preg_match('#/join/([A-Za-z0-9]{40})#', $sms[0]['body'], $m);
    $token = $m[1];

    $this->getJson("/api/v1/parent-invitations/{$token}")->assertOk()->assertJson(['first_name' => 'Amahle']);
    addChild('Amahle', bornYearsAgo(15), ['invitation_token' => $token])->assertCreated();
    $this->getJson("/api/v1/parent-invitations/{$token}")->assertNotFound();
});

it('adds School and Teacher interest to the waitlist', function () {
    $this->postJson('/api/v1/waitlist', ['role' => 'school', 'email' => 'Principal@School.co.za', 'organisation' => 'Soweto High'])->assertCreated();
    $this->postJson('/api/v1/waitlist', ['role' => 'school', 'email' => 'principal@school.co.za'])->assertCreated();
    $this->postJson('/api/v1/waitlist', ['role' => 'parent', 'email' => 'x@y.co'])->assertJsonValidationErrors('role');

    expect(DB::table('waitlist_entries')->count())->toBe(1);
});

it('removes a teen login automatically if the date of birth is corrected to under 13', function () {
    $teen = addChild('Amahle', bornYearsAgo(13))->json('data.uuid');
    $start = $this->withToken($this->token)->postJson("/api/v1/learners/{$teen}/login", ['destination' => '0831112222']);
    $this->withToken($this->token)->postJson("/api/v1/learners/{$teen}/login/confirm", ['challenge_id' => $start->json('challenge_id'), 'code' => lastSentCode()])->assertOk();

    $this->withToken($this->token)->patchJson("/api/v1/learners/{$teen}", ['date_of_birth' => bornYearsAgo(12)])->assertOk()->assertJsonPath('data.has_own_login', false);
});

it('serves the consent wording for sign-up screens', function () {
    $this->seed(ConsentTextSeeder::class);
    $this->getJson('/api/v1/consent-texts')->assertOk()->assertJsonCount(6, 'data')->assertJsonPath('data.0.purpose', 'account')->assertJsonPath('data.0.is_draft', true);
});
