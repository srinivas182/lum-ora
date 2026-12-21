<?php

use App\Domain\Integrations\IntegrationManager;
use App\Domain\Notifications\Notifier;
use App\Domain\Notifications\WebPush;
use App\Jobs\DeliverNotification;
use App\Models\Grade;
use App\Models\LearnerProfile;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    seedRoles();
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(10)->create(['guardian_user_id' => $this->parent->id]);
    $this->n = app(Notifier::class);
    $this->g = ['Authorization' => 'Bearer '.$this->parent->createToken('phone', ['guardian'])->plainTextToken];
});

it('holds non-urgent messages in quiet hours, sends safety alerts at once, and releases in the morning', function () {
    Queue::fake();
    Date::setTestNow('2027-03-10 19:00:00'); // 21:00 SAST
    $this->n->send($this->parent, 'payment_reminder', ['title' => 'Renewal', 'body' => 'Soon']);
    $this->n->send($this->parent, 'safety_alert', ['title' => 'Check in', 'body' => 'Support']);
    $held = DB::table('notifications')->where('type', 'payment_reminder')->get();
    expect($held->pluck('status')->unique()->all())->toBe(['held'])
        ->and((string) $held->first()->send_after)->toBe('2027-03-11 05:00:00'); // 07:00 SAST
    expect(DB::table('notifications')->where('type', 'safety_alert')->pluck('channel')->sort()->values()->all())->toBe(['email', 'push', 'sms', 'whatsapp']);
    Queue::assertPushed(DeliverNotification::class, 4);

    Date::setTestNow('2027-03-11 05:05:00');
    expect($this->n->releaseHeld())->toBe($held->count());
    Queue::assertPushed(DeliverNotification::class, 4 + $held->count());
});

it('caps learners at two outside messages a day and keeps in-app ones', function () {
    Queue::fake();
    Date::setTestNow('2027-03-10 10:00:00');
    DB::table('notification_types')->where('key', 'new_badge')->update(['channels' => json_encode(['in_app', 'push']), 'defaults' => json_encode(['in_app', 'push'])]);
    $this->n->send($this->kid, 'lesson_reminder', ['title' => 'a', 'body' => 'a']);
    $this->n->send($this->kid, 'new_badge', ['title' => 'b', 'body' => 'b']);
    DB::table('notification_types')->insert(['key' => 'extra', 'audience' => 'learner', 'label' => 'x', 'description' => 'x', 'channels' => json_encode(['push']), 'defaults' => json_encode(['push']), 'created_at' => now(), 'updated_at' => now()]);
    $this->n->send($this->kid, 'extra', ['title' => 'c', 'body' => 'c']);
    expect(DB::table('notifications')->where('type', 'extra')->value('reason'))->toBe('daily cap')
        ->and(DB::table('notifications')->where('type', 'new_badge')->where('channel', 'in_app')->value('status'))->toBe('sent');
});

it('lets parents choose channels and quiet hours, but not switch off safety alerts or change another family', function () {
    $this->putJson('/api/v1/me/notification-preferences', ['preferences' => [
        ['type' => 'payment_reminder', 'channel' => 'email', 'enabled' => false],
        ['type' => 'safety_alert', 'channel' => 'sms', 'enabled' => false],
    ], 'quiet_start' => '21:30', 'quiet_end' => '06:00'], $this->g)->assertOk();
    $types = collect($this->getJson('/api/v1/me/notification-preferences', $this->g)->json('data.types'))->keyBy('key');
    expect(collect($types['payment_reminder']['channels'])->firstWhere('channel', 'email')['enabled'])->toBeFalse()
        ->and(collect($types['safety_alert']['channels'])->firstWhere('channel', 'sms')['enabled'])->toBeTrue()
        ->and($this->parent->fresh()->quiet_start)->toBe('21:30');

    // The child's reminders: the parent may change them, the child's own session may not.
    $this->putJson("/api/v1/me/notification-preferences?learner={$this->kid->uuid}", ['preferences' => [['type' => 'lesson_reminder', 'channel' => 'push', 'enabled' => false]], 'learner_settings' => $this->kid->uuid], $this->g)->assertOk();
    expect($this->n->channelsFor($this->kid, DB::table('notification_types')->where('key', 'lesson_reminder')->first()))->toBe([]);
    $child = ['Authorization' => 'Bearer '.$this->parent->createToken('device', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->putJson("/api/v1/me/notification-preferences?learner={$this->kid->uuid}", ['preferences' => [], 'learner_settings' => $this->kid->uuid], $child)->assertForbidden();
    $other = parentUser(['phone' => '+27820000555']);
    $this->getJson("/api/v1/me/notification-preferences?learner={$this->kid->uuid}", ['Authorization' => 'Bearer '.$other->createToken('p', ['guardian'])->plainTextToken])->assertForbidden();
});

it('delivers app push through Expo and forgets devices that are gone', function () {
    app(IntegrationManager::class)->save('expo_push', ['project_id' => 'p1', 'access_token' => 'expo-secret'], true);
    $this->postJson('/api/v1/me/push-tokens', ['platform' => 'android', 'token' => 'ExponentPushToken[aaa]'], $this->g)->assertCreated();
    $this->postJson('/api/v1/me/push-tokens', ['platform' => 'ios', 'token' => 'ExponentPushToken[bbb]'], $this->g)->assertCreated();
    $this->postJson('/api/v1/me/push-tokens', ['platform' => 'ios', 'token' => 'not-a-token'], $this->g)->assertUnprocessable();
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'ok', 'id' => '1'], ['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']]]])]);
    Date::setTestNow('2027-03-10 08:00:00');
    DB::table('notification_types')->where('key', 'payment_reminder')->update(['defaults' => json_encode(['push'])]);
    $this->n->send($this->parent, 'payment_reminder', ['title' => 'Renewal', 'body' => 'Soon', 'url' => '/parent']);
    expect(DB::table('notifications')->where('channel', 'push')->value('status'))->toBe('sent')
        ->and(DB::table('push_tokens')->pluck('token')->all())->toBe(['ExponentPushToken[aaa]']);
    Http::assertSent(fn (HttpRequest $r) => $r->hasHeader('Authorization', 'Bearer expo-secret') && $r[0]['title'] === 'Renewal' && $r[0]['data']['url'] === '/parent');
});

it('delivers website push encrypted and signed, and serves only public keys to apps', function () {
    $this->getJson('/api/v1/app-config')->assertOk()->assertJsonPath('data.web_push_public_key', null);
    $keys = WebPush::generateVapidKeys();
    app(IntegrationManager::class)->save('web_push', $keys + ['subject' => 'mailto:hq@lumora.co.za'], true);
    app(IntegrationManager::class)->save('expo_push', ['project_id' => 'eas-123'], true);
    $this->getJson('/api/v1/app-config')->assertJsonPath('data.web_push_public_key', $keys['public_key'])->assertJsonPath('data.expo_project_id', 'eas-123')->assertJsonMissing(['private_key' => $keys['private_key']]);

    $browser = WebPush::newKey();
    $auth = random_bytes(16);
    $this->postJson('/api/v1/me/push-tokens', ['platform' => 'web', 'token' => 'https://fcm.googleapis.com/fcm/send/xyz', 'keys' => ['p256dh' => WebPush::b64(WebPush::rawPublic($browser)), 'auth' => WebPush::b64($auth)]], $this->g)->assertCreated();
    Http::swap(new Factory);
    Http::preventStrayRequests();
    $received = null;
    Http::fake(['fcm.googleapis.com/*' => function (HttpRequest $r) use (&$received) {
        $received = $r;

        return Http::response('', 201);
    }]);
    Date::setTestNow('2027-03-10 08:00:00');
    $this->n->send($this->parent, 'safety_alert', ['title' => 'Please check in', 'body' => 'Support', 'url' => '/parent/children/x']);
    expect($received)->not->toBeNull()
        ->and($received->header('Content-Encoding')[0])->toBe('aes128gcm')
        ->and($received->header('Authorization')[0])->toStartWith('vapid t=')
        ->and(json_decode(WebPush::decrypt($received->body(), $browser, $auth), true))->toBe(['title' => 'Please check in', 'body' => 'Support', 'url' => '/parent/children/x']);
});

it('uses an approved WhatsApp template, else falls back to SMS', function () {
    enableMessaging();
    $m = app(IntegrationManager::class);
    $m->save('whatsapp_cloud', ['phone_number_id' => '123', 'business_account_id' => '9', 'access_token' => 'wa', 'app_secret' => 'x', 'verify_token' => 'y'], true);
    Http::swap(new Factory);
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid']]]), '*' => Http::response([['id' => 'sms']], 201)]);
    Date::setTestNow('2027-03-10 08:00:00');
    DB::table('notification_types')->where('key', 'weekly_summary')->update(['templates' => json_encode(['en' => ['name' => 'lumora_summary', 'code' => 'en', 'status' => 'APPROVED']])]);
    $this->n->send($this->parent, 'weekly_summary', ['title' => 'Week', 'body' => 'Thabo learned 3 days', 'params' => ['Thabo', '3']]);
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'graph.facebook.com') && $r['template']['name'] === 'lumora_summary' && $r['template']['components'][0]['parameters'][1]['text'] === '3');

    DB::table('notification_types')->where('key', 'weekly_summary')->update(['templates' => json_encode(['en' => ['name' => 'lumora_summary', 'code' => 'en', 'status' => 'PENDING']])]);
    $this->n->send($this->parent, 'weekly_summary', ['title' => 'Week', 'body' => 'Thabo learned 3 days']);
    expect(DB::table('notifications')->where('type', 'weekly_summary')->latest('id')->value('reason'))->toBe('sms fallback');
});

it('tells a learner and their parent when chats become private at 14, and shows the parent counts only', function () {
    Date::setTestNow('2027-03-10 06:00:00');
    $teen = LearnerProfile::factory()->create(['guardian_user_id' => $this->parent->id, 'date_of_birth' => '2013-03-10']);
    $this->artisan('notifications:daily birthdays')->assertSuccessful();
    expect(DB::table('notifications')->where('learner_profile_id', $teen->id)->where('type', 'chats_private')->exists())->toBeTrue()
        ->and(DB::table('notifications')->where('user_id', $this->parent->id)->where('type', 'chats_private_parent')->value('title'))->toContain('now private');

    $list = $this->getJson('/api/v1/me/notifications', $this->g)->assertOk()->json('data');
    expect($list['unread'])->toBe(1);
    $this->postJson('/api/v1/me/notifications/read', [], $this->g);
    expect($this->getJson('/api/v1/me/notifications', $this->g)->json('data.unread'))->toBe(0);

    $this->getJson("/api/v1/learners/{$teen->uuid}/lum/conversations", $this->g)->assertOk()->assertJsonPath('meta.private', true)->assertJsonPath('meta.messages_this_week', 0);
});

it('reminds learners gently only on days without learning', function () {
    Queue::fake();
    $this->seed(CurriculumSeeder::class);
    Date::setTestNow('2027-03-10 14:00:00');
    $plan = fn (LearnerProfile $l) => DB::table('learner_plans')->insert(['learner_profile_id' => $l->id, 'term' => 1, 'year' => 2027, 'grade_id' => $l->grade_id ?? Grade::query()->value('id'), 'status' => 'active', 'reason' => 'onboarding', 'created_at' => now(), 'updated_at' => now()]);
    $plan($this->kid);
    $done = LearnerProfile::factory()->aged(10)->create(['guardian_user_id' => $this->parent->id]);
    $plan($done);
    DB::table('learning_days')->insert([
        ['learner_profile_id' => $this->kid->id, 'date' => '2027-03-08', 'items' => 5, 'seconds' => 60, 'completed' => true, 'created_at' => now(), 'updated_at' => now()],
        ['learner_profile_id' => $done->id, 'date' => '2027-03-10', 'items' => 5, 'seconds' => 60, 'completed' => true, 'created_at' => now(), 'updated_at' => now()],
    ]);
    $this->artisan('notifications:daily reminders')->assertSuccessful();
    expect(DB::table('notifications')->where('type', 'lesson_reminder')->pluck('learner_profile_id')->all())->toBe([$this->kid->id]);
});

it('lets HQ set defaults and template names, read approval status from Meta, and create web push keys', function () {
    [$admin, $secret] = staffWith2fa();
    signInHq($admin, $secret);
    $this->get('/hq/notifications')->assertOk()->assertInertia(fn ($p) => $p->component('hq/Notifications')->has('types', 13));

    $this->put('/hq/notifications/types/weekly_summary', ['defaults' => ['whatsapp', 'email'], 'active' => true, 'templates' => ['en' => ['name' => 'lumora_summary'], 'zu' => ['name' => 'lumora_summary_zu']]])->assertSessionHasNoErrors();
    $this->put('/hq/notifications/types/safety_alert', ['defaults' => [], 'active' => false]);
    $t = DB::table('notification_types')->whereIn('key', ['weekly_summary', 'safety_alert'])->get()->keyBy('key');
    expect(json_decode($t['weekly_summary']->defaults, true))->toBe(['whatsapp', 'email'])
        ->and(json_decode($t['safety_alert']->defaults, true))->toBe(['push', 'whatsapp', 'sms', 'email'])
        ->and((bool) $t['safety_alert']->active)->toBeTrue();

    app(IntegrationManager::class)->save('whatsapp_cloud', ['phone_number_id' => '1', 'business_account_id' => 'WABA', 'access_token' => 'tok', 'app_secret' => 'x', 'verify_token' => 'y'], true);
    Http::swap(new Factory);
    Http::fake(['graph.facebook.com/*' => Http::response(['data' => [['name' => 'lumora_summary', 'language' => 'en', 'status' => 'APPROVED']]])]);
    $this->post('/hq/notifications/templates/refresh')->assertSessionHasNoErrors();
    $templates = json_decode(DB::table('notification_types')->where('key', 'weekly_summary')->value('templates'), true);
    expect($templates['en']['status'])->toBe('APPROVED')->and($templates['zu']['status'])->toBe('NOT FOUND');

    $this->post('/hq/notifications/vapid')->assertSessionHasNoErrors();
    expect(strlen(WebPush::unb64((string) app(IntegrationManager::class)->credentials('web_push')['public_key'])))->toBe(65);
});
