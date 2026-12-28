<?php

use App\Domain\Family\Approvals;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Talks\CareerTalks;
use App\Models\CareerTalk;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\TalkQuestion;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    seedRoles();
    $this->seed(CurriculumSeeder::class);
    $this->parent = parentUser();
    $this->teen = LearnerProfile::factory()->aged(15)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '10')->value('id'), 'onboarded_at' => now()]);
    $this->kid = LearnerProfile::factory()->aged(11)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '6')->value('id'), 'onboarded_at' => now()]);
    $this->teenH = ['Authorization' => 'Bearer '.$this->parent->createToken('k', ['learner:'.$this->teen->uuid])->plainTextToken];
    $this->kidH = ['Authorization' => 'Bearer '.$this->parent->createToken('k2', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->parentH = ['Authorization' => 'Bearer '.$this->parent->createToken('g', ['guardian'])->plainTextToken];
    [$this->talk, $this->token] = app(CareerTalks::class)->save(null, ['title' => 'Building bridges', 'about' => 'A day in the life of a civil engineer.', 'speaker_name' => 'Thandi Mokoena', 'speaker_title' => 'Civil engineer',
        'careers' => [], 'age_from' => 10, 'age_to' => 18, 'starts_at' => now()->addDays(2), 'minutes' => 45, 'capacity' => 100, 'status' => 'scheduled'], User::factory()->create());
});

it('registers learners (parent approval under 13) and reminds them', function () {
    $list = $this->getJson("/api/v1/learners/{$this->teen->uuid}/talks", $this->teenH)->assertOk()->json('data');
    expect($list)->toHaveCount(1)->and($list[0]['state'])->toBe('upcoming');
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/talks/{$this->talk->uuid}/register", [], $this->teenH)->assertOk()->assertJsonPath('data.registration', 'registered');
    $this->postJson("/api/v1/learners/{$this->kid->uuid}/talks/{$this->talk->uuid}/register", [], $this->kidH)->assertOk()->assertJsonPath('data.registration', 'awaiting_parent');
    $p = app(Approvals::class)->pendingFor($this->parent)[0];
    expect($p['summary'])->toContain('watch and listen only');
    $this->postJson('/api/v1/approvals/'.$p['uuid'], ['decision' => 'approve'], $this->parentH)->assertOk();
    expect($this->talk->registrations()->where('status', 'registered')->count())->toBe(2);

    $this->travelTo($this->talk->starts_at->copy()->subHours(20));
    expect(app(CareerTalks::class)->tick())->toBe(2)->and(app(CareerTalks::class)->tick())->toBe(0);
    $this->travelTo($this->talk->starts_at->copy()->subMinutes(10));
    expect(app(CareerTalks::class)->tick())->toBe(2);
    expect(DB::table('notifications')->where('type', 'career_talk')->where('channel', 'in_app')->where('title', 'like', '%starts soon%')->count())->toBe(2);
});

it('gives learners a watch-only token, the speaker and moderator a publishing one, and starts the recording', function () {
    Http::swap(new Factory);
    Http::fake(['*/twirp/livekit.Egress/StartRoomCompositeEgress' => Http::response(['egressId' => 'EG_talk1'])]);
    app(IntegrationManager::class)->save('livekit', ['url' => 'wss://lumora.livekit.cloud', 'api_key' => 'APIkey', 'api_secret' => str_repeat('s', 40)], true);
    app(IntegrationManager::class)->save('s3', ['key' => 'AK', 'secret' => 'SK', 'bucket' => 'lumora', 'region' => 'af-south-1'], true);
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/talks/{$this->talk->uuid}/register", [], $this->teenH)->assertOk();
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/talks/{$this->talk->uuid}/join", [], $this->teenH)->assertUnprocessable(); // not open yet
    $this->travelTo($this->talk->starts_at->copy()->subMinutes(5));
    $join = $this->postJson("/api/v1/learners/{$this->teen->uuid}/talks/{$this->talk->uuid}/join", [], $this->teenH)->assertOk()->json('data');
    $claims = json_decode(base64_decode(strtr(explode('.', $join['token'])[1], '-_', '+/')), true);
    expect($claims['video'])->toMatchArray(['canPublish' => false, 'canPublishData' => false, 'canSubscribe' => true]);
    expect($this->talk->refresh()->peak_viewers)->toBe(1);

    $this->get('/talks/speak/'.$this->token)->assertOk()->assertInertia(fn ($p) => $p->component('talks/Speaker')->where('talk.title', 'Building bridges'));
    $this->get('/talks/speak/not-a-real-token-but-long-enough-to-check-xxxxxxxx')->assertNotFound();
    $s = $this->postJson('/talks/speak/'.$this->token.'/join')->assertOk()->json('data');
    $sc = json_decode(base64_decode(strtr(explode('.', $s['token'])[1], '-_', '+/')), true);
    expect($sc['video']['canPublish'])->toBeTrue()->and($this->talk->refresh()->egress_id)->toBe('EG_talk1')->and($this->talk->recording_status)->toBe('recording');

    app(CareerTalks::class)->egressEnded('EG_talk1', true);
    expect($this->talk->refresh()->recording_status)->toBe('ready');
    $this->travelTo($this->talk->starts_at->copy()->addHours(4));
    $this->getJson("/api/v1/learners/{$this->teen->uuid}/talks/{$this->talk->uuid}/recording", $this->teenH)->assertOk()->assertJsonStructure(['data' => ['url']]);
    expect($this->talk->refresh()->recording_views)->toBe(1);
});

it('screens and moderates questions before the speaker sees them', function () {
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/talks/{$this->talk->uuid}/questions", ['text' => 'What subjects do I need?'], $this->teenH)->assertUnprocessable(); // not registered
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/talks/{$this->talk->uuid}/register", [], $this->teenH)->assertOk();
    $base = "/api/v1/learners/{$this->teen->uuid}/talks/{$this->talk->uuid}/questions";
    $this->postJson($base, ['text' => 'Call me on 082 123 4567 please'], $this->teenH)->assertUnprocessable()->assertJsonPath('errors.text.0', 'Please don’t share phone numbers.');
    $this->postJson($base, ['text' => 'my insta is www.example.com'], $this->teenH)->assertUnprocessable();
    $this->postJson($base, ['text' => 'What subjects do I need for engineering?'], $this->teenH)->assertCreated();
    $q = TalkQuestion::query()->sole();
    // The speaker sees nothing until the moderator approves.
    expect($this->getJson('/talks/speak/'.$this->token.'/questions')->json('data'))->toBe([]);
    [$admin, $secret] = staffWith2fa('hq_admin', 'admin@lumora.co.za');
    app('auth')->forgetGuards();
    signInHq($admin, $secret);
    $this->getJson("/hq/talks/{$this->talk->uuid}/questions")->assertOk()->assertJsonPath('data.0.status', 'pending');
    $this->putJson("/hq/talks/questions/{$q->id}", ['status' => 'approved'])->assertOk();
    app('auth')->forgetGuards();
    $this->flushSession();
    expect($this->getJson('/talks/speak/'.$this->token.'/questions')->json('data.0.text'))->toBe('What subjects do I need for engineering?');
    $this->postJson('/talks/speak/'.$this->token."/questions/{$q->id}/answered")->assertOk()->assertJsonPath('data.0.status', 'answered');
    expect($this->getJson($base, $this->teenH)->json('data.0.first_name'))->toBe($this->teen->first_name);
    foreach (['Second question here?', 'Third question here?'] as $t) {
        $this->postJson($base, ['text' => $t], $this->teenH)->assertCreated();
    }
    $this->postJson($base, ['text' => 'A fourth question?'], $this->teenH)->assertUnprocessable();
});

it('lets HQ schedule a talk, share a new speaker link and cancel', function () {
    [$admin, $secret] = staffWith2fa('hq_admin', 'admin@lumora.co.za');
    app('auth')->forgetGuards();
    signInHq($admin, $secret);
    $this->post('/hq/talks', ['title' => 'Nursing', 'about' => 'Life on the wards.', 'speaker_name' => 'Sister Dlamini', 'age_from' => 12, 'age_to' => 18, 'starts_at' => now()->addWeek()->toIso8601String(), 'minutes' => 60, 'capacity' => 200, 'status' => 'scheduled'])
        ->assertRedirect()->assertSessionHasNoErrors()->assertSessionHas('speaker_link');
    $t = CareerTalk::query()->where('title', 'Nursing')->sole();
    $this->get('/hq/talks')->assertOk()->assertInertia(fn ($p) => $p->component('hq/Talks')->has('talks', 2));
    $old = $t->speaker_token_hash;
    $this->post("/hq/talks/{$t->uuid}/link")->assertSessionHas('speaker_link');
    expect($t->refresh()->speaker_token_hash)->not->toBe($old);
    $this->post("/hq/talks/{$this->talk->uuid}/cancel")->assertRedirect();
    expect($this->talk->refresh()->status)->toBe('cancelled');
});
