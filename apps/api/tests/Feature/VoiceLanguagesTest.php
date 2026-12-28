<?php

use App\Domain\Consent\ConsentLedger;
use App\Domain\Consent\ConsentPurpose;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Speech\VoiceLanguages;
use App\Models\AiMessage;
use App\Models\LearnerProfile;
use App\Models\Plan;
use App\Models\Subscription;
use Database\Seeders\PlanSeeder;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    seedRoles();
    Storage::fake('local');
    $this->seed(PlanSeeder::class);
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(11)->create(['guardian_user_id' => $this->parent->id, 'first_name' => 'Palesa', 'home_language' => 'st']);
    $this->other = LearnerProfile::factory()->aged(9)->create(['guardian_user_id' => $this->parent->id, 'first_name' => 'Tumelo']);
    $this->h = ['Authorization' => 'Bearer '.$this->parent->createToken('device', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
});

it('lets HQ take Sesotho from off to testing to live only after every check, with testers first', function () {
    [$admin, $secret] = staffWith2fa();
    signInHq($admin, $secret);
    $this->get('/hq/languages')->assertOk()->assertInertia(fn ($p) => $p->component('hq/Languages')->has('languages', 3)->where('languages.1.code', 'st')->where('languages.1.stage', 'off'));

    $this->put('/hq/languages/st/stage', ['stage' => 'testing'])->assertSessionHasNoErrors();
    $this->post('/hq/languages/st/testers', ['learner' => $this->kid->uuid])->assertSessionHasNoErrors();
    $voices = app(VoiceLanguages::class);
    expect(array_column($voices->optionsFor($this->kid), 'code'))->toBe(['en', 'zu', 'st'])
        ->and(array_column($voices->optionsFor($this->other), 'code'))->toBe(['en', 'zu']);

    $this->put('/hq/languages/st/stage', ['stage' => 'live'])->assertSessionHasErrors('stage');
    foreach (array_keys(VoiceLanguages::CHECKS) as $check) {
        $this->put('/hq/languages/st/check', ['check' => $check, 'passed' => true])->assertSessionHasNoErrors();
    }
    $this->put('/hq/languages/st/stage', ['stage' => 'live', 'notes' => 'Reviewed by Ms Mokoena'])->assertSessionHasNoErrors();
    expect($voices->stage('st'))->toBe('live')->and(array_column($voices->optionsFor($this->other), 'code'))->toBe(['en', 'zu', 'st']);

    // The in-page read-aloud test speaks only the fixed samples (device voice until a server voice is set).
    $this->getJson('/hq/languages/st/sample?i=0')->assertOk()->assertJsonPath('data.source', 'device')->assertJsonPath('data.text', VoiceLanguages::SAMPLES['st'][0]);
    $this->getJson('/hq/languages/st/sample?i=9')->assertUnprocessable();

    // Clearing a check takes it back to testing; non-testers who chose it fall back.
    $voices->choose($this->other, 'st');
    $this->put('/hq/languages/st/check', ['check' => 'lum_reply', 'passed' => false]);
    expect($voices->stage('st'))->toBe('testing');
    $this->put('/hq/languages/st/stage', ['stage' => 'testing']);
    expect($this->other->refresh()->voice_language)->toBeNull();

    $this->post('/hq/languages/flags', ['language' => 'st', 'kind' => 'phrase', 'text' => '“mohatong” sounds odd here', 'suggestion' => 'mohato o latelang'])->assertSessionHasNoErrors();
    expect(DB::table('language_flags')->where('status', 'open')->count())->toBe(1);
});

it('lets the learner choose a voice language only from those available to them', function () {
    $this->getJson("{$this->base}/voice-language", $this->h)->assertOk()->assertJsonPath('data.resolved', 'en')->assertJsonCount(2, 'data.options');
    $this->putJson("{$this->base}/voice-language", ['language' => 'st'], $this->h)->assertUnprocessable();
    DB::table('voice_languages')->where('language', 'st')->update(['stage' => 'live']);
    // Home language Sesotho is now live, so it is the default.
    $this->getJson("{$this->base}/voice-language", $this->h)->assertJsonPath('data.resolved', 'st');
    $this->putJson("{$this->base}/voice-language", ['language' => 'st'], $this->h)->assertOk()->assertJsonPath('data.chosen', 'st');
    $this->getJson("/api/v1/learners/{$this->kid->uuid}", $this->h)->assertJsonPath('data.voice_language', 'st');
    $this->putJson("{$this->base}/voice-language", ['language' => null], $this->h)->assertOk()->assertJsonPath('data.chosen', null);
});

it('hears, answers and speaks in Sesotho once it is live (demo)', function () {
    DB::table('voice_languages')->where('language', 'st')->update(['stage' => 'live']);
    app(VoiceLanguages::class)->choose($this->kid, 'st');
    app(ConsentLedger::class)->record($this->kid, $this->parent, ConsentPurpose::AiTutor, true);
    app(ConsentLedger::class)->record($this->kid, $this->parent, ConsentPurpose::VoiceInput, true);
    Subscription::create(['learner_profile_id' => $this->kid->id, 'plan_id' => Plan::where('key', 'premium')->value('id'), 'source' => 'web', 'gateway' => 'payfast', 'status' => 'active', 'current_period_end' => now()->addMonth()]);
    app(IntegrationManager::class)->save('anthropic', ['api_key' => 'sk-test'], true);
    app(IntegrationManager::class)->save('azure_speech', ['key' => 'az-key', 'region' => 'southafricanorth'], true);
    DB::table('speech_voices')->insert(['language' => 'st', 'source' => 'azure', 'voice' => 'st-ZA-TestNeural', 'created_at' => now(), 'updated_at' => now()]);
    $systems = [];
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        '*.stt.speech.microsoft.com/*' => Http::response(['RecognitionStatus' => 'Success', 'DisplayText' => 'Karolo ke eng?']),
        '*.tts.speech.microsoft.com/*' => Http::response('MP3', 200),
        'api.anthropic.com/*' => function (HttpRequest $r) use (&$systems) {
            $systems[] = (string) $r->data()['system'];
            $text = str_contains((string) $r->data()['system'], 'Translate this Sesotho') ? json_encode(['english' => 'A fraction is a part of a whole.']) : json_encode(['reply' => 'Karolo ke karolo ya ntho e felletseng.', 'in_curriculum' => true, 'sources' => []]);

            return Http::response(['content' => [['type' => 'text', 'text' => $text]], 'usage' => ['input_tokens' => 100, 'output_tokens' => 30], 'model' => 'claude-sonnet-5-5']);
        },
    ]);

    // 1. A voice question, transcribed in Sesotho.
    $this->post("{$this->base}/lum/transcribe", ['audio' => UploadedFile::fake()->createWithContent('q.wav', 'RIFF....'), 'format' => 'wav'], $this->h)->assertOk()->assertJsonPath('data.text', 'Karolo ke eng?');
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'language=st-ZA'));

    // 2. Lum replies in Sesotho, checked by back-translation.
    $reply = $this->post("{$this->base}/lum/messages", ['text' => 'Karolo ke eng?', 'input' => 'voice', 'context' => ['type' => 'free', 'language' => 'st']], $this->h)->assertCreated()->json('data.reply');
    expect($reply['text'])->toContain('Karolo')->and($systems[0])->toContain('Write your reply in Sesotho')->and(collect($systems)->contains(fn ($s) => str_contains($s, 'Translate this Sesotho')))->toBeTrue();
    expect(AiMessage::query()->where('uuid', $reply['uuid'])->value('extras')['language'] ?? null)->toBe('st');

    // 3. Read aloud in the Sesotho server voice: Lum's saved reply only.
    $this->getJson("{$this->base}/lum/messages/{$reply['uuid']}/speech", $this->h)->assertOk()->assertJsonPath('data.source', 'server')->assertJsonPath('data.language', 'st');
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'tts.speech') && str_contains($r->body(), 'st-ZA-TestNeural') && str_contains($r->body(), 'Karolo ke karolo'));

    // A language that isn't available falls back to English.
    DB::table('voice_languages')->where('language', 'xh')->update(['stage' => 'testing']);
    $this->post("{$this->base}/lum/messages", ['text' => 'Hello', 'input' => 'text', 'context' => ['type' => 'free', 'language' => 'xh']], $this->h)->assertCreated();
    expect(end($systems))->not->toContain('isiXhosa');
});
