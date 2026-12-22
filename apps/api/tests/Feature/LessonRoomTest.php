<?php

use App\Domain\Curriculum\CurriculumBuilder;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Wallet\FamilyWallet;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Lesson;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\Topic;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/** Decodes a JWT's claims (no verification) for assertions. */
function jwtClaims(string $jwt): array
{
    return json_decode(base64_decode(strtr(explode('.', $jwt)[1], '-_', '+/')), true);
}

/** Signs a LiveKit-style webhook body the way LiveKit does. */
function liveKitAuth(string $body, string $key = 'APIkey', string $secret = 'livekit-secret-0123456789abcdef'): string
{
    $b = fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    $h = $b(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
    $c = $b(json_encode(['iss' => $key, 'exp' => now()->getTimestamp() + 300, 'sha256' => base64_encode(hash('sha256', $body, true))]));

    return $h.'.'.$c.'.'.$b(hash_hmac('sha256', "{$h}.{$c}", $secret, true));
}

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
    Carbon::setTestNow('2027-02-04 13:55:00');
    $this->lesson = Lesson::query()->create(['teacher_profile_id' => $this->teacher->id, 'learner_profile_id' => $this->teen->id, 'booked_by_user_id' => $this->parent->id, 'payer_user_id' => $this->parent->id,
        'subject_id' => Subject::where('code', 'MATH')->value('id'), 'starts_at' => Carbon::parse('2027-02-04 14:00:00'), 'minutes' => 60, 'price_cents' => 30000, 'commission_percent' => 20, 'status' => 'confirmed']);
    app(FamilyWallet::class)->add($this->parent, 30000, 'topup', null, null, 'seed');
    $this->base = "/api/v1/learners/{$this->teen->uuid}";
    Http::swap(new Factory);
});

afterEach(fn () => Carbon::setTestNow());

function liveKitOn(): void
{
    app(IntegrationManager::class)->save('livekit', ['url' => 'wss://lumora.livekit.cloud', 'api_key' => 'APIkey', 'api_secret' => 'livekit-secret-0123456789abcdef'], true);
}

it('opens the room 10 minutes before the start, for the learner and teacher only', function () {
    $this->postJson("{$this->base}/lessons/{$this->lesson->uuid}/join", [], $this->teenH)->assertUnprocessable()->assertJsonPath('errors.room.0', fn ($m) => str_contains($m, 'not switched on'));
    liveKitOn();
    Carbon::setTestNow('2027-02-04 13:45:00');
    $this->postJson("{$this->base}/lessons/{$this->lesson->uuid}/join", [], $this->teenH)->assertUnprocessable();
    Carbon::setTestNow('2027-02-04 13:55:00');
    $this->postJson("{$this->base}/lessons/{$this->lesson->uuid}/join", [], $this->parentH)->assertForbidden();

    $join = $this->postJson("{$this->base}/lessons/{$this->lesson->uuid}/join", [], $this->teenH)->assertOk()->json('data');
    $claims = jwtClaims($join['token']);
    expect($join['url'])->toBe('wss://lumora.livekit.cloud')->and($join['recorded'])->toBeFalse()
        ->and($claims['iss'])->toBe('APIkey')->and($claims['video'])->toMatchArray(['room' => 'lesson-'.$this->lesson->uuid, 'roomJoin' => true, 'canPublishData' => true])
        ->and($claims['exp'] - $claims['nbf'])->toBeLessThanOrEqual(7210)
        ->and(json_encode($join))->not->toContain('livekit-secret');
    expect($this->lesson->refresh()->learner_joined_at)->not->toBeNull()->and($this->lesson->teacher_joined_at)->toBeNull();

    $other = TeacherProfile::query()->create(['user_id' => User::factory()->create()->id, 'status' => 'approved', 'display_name' => 'Other', 'subjects' => ['MATH'], 'grades' => ['11'], 'languages' => ['en'], 'hourly_rate' => 300]);
    $other->user->assignRole('teacher');
    $this->postJson("/api/v1/teacher/lessons/{$this->lesson->uuid}/join", [], ['Authorization' => 'Bearer '.$other->user->createToken('t', ['teacher'])->plainTextToken])->assertNotFound();

    Carbon::setTestNow('2027-02-04 15:00:00');
    $this->postJson("/api/v1/teacher/lessons/{$this->lesson->uuid}/join", [], $this->th)->assertUnprocessable();
});

it('records once both are in, and lets the family watch when LiveKit says it is ready', function () {
    liveKitOn();
    app(IntegrationManager::class)->save('s3', ['key' => 'AKIA1', 'secret' => 's3secret', 'region' => 'af-south-1', 'bucket' => 'lumora-media'], true);
    $sent = [];
    Http::fake(['lumora.livekit.cloud/twirp/livekit.Egress/StartRoomCompositeEgress' => function (HttpRequest $r) use (&$sent) {
        $sent[] = $r;

        return Http::response(['egressId' => 'EG_abc123', 'status' => 'EGRESS_STARTING']);
    }]);

    $this->postJson("{$this->base}/lessons/{$this->lesson->uuid}/join", [], $this->teenH)->assertOk()->assertJsonPath('data.recorded', true);
    expect($sent)->toBeEmpty(); // waits for the teacher
    $this->postJson("/api/v1/teacher/lessons/{$this->lesson->uuid}/join", [], $this->th)->assertOk();
    expect($sent)->toHaveCount(1);
    $body = $sent[0]->data();
    expect($sent[0]->url())->toStartWith('https://lumora.livekit.cloud/')
        ->and($body['room_name'])->toBe('lesson-'.$this->lesson->uuid)
        ->and($body['file_outputs'][0]['s3']['bucket'])->toBe('lumora-media')
        ->and(jwtClaims(str_replace('Bearer ', '', $sent[0]->header('Authorization')[0]))['video'])->toBe(['roomRecord' => true]);
    expect($this->lesson->refresh()->egress_id)->toBe('EG_abc123')->and($this->lesson->recording_status)->toBe('recording');
    $this->postJson("/api/v1/teacher/lessons/{$this->lesson->uuid}/join", [], $this->th)->assertOk();
    expect($sent)->toHaveCount(1); // never a second recording

    $this->getJson("{$this->base}/lessons/{$this->lesson->uuid}/recording", $this->parentH)->assertNotFound();
    $event = json_encode(['event' => 'egress_ended', 'id' => 'EV_1', 'createdAt' => time(), 'egressInfo' => ['egressId' => 'EG_abc123', 'roomName' => 'lesson-'.$this->lesson->uuid, 'status' => 'EGRESS_COMPLETE']]);
    $this->call('POST', '/api/v1/webhooks/livekit', [], [], [], ['HTTP_AUTHORIZATION' => liveKitAuth($event, secret: 'wrong-secret'), 'CONTENT_TYPE' => 'application/webhook+json'], $event)->assertUnauthorized();
    $this->call('POST', '/api/v1/webhooks/livekit', [], [], [], ['HTTP_AUTHORIZATION' => liveKitAuth($event.' '), 'CONTENT_TYPE' => 'application/webhook+json'], $event)->assertUnauthorized();
    $this->call('POST', '/api/v1/webhooks/livekit', [], [], [], ['HTTP_AUTHORIZATION' => liveKitAuth($event), 'CONTENT_TYPE' => 'application/webhook+json'], $event)->assertNoContent();
    expect($this->lesson->refresh()->recording_status)->toBe('ready');

    $url = $this->getJson("{$this->base}/lessons/{$this->lesson->uuid}/recording", $this->parentH)->assertOk()->json('data.url');
    expect($url)->toStartWith('https://lumora-media.s3.af-south-1.amazonaws.com/lesson-recordings/'.$this->lesson->uuid.'.mp4?')
        ->toContain('X-Amz-Signature=')->toContain('X-Amz-Expires=3600')->not->toContain('s3secret');
    $this->getJson("/api/v1/teacher/lessons/{$this->lesson->uuid}/recording", $this->th)->assertOk();
    expect($this->getJson("{$this->base}/teachers", $this->teenH)->json('data.lessons.upcoming.0.has_recording'))->toBeTrue();
});

it('drafts a hand-off summary from a Lum chat for the learner to edit', function () {
    $b = app(CurriculumBuilder::class);
    $b->save(Grade::where('code', '11')->first(), Subject::where('code', 'MATH')->first(), $b->draftFromCsv("term,title\n1,Algebraic expressions\n2,Functions"), 'csv', null, null);
    $topic = Topic::query()->where('title', 'Algebraic expressions')->firstOrFail();
    $c = AiConversation::query()->create(['learner_profile_id' => $this->teen->id, 'topic_id' => $topic->id, 'context_type' => 'topic']);
    foreach ([['user', 'I don\'t get how to factorise x squared minus 9'], ['assistant', 'What two numbers multiply to give -9?'], ['user', 'I tried 3 and 3 but it doesn\'t work']] as [$role, $text]) {
        AiMessage::query()->create(['ai_conversation_id' => $c->id, 'learner_profile_id' => $this->teen->id, 'role' => $role, 'text' => $text, 'input' => 'text']);
    }
    $prompt = null;
    Http::fake(['api.anthropic.com/*' => function (HttpRequest $r) use (&$prompt) {
        $prompt = $r->data();

        return Http::response(['content' => [['type' => 'text', 'text' => '{"summary": "I am stuck on factorising a difference of squares like x² − 9. I tried 3 and 3."}']], 'usage' => ['input_tokens' => 50, 'output_tokens' => 30], 'model' => 'claude-haiku-5-5']);
    }]);
    app(IntegrationManager::class)->save('anthropic', ['api_key' => 'sk-test'], true);

    $d = $this->postJson("{$this->base}/lum/conversations/{$c->uuid}/ask-teacher", [], $this->teenH)->assertOk()->json('data');
    expect($d['summary'])->toContain('difference of squares')->and($d['subject'])->toBe('MATH')->and($d['drafted'])->toBeTrue();
    expect(json_encode($prompt['messages']))->toContain('factorise');

    $other = LearnerProfile::factory()->aged(15)->create(['guardian_user_id' => $this->parent->id]);
    $this->postJson("/api/v1/learners/{$other->uuid}/lum/conversations/{$c->uuid}/ask-teacher", [], ['Authorization' => 'Bearer '.$this->parent->createToken('k2', ['learner:'.$other->uuid])->plainTextToken])->assertNotFound();
});
