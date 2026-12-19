<?php

use App\Domain\Consent\ConsentLedger;
use App\Domain\Consent\ConsentPurpose;
use App\Domain\Family\HomeTips;
use App\Domain\Integrations\IntegrationManager;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Topic;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, PlanSeeder::class]);
    $this->parent = parentUser();
    $this->g = ['Authorization' => 'Bearer '.$this->parent->createToken('phone', ['guardian'])->plainTextToken];
    $this->kid = LearnerProfile::factory()->aged(10)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '5')->value('id'), 'first_name' => 'Thabo']);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('device', ['learner:'.$this->kid->uuid])->plainTextToken];
});

it('stops new learning at bedtime and at the daily limit, on any device, but not for the parent', function () {
    $this->putJson("/api/v1/learners/{$this->kid->uuid}/controls", ['bedtime' => '20:00', 'daily_minutes' => 30, 'lum_enabled' => true], $this->g)->assertOk()->assertJsonPath('data.bedtime', '20:00');
    $this->putJson("/api/v1/learners/{$this->kid->uuid}/controls", ['daily_minutes' => 5], $this->g)->assertUnprocessable();
    $this->putJson("/api/v1/learners/{$this->kid->uuid}/controls", ['bedtime' => '21:00'], $this->child)->assertForbidden();

    $topic = Topic::query()->first() ?? null;
    $coach = fn (array $h) => $this->postJson("/api/v1/learners/{$this->kid->uuid}/lum/messages", ['text' => 'hi'], $h);

    Date::setTestNow('2027-03-10 19:30:00'); // 21:30 SAST: after bedtime
    $coach($this->child)->assertStatus(423)->assertJsonPath('reason', 'rest')->assertJsonPath('rest.reason', 'bedtime');
    expect($this->getJson("/api/v1/learners/{$this->kid->uuid}/home", $this->child)->json('data.rest.resting'))->toBeTrue();
    $coach($this->g)->assertStatus(423)->assertJsonPath('reason', 'consent'); // the parent isn't stopped by bedtime

    Date::setTestNow('2027-03-11 08:00:00'); // 10:00 SAST, 30 minutes already learned
    DB::table('learning_days')->insert(['learner_profile_id' => $this->kid->id, 'date' => '2027-03-11', 'items' => 20, 'seconds' => 1800, 'completed' => true, 'created_at' => now(), 'updated_at' => now()]);
    $coach($this->child)->assertStatus(423)->assertJsonPath('rest.reason', 'limit');
    $this->putJson("/api/v1/learners/{$this->kid->uuid}/controls", ['daily_minutes' => null, 'bedtime' => null], $this->g)->assertOk();
    $coach($this->child)->assertStatus(423)->assertJsonPath('reason', 'consent'); // no longer resting
});

it('lets the parent switch Lum AI off for a child', function () {
    app(ConsentLedger::class)->record($this->kid, $this->parent, ConsentPurpose::AiTutor, true);
    $this->putJson("/api/v1/learners/{$this->kid->uuid}/controls", ['lum_enabled' => false], $this->g)->assertOk();
    $this->getJson("/api/v1/learners/{$this->kid->uuid}/lum", $this->child)->assertJsonPath('data.reason', 'off');
});

it('asks the parent before a Grade 10–12 subject change or a plan upgrade, and tells the learner the answer', function () {
    $teenUser = User::factory()->create(['phone' => '+27829990000']);
    $teenUser->assignRole('learner');
    $teen = LearnerProfile::factory()->create(['guardian_user_id' => $this->parent->id, 'user_id' => $teenUser->id, 'grade_id' => Grade::where('code', '11')->value('id'), 'date_of_birth' => now()->subYears(16), 'first_name' => 'Lerato']);
    $th = ['Authorization' => 'Bearer '.$teenUser->createToken('phone', ['learner:'.$teen->uuid])->plainTextToken];
    $this->putJson("/api/v1/learners/{$teen->uuid}/subjects", ['subjects' => ['EN_HL', 'AF_FAL', 'MATH', 'PHYS_SCI', 'LIFE_SCI', 'GEOGRAPHY']], $th)->assertOk();

    $this->postJson("/api/v1/learners/{$teen->uuid}/approvals", ['kind' => 'subjects', 'codes' => ['EN_HL', 'AF_FAL', 'MATH', 'BUSINESS']], $th)->assertUnprocessable(); // checked now, not at approval
    $req = $this->postJson("/api/v1/learners/{$teen->uuid}/approvals", ['kind' => 'subjects', 'codes' => ['EN_HL', 'AF_FAL', 'MATH', 'BUSINESS', 'LIFE_SCI', 'GEOGRAPHY']], $th)->assertCreated()->json('data.uuid');
    $plan = $this->postJson("/api/v1/learners/{$teen->uuid}/approvals", ['kind' => 'plan', 'plan' => 'premium', 'note' => 'For Lum AI'], $th)->assertCreated()->json('data.uuid');

    $family = $this->getJson('/api/v1/parent/dashboard', $this->g)->assertOk()->json('data');
    expect(collect($family['approvals'])->pluck('summary')->all())->toContain('Move to Premium: “For Lum AI”')
        ->and(DB::table('notifications')->where('user_id', $this->parent->id)->where('type', 'approval_request')->where('channel', 'in_app')->count())->toBe(2);
    $this->getJson('/api/v1/parent/dashboard', $th)->assertForbidden();
    $this->postJson("/api/v1/approvals/{$req}", ['decision' => 'approve'], $th)->assertForbidden();

    $this->postJson("/api/v1/approvals/{$req}", ['decision' => 'approve'], $this->g)->assertOk()->assertJsonPath('data.status', 'approved');
    expect(DB::table('learner_subjects')->join('subjects', 'subjects.id', '=', 'learner_subjects.subject_id')->where('learner_profile_id', $teen->id)->pluck('subjects.code'))->toContain('BUSINESS');
    $this->postJson("/api/v1/approvals/{$req}", ['decision' => 'decline'], $this->g)->assertUnprocessable();
    $this->postJson("/api/v1/approvals/{$plan}", ['decision' => 'approve'], $this->g)->assertOk()->assertJsonPath('data.next', "/parent/children/{$teen->uuid}?tab=plan");
    expect(DB::table('notifications')->where('learner_profile_id', $teen->id)->where('type', 'approval_decided')->where('channel', 'in_app')->count())->toBe(2);
});

it('shows each child’s week, mastery by subject, weak topics with a tip, and Lum AI use', function () {
    $data = $this->getJson("/api/v1/learners/{$this->kid->uuid}/dashboard", $this->g)->assertOk()->json('data');
    expect($data)->toHaveKeys(['week', 'mastery_changes', 'by_subject', 'weak', 'lum', 'controls', 'approvals'])
        ->and($data['lum']['private'])->toBeFalse()
        ->and($data['controls']['now']['resting'])->toBeFalse();
    $this->getJson("/api/v1/learners/{$this->kid->uuid}/dashboard", $this->child)->assertForbidden();
    expect(app(HomeTips::class)->for(1, 'Fractions', 'Thabo'))->toContain('Thabo')->toContain('Fractions');
});

it('sends the weekly summary with an opt-out link, and stops on the link or a WhatsApp STOP', function () {
    $this->kid->update(['onboarded_at' => now()]);
    Date::setTestNow('2027-03-14 16:00:00'); // Sunday 18:00 SAST
    $this->artisan('notifications:weekly-summary')->assertSuccessful();
    $n = DB::table('notifications')->where('user_id', $this->parent->id)->where('type', 'weekly_summary')->first();
    expect($n)->not->toBeNull()->and($n->body)->toContain("Thabo's week: 0 of 3 learning days")->toContain('/notifications/stop/');
    expect(json_decode($n->data, true)['params'][0])->toBe('Thabo');

    $link = URL::signedRoute('notifications.stop', ['user' => $this->parent->id, 'type' => 'weekly_summary']);
    $this->get($link)->assertOk();
    expect(DB::table('notification_preferences')->where('user_id', $this->parent->id)->where('type', 'weekly_summary')->where('enabled', false)->count())->toBe(3);
    $this->get(str_replace('signature=', 'signature=x', $link))->assertForbidden();

    DB::table('notification_preferences')->delete();
    app(IntegrationManager::class)->save('whatsapp_cloud', ['phone_number_id' => '1', 'business_account_id' => '2', 'access_token' => 't', 'app_secret' => 'shh', 'verify_token' => 'v'], true);
    $payload = json_encode(['entry' => [['changes' => [['value' => ['messages' => [['from' => '27821234567', 'type' => 'text', 'text' => ['body' => 'STOP']]]]]]]]]);
    $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $payload, 'shh')], $payload)->assertOk();
    expect(DB::table('notification_preferences')->where('user_id', $this->parent->id)->where('channel', 'whatsapp')->where('enabled', false)->pluck('type')->all())->toContain('weekly_summary');
});
