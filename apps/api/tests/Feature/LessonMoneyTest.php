<?php

use App\Domain\Integrations\IntegrationManager;
use App\Domain\Lessons\LessonMoney;
use App\Domain\Wallet\FamilyWallet;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Lesson;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class]);
    $this->tUser = User::factory()->create(['name' => 'Nomsa']);
    $this->tUser->assignRole('teacher');
    $this->teacher = TeacherProfile::query()->create(['user_id' => $this->tUser->id, 'status' => 'approved', 'display_name' => 'Ms Nomsa', 'subjects' => ['MATH'], 'grades' => ['11'], 'languages' => ['en'], 'hourly_rate' => 300]);
    $this->th = ['Authorization' => 'Bearer '.$this->tUser->createToken('t', ['teacher'])->plainTextToken];
    $this->parent = parentUser(['email' => 'mom@example.co.za']);
    $this->teen = LearnerProfile::factory()->aged(16)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '11')->value('id'), 'onboarded_at' => now()]);
    $this->teenH = ['Authorization' => 'Bearer '.$this->parent->createToken('k1', ['learner:'.$this->teen->uuid])->plainTextToken];
    $this->parentH = ['Authorization' => 'Bearer '.$this->parent->createToken('g', ['guardian'])->plainTextToken];
    $this->wallet = app(FamilyWallet::class);
    $this->money = app(LessonMoney::class);
    $this->lesson = function (string $start, int $price = 30000): Lesson {
        $l = Lesson::query()->create(['teacher_profile_id' => $this->teacher->id, 'learner_profile_id' => $this->teen->id, 'booked_by_user_id' => $this->parent->id, 'payer_user_id' => $this->parent->id,
            'subject_id' => Subject::where('code', 'MATH')->value('id'), 'starts_at' => Carbon::parse($start), 'minutes' => 60, 'price_cents' => $price, 'commission_percent' => 20, 'status' => 'confirmed']);
        $this->wallet->add($this->parent, $price, 'topup', null, null, 'seed');
        $this->wallet->hold($this->parent, $l);

        return $l->refresh();
    };
});

afterEach(fn () => Carbon::setTestNow());

it('opens a 48-hour window after the lesson and then releases it to the teacher, less commission', function () {
    Carbon::setTestNow('2027-02-04 12:00:00');
    $l = ($this->lesson)('2027-02-04 06:00:00');
    expect($this->money->sweep())->toBe(['completed' => 1, 'released' => 0]);
    expect($l->refresh()->status)->toBe('completed')->and($l->dispute_until->toDateTimeString())->toBe('2027-02-06 07:00:00');
    Carbon::setTestNow('2027-02-06 08:00:00');
    expect($this->money->sweep()['released'])->toBe(1);
    expect($l->refresh()->status)->toBe('released')->and($this->money->net($l))->toBe(24000);
    expect($this->getJson('/api/v1/teacher/earnings', $this->th)->assertOk()->json('data.released_cents'))->toBe(24000);
});

it('refunds when the learner joined and the teacher never did', function () {
    Carbon::setTestNow('2027-02-04 12:00:00');
    $l = ($this->lesson)('2027-02-04 06:00:00');
    $l->forceFill(['learner_joined_at' => '2027-02-04 06:01:00'])->save();
    $this->money->sweep();
    expect($l->refresh()->status)->toBe('refunded')->and($this->wallet->balance($this->parent))->toBe(30000);
});

it('lets the family question a lesson within 48 hours and HQ settle it', function () {
    Carbon::setTestNow('2027-02-04 12:00:00');
    $l = ($this->lesson)('2027-02-04 06:00:00');
    $this->money->sweep();
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/lessons/{$l->uuid}/dispute", ['reason' => 'short'], $this->parentH)->assertUnprocessable();
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/lessons/{$l->uuid}/dispute", ['reason' => 'The teacher left after 20 minutes.'], $this->parentH)->assertOk()->assertJsonPath('data.status', 'disputed');
    Carbon::setTestNow('2027-02-07 08:00:00');
    expect($this->money->sweep()['released'])->toBe(0); // disputed lessons wait for HQ

    [$admin, $secret] = staffWith2fa('hq_admin', 'admin@lumora.co.za');
    app('auth')->forgetGuards();
    signInHq($admin, $secret);
    $this->get('/hq/lessons')->assertOk()->assertInertia(fn ($p) => $p->component('hq/Lessons')->where('disputes.0.dispute_reason', 'The teacher left after 20 minutes.'));
    $this->put("/hq/lessons/{$l->uuid}/resolve", ['outcome' => 'refund'])->assertSessionHasErrors('note');
    $this->put("/hq/lessons/{$l->uuid}/resolve", ['outcome' => 'refund', 'note' => 'Recording confirms an early exit.'])->assertRedirect();
    expect($l->refresh()->status)->toBe('refunded')->and($this->wallet->balance($this->parent))->toBe(30000);
});

it('builds monthly payouts, exports them for the bank and marks them paid', function () {
    Carbon::setTestNow('2027-02-10 12:00:00');
    foreach (['2027-02-03 06:00:00', '2027-02-05 06:00:00'] as $at) {
        ($this->lesson)($at)->forceFill(['status' => 'released', 'released_at' => now()])->save();
    }
    $this->putJson('/api/v1/teacher/bank', ['holder' => 'N Dube', 'bank' => 'Capitec', 'branch_code' => '470010', 'account_type' => 'savings', 'account_number' => '12'], $this->th)->assertUnprocessable();
    $this->putJson('/api/v1/teacher/bank', ['holder' => 'N Dube', 'bank' => 'Capitec', 'branch_code' => '470010', 'account_type' => 'savings', 'account_number' => '1234567890'], $this->th)
        ->assertOk()->assertJsonPath('data.bank.last4', '7890');
    expect(DB::table('teacher_bank_accounts')->value('account_number_encrypted'))->not->toContain('1234567890');

    Carbon::setTestNow('2027-03-01 06:00:00');
    expect($this->money->buildPayouts())->toBe(1);
    $p = DB::table('teacher_payouts')->sole();
    expect($p)->month->toBe('2027-02')->lessons->toBe(2)->gross_cents->toBe(60000)->commission_cents->toBe(12000)->net_cents->toBe(48000);
    expect($this->money->buildPayouts())->toBe(0); // nothing new

    [$admin, $secret] = staffWith2fa('hq_admin', 'admin@lumora.co.za');
    signInHq($admin, $secret);
    $csv = $this->get('/hq/payouts/2027-02.csv')->assertOk()->getContent();
    expect($csv)->toContain('1234567890')->toContain('480.00')->toContain('Lumora 2027-02');
    $this->put("/hq/payouts/{$p->id}/paid", ['reference' => 'EFT-0301'])->assertRedirect();
    expect(DB::table('teacher_payouts')->value('status'))->toBe('paid');
    expect(DB::table('notifications')->where('user_id', $this->tUser->id)->where('channel', 'in_app')->orderByDesc('id')->value('title'))->toBe('Your Lumora payout is on its way');
    expect(DB::table('activity_log')->where('event', 'teacher_payouts_exported')->exists())->toBeTrue();
});

it('tops up the wallet through Yoco, credited once from the signed webhook', function () {
    app(IntegrationManager::class)->save('yoco', ['public_key' => 'pk', 'secret_key' => 'sk_test_y', 'webhook_secret' => 'whsec_'.base64_encode('k')], true);
    Http::fake(['payments.yoco.com/api/checkouts' => Http::response(['id' => 'ch_t', 'redirectUrl' => 'https://c.yoco.com/t'])]);
    $w = $this->getJson('/api/v1/me/wallet', $this->parentH)->assertOk()->json('data');
    expect($w['gateways'])->toBe(['yoco'])->and($w['balance_cents'])->toBe(0);
    $this->postJson('/api/v1/me/wallet/topups', ['amount_cents' => 1000, 'gateway' => 'yoco'], $this->parentH)->assertUnprocessable();
    $this->postJson('/api/v1/me/wallet/topups', ['amount_cents' => 20000, 'gateway' => 'yoco', 'return_url' => 'https://evil.example/x'], $this->parentH)->assertOk()->assertJsonPath('data.url', 'https://c.yoco.com/t');
    $t = DB::table('wallet_topups')->sole();
    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/checkouts') && $r['metadata']['topup_id'] === (string) $t->id && ! str_contains($r['successUrl'], 'evil'));
    $event = ['id' => 'evt_t1', 'type' => 'payment.succeeded', 'payload' => ['id' => 'p_t1', 'amount' => 20000, 'metadata' => ['topup_id' => (string) $t->id]]];
    [$json, $headers] = yocoHook('whsec_'.base64_encode('k'), $event);
    $this->call('POST', '/api/v1/webhooks/yoco', [], [], [], $headers, $json)->assertOk();
    $this->call('POST', '/api/v1/webhooks/yoco', [], [], [], $headers, $json)->assertOk(); // replay
    expect($this->wallet->balance($this->parent))->toBe(20000)->and(DB::table('wallet_topups')->value('status'))->toBe('paid');
    $this->getJson('/api/v1/me/wallet', $this->teenH)->assertForbidden();
});

it('tops up through Paystack and lets HQ record an EFT', function () {
    app(IntegrationManager::class)->save('paystack', ['public_key' => 'pk', 'secret_key' => 'sk_test_secret'], true);
    Http::fake(['api.paystack.co/transaction/initialize' => Http::response(['data' => ['authorization_url' => 'https://checkout.paystack.com/abc']])]);
    $this->postJson('/api/v1/me/wallet/topups', ['amount_cents' => 50000, 'gateway' => 'paystack'], $this->parentH)->assertOk();
    $t = DB::table('wallet_topups')->sole();
    $body = json_encode(['event' => 'charge.success', 'data' => ['id' => 99, 'reference' => 'lum-top-'.$t->id.'-x', 'amount' => 50000, 'metadata' => ['topup_id' => $t->id]]]);
    $this->call('POST', '/api/v1/webhooks/paystack', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PAYSTACK_SIGNATURE' => hash_hmac('sha512', $body, 'sk_test_secret')], $body)->assertOk();
    expect($this->wallet->balance($this->parent))->toBe(50000);

    [$admin, $secret] = staffWith2fa('hq_admin', 'admin@lumora.co.za');
    signInHq($admin, $secret);
    $this->post('/hq/wallet/credit', ['contact' => 'mom@example.co.za', 'amount' => '150', 'reference' => 'EFT FNB 22 Dec'])->assertRedirect();
    expect($this->wallet->balance($this->parent))->toBe(65000);
});
