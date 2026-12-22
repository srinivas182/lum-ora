<?php

use App\Domain\Identity\TwoFactor;
use App\Domain\Integrations\IntegrationCategory;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Platform\PlatformSettings;
use App\Models\IntegrationSetting;
use App\Models\LearnerProfile;
use App\Models\MessageLog;
use App\Models\StaffInvitation;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Spatie\Activitylog\Models\Activity;

beforeEach(fn () => seedRoles());

it('matches the RFC 6238 test vectors', function (int $time, string $code) {
    $secret = TwoFactor::base32Encode('12345678901234567890');
    expect(app(TwoFactor::class)->codeAt($secret, $time))->toBe($code);
})->with([[59, '287082'], [1111111109, '081804'], [1111111111, '050471'], [1234567890, '005924'], [2000000000, '279037']]);

it('accepts each authenticator code once only', function () {
    [$user, $secret] = staffWith2fa();
    $tf = app(TwoFactor::class);
    $code = $tf->codeAt($secret, time());

    expect($tf->verify($user, $secret, $code))->toBeTrue()
        ->and($tf->verify($user, $secret, $code))->toBeFalse()
        ->and($tf->verify($user, $secret, '000000'))->toBeFalse();
});

it('needs a password and an authenticator code to enter HQ', function () {
    [$user, $secret] = staffWith2fa();

    $this->get('/hq')->assertRedirect('/hq/sign-in');
    $this->post('/hq/sign-in', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
    $this->post('/hq/sign-in', ['email' => $user->email, 'password' => 'staff-passphrase-1'])->assertRedirect('/hq/two-factor');
    $this->get('/hq')->assertRedirect('/hq/sign-in'); // not signed in until the code is entered

    $this->post('/hq/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
    $this->post('/hq/two-factor', ['code' => app(TwoFactor::class)->codeAt($secret, time())])->assertRedirect('/hq');
    $this->get('/hq')->assertOk()->assertInertia(fn ($page) => $page->component('hq/Dashboard')->has('stats'));
});

it('accepts a recovery code once', function () {
    [$user] = staffWith2fa();
    $this->post('/hq/sign-in', ['email' => $user->email, 'password' => 'staff-passphrase-1']);
    $this->post('/hq/two-factor', ['recovery_code' => 'aaaa-bbbb'])->assertRedirect('/hq');
    expect($user->refresh()->two_factor_recovery_codes)->toBe([]);
});

it('keeps parents out of HQ and staff out of the parent portal', function () {
    $parent = parentUser(['email' => 'p@example.co.za', 'password' => 'parent-passphrase']);
    $this->post('/hq/sign-in', ['email' => 'p@example.co.za', 'password' => 'parent-passphrase'])->assertSessionHasErrors('email');

    $this->actingAs($parent)->get('/hq')->assertRedirect('/hq/sign-in');

    [$staff] = staffWith2fa();
    $this->postJson('/session', ['identifier' => $staff->email, 'password' => 'staff-passphrase-1'])->assertJsonValidationErrors('identifier');
});

it('enrols two-factor sign-in through an invitation, then shows recovery codes once', function () {
    Http::fake();
    [$admin, $secret] = staffWith2fa();
    signInHq($admin, $secret);

    $this->post('/hq/staff/invitations', ['email' => 'Support@Lumora.co.za', 'role' => 'support'])->assertSessionHas('invite_url');
    $url = session('invite_url');
    $token = basename($url);
    $this->post('/hq/sign-out');

    $this->get("/hq/invite/{$token}")->assertInertia(fn ($page) => $page->component('hq/AcceptInvite')->where('invitation.email', 'support@lumora.co.za'));
    $this->post("/hq/invite/{$token}", ['name' => 'Sam Support', 'password' => 'a-good-passphrase', 'password_confirmation' => 'a-good-passphrase'])
        ->assertRedirect('/hq/two-factor/setup');

    $setup = $this->get('/hq/two-factor/setup')->assertInertia(fn ($page) => $page->component('hq/TwoFactorSetup')->has('uri'));
    $newSecret = str_replace(' ', '', $setup->viewData('page')['props']['secret']);

    $this->post('/hq/two-factor/setup', ['code' => '123'])->assertSessionHasErrors('code');
    $this->post('/hq/two-factor/setup', ['code' => app(TwoFactor::class)->codeAt($newSecret, time())])
        ->assertInertia(fn ($page) => $page->component('hq/RecoveryCodes')->has('codes', 10));

    $support = User::where('email', 'support@lumora.co.za')->first();
    expect($support->hasRole('support'))->toBeTrue()->and($support->two_factor_confirmed_at)->not->toBeNull();

    // Support sees Families and their own audit entries, but not Integrations, Staff or Settings.
    $this->get('/hq/families')->assertOk();
    $this->get('/hq/integrations')->assertForbidden();
    $this->get('/hq/staff')->assertForbidden();
    $this->get('/hq/settings')->assertForbidden();
    $this->get('/hq/audit')->assertInertia(fn ($page) => $page->where('entries.data', fn ($rows) => collect($rows)->every(fn ($r) => $r['by'] === 'Sam Support')));

    $this->get("/hq/invite/{$token}")->assertInertia(fn ($page) => $page->where('invitation', null)); // single use
});

it('expires invitations after 72 hours', function () {
    [$admin, $secret] = staffWith2fa();
    signInHq($admin, $secret);
    $this->post('/hq/staff/invitations', ['email' => 'late@lumora.co.za', 'role' => 'content_editor']);
    $token = basename(session('invite_url'));

    $this->travel(73)->hours();
    $this->get("/hq/invite/{$token}")->assertInertia(fn ($page) => $page->where('invitation', null));
    expect(StaffInvitation::first()->status())->toBe('expired');
});

it('protects the last admin and lets an admin deactivate staff', function () {
    [$admin, $secret] = staffWith2fa();
    [$other] = staffWith2fa('support', 'sam@lumora.co.za');
    signInHq($admin, $secret);

    $this->patch("/hq/staff/{$admin->id}", ['role' => 'support'])->assertSessionHasErrors('staff');
    $this->patch("/hq/staff/{$other->id}", ['active' => false])->assertSessionHas('status');
    expect($other->refresh()->status)->toBe('inactive');
    $this->post('/hq/sign-out');

    $this->post('/hq/sign-in', ['email' => 'sam@lumora.co.za', 'password' => 'staff-passphrase-1'])->assertSessionHasErrors('email');
});

it('configures, tests, sends a test message and sets a primary provider from HQ', function () {
    Http::fake([
        'api.bulksms.com/v1/profile' => Http::response(['credits' => ['balance' => 100]]),
        'api.bulksms.com/v1/messages' => Http::response([['id' => 'b-1']], 201),
    ]);
    [$admin, $secret] = staffWith2fa();
    signInHq($admin, $secret);

    $this->put('/hq/integrations/bulksms', ['enabled' => true, 'mode' => 'test', 'values' => ['token_id' => 'tid', 'token_secret' => 'super-secret']])->assertSessionHas('status');
    $page = $this->get('/hq/integrations')->assertOk();
    expect(json_encode($page->viewData('page')['props']))->not->toContain('super-secret');

    $this->post('/hq/integrations/bulksms/primary')->assertSessionHasErrors('provider'); // must pass a test first
    $this->post('/hq/integrations/bulksms/test')->assertSessionHas('status');
    $this->post('/hq/integrations/bulksms/primary')->assertSessionHas('status');
    expect(app(IntegrationManager::class)->primary(IntegrationCategory::Sms)?->provider)->toBe('bulksms');

    $sent = $this->postJson('/hq/integrations/bulksms/send-test', ['to' => '082 123 4567'])->assertOk()->assertJson(['status' => 'sent', 'to' => '+27 82 ••• 4567']);
    $this->getJson('/hq/integrations/messages/'.$sent->json('id'))->assertOk()->assertJson(['status' => 'sent']);
    $this->postJson('/hq/integrations/bulksms/send-test', ['to' => 'someone@example.co.za'])->assertJsonValidationErrors('to');

    // Leaving the secret blank keeps it.
    $this->put('/hq/integrations/bulksms', ['enabled' => true, 'mode' => 'live', 'values' => ['token_id' => 'tid2', 'token_secret' => '']]);
    expect(app(IntegrationManager::class)->credentials('bulksms'))->toBe(['token_id' => 'tid2', 'token_secret' => 'super-secret']);

    $events = Activity::where('log_name', 'integrations')->pluck('event')->all();
    expect($events)->toContain('saved', 'tested', 'made_primary', 'test_message_sent')
        ->and(json_encode(Activity::all()->pluck('properties')))->not->toContain('super-secret');
});

it('shows the audit log with filters', function () {
    [$admin, $secret] = staffWith2fa();
    signInHq($admin, $secret);

    $this->get('/hq/audit?area=auth')->assertOk()
        ->assertInertia(fn ($page) => $page->component('hq/Audit')->where('entries.data.0.area', 'auth')->where('entries.data.0.event', 'login'));
});

it('looks up a family for support and audits the lookup', function () {
    $parent = parentUser(['phone' => '+27821234567']);
    LearnerProfile::factory()->create(['guardian_user_id' => $parent->id, 'first_name' => 'Thabo', 'date_of_birth' => now()->subYears(11)->toDateString()]);
    [$support, $secret] = staffWith2fa('support', 'sam@lumora.co.za');
    signInHq($support, $secret);

    $this->get('/hq/families?q=0821234567')->assertInertia(fn ($page) => $page
        ->where('result.parent.phone', '+27 82 ••• 4567')
        ->where('result.learners.0.world', 'Sunrise Trail'));
    expect(Activity::where('event', 'family_lookup')->first()->properties['query'])->toBe('+27 82 ••• 4567');
});

it('edits platform settings within their limits', function () {
    [$admin, $secret] = staffWith2fa();
    signInHq($admin, $secret);

    $this->put('/hq/settings', ['max_learners_per_guardian' => 50, 'reconsent_grace_days' => 90, 'parent_session_idle_minutes' => 120, 'staff_session_idle_minutes' => 30, 'price_change_notice_days' => 30, 'payment_grace_days' => 7, 'refund_window_days' => 7, 'ai_monthly_budget_usd' => 300, 'content_items_per_topic' => 40, 'content_review_threshold' => 4, 'mastery_confident_percent' => 80, 'mastery_check_percent' => 70, 'mastery_test_percent' => 85, 'mastery_spaced_days' => 7, 'mastery_review_weeks' => 8, 'weekly_summary_hour' => 18, 'strength_weight_activity' => 100, 'strength_weight_mastery' => 60, 'strength_weight_spark' => 40, 'strength_weight_challenge' => 100, 'strength_weight_game' => 30, 'break_minutes_little' => 15, 'break_minutes_rising' => 25, 'break_minutes_future' => 40, 'strength_half_life_months' => 12, 'careers_recheck_months' => 12, 'career_video_monthly_cap' => 20, 'career_video_cost_cents' => 200, 'teacher_rate_min' => 150, 'teacher_rate_max' => 600, 'teacher_commission_percent' => 20, 'help_now_price' => 60, 'shadowing_min_age' => 14, 'internship_min_age' => 15])
        ->assertSessionHasErrors('max_learners_per_guardian');
    $this->put('/hq/settings', ['max_learners_per_guardian' => 6, 'reconsent_grace_days' => 60, 'parent_session_idle_minutes' => 120, 'staff_session_idle_minutes' => 30, 'price_change_notice_days' => 30, 'payment_grace_days' => 7, 'refund_window_days' => 7, 'ai_monthly_budget_usd' => 300, 'content_items_per_topic' => 40, 'content_review_threshold' => 4, 'mastery_confident_percent' => 80, 'mastery_check_percent' => 70, 'mastery_test_percent' => 85, 'mastery_spaced_days' => 7, 'mastery_review_weeks' => 8, 'weekly_summary_hour' => 18, 'strength_weight_activity' => 100, 'strength_weight_mastery' => 60, 'strength_weight_spark' => 40, 'strength_weight_challenge' => 100, 'strength_weight_game' => 30, 'break_minutes_little' => 15, 'break_minutes_rising' => 25, 'break_minutes_future' => 40, 'strength_half_life_months' => 12, 'careers_recheck_months' => 12, 'career_video_monthly_cap' => 20, 'career_video_cost_cents' => 200, 'teacher_rate_min' => 150, 'teacher_rate_max' => 600, 'teacher_commission_percent' => 20, 'help_now_price' => 60, 'shadowing_min_age' => 14, 'internship_min_age' => 15])
        ->assertSessionHas('status');
    expect(app(PlatformSettings::class)->int('max_learners_per_guardian'))->toBe(6);
});

it('signs staff out after 30 minutes without activity', function () {
    [$admin, $secret] = staffWith2fa();
    signInHq($admin, $secret);
    $this->get('/hq')->assertOk();

    $this->travel(31)->minutes();
    $this->get('/hq')->assertRedirect('/hq/sign-in');
});

it('creates the first HQ admin from the server console only', function () {
    $this->artisan('lumora:hq-admin', ['email' => 'founder@lumora.co.za'])->assertSuccessful();
    $user = User::where('email', 'founder@lumora.co.za')->first();
    expect($user->hasRole('hq_admin'))->toBeTrue()->and($user->two_factor_confirmed_at)->toBeNull();
});

it('never sends provider secrets to the browser', function () {
    IntegrationSetting::query()->delete();
    app(IntegrationManager::class)->save('whatsapp_cloud', ['phone_number_id' => '1', 'business_account_id' => '2', 'access_token' => 'EAAG-top-secret', 'app_secret' => 'app-secret-x', 'verify_token' => 'verify-x'], true);
    [$admin, $secret] = staffWith2fa();
    signInHq($admin, $secret);

    $props = json_encode($this->get('/hq/integrations')->viewData('page')['props']);
    expect($props)->not->toContain('EAAG-top-secret')->not->toContain('app-secret-x')->toContain('"is_set":true');
});

it('records the message log for test messages without the body', function () {
    Http::fake(['*' => Http::response([['id' => 'b-9']], 201)]);
    app(IntegrationManager::class)->save('bulksms', ['token_id' => 'a', 'token_secret' => 'b'], true);
    [$admin, $secret] = staffWith2fa();
    signInHq($admin, $secret);

    $this->postJson('/hq/integrations/bulksms/send-test', ['to' => '0821234567'])->assertOk();
    expect(MessageLog::first()->toArray())->not->toHaveKey('body')->and(MessageLog::first()->purpose)->toBe('test');
});
