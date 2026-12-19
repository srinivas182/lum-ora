<?php

use App\Domain\Curriculum\CurriculumBuilder;
use App\Domain\Integrations\IntegrationManager;
use App\Models\ContentItem;
use App\Models\ContentVersion;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Subject;
use App\Models\Topic;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    seedRoles();
    Storage::fake('local');
    $this->seed(CurriculumSeeder::class);
    $b = app(CurriculumBuilder::class);
    $b->save(Grade::where('code', '4')->first(), Subject::where('code', 'MATH')->first(), $b->draftFromCsv("term,title\n1,Fractions\n2,Shapes\n3,Time\n4,Data"), 'csv', null, null);
    $topic = Topic::active()->where('title', 'Fractions')->firstOrFail();
    $this->item = ContentItem::create(['topic_id' => $topic->id, 'type' => 'explanation', 'difficulty' => 1, 'language' => 'en', 'status' => 'published', 'source' => 'ai']);
    $v = ContentVersion::create(['content_item_id' => $this->item->id, 'number' => 1, 'created_at' => now(), 'body' => ['title' => 'Halves', 'paragraphs' => ['A half is one of two equal parts.', 'Two halves make a whole.'], 'read_aloud' => 'A half is one of two equal parts.']]);
    $this->item->update(['current_version_id' => $v->id, 'published_version_id' => $v->id]);
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(9)->create(['guardian_user_id' => $this->parent->id]);
    $this->h = ['Authorization' => 'Bearer '.$this->parent->createToken('device', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->url = "/api/v1/learners/{$this->kid->uuid}/speech?item={$this->item->uuid}&part=";
});

it('uses the device voice by default', function () {
    $this->getJson($this->url.'paragraph:0', $this->h)->assertOk()->assertJsonPath('data.source', 'device');
});

it('makes an Azure clip once, from published text only, behind a signed link', function () {
    app(IntegrationManager::class)->save('azure_speech', ['key' => 'az-key', 'region' => 'southafricanorth'], true);
    DB::table('speech_voices')->insert(['language' => 'en', 'source' => 'azure', 'voice' => null, 'created_at' => now(), 'updated_at' => now()]);
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['*.tts.speech.microsoft.com/*' => Http::response('MP3DATA', 200)]);

    $url = $this->getJson($this->url.'paragraph:1', $this->h)->assertOk()->assertJsonPath('data.source', 'server')->json('data.url');
    $this->getJson($this->url.'paragraph:1', $this->h)->assertOk();
    Http::assertSentCount(1); // cached after the first time
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->body(), 'Two halves make a whole.') && str_contains($r->body(), 'en-ZA-LeahNeural') && $r->hasHeader('Ocp-Apim-Subscription-Key', 'az-key'));

    $this->get($url)->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
    $this->get(preg_replace('/signature=[^&]+/', 'signature=bad', (string) $url))->assertForbidden();
});

it('falls back to the device voice when the service fails', function () {
    app(IntegrationManager::class)->save('azure_speech', ['key' => 'az-key', 'region' => 'southafricanorth'], true);
    DB::table('speech_voices')->insert(['language' => 'en', 'source' => 'azure', 'voice' => null, 'created_at' => now(), 'updated_at' => now()]);
    Http::swap(new Factory);
    Http::fake(['*' => Http::response('nope', 500)]);

    $this->getJson($this->url.'read_aloud', $this->h)->assertOk()->assertJsonPath('data.source', 'device');
});

it('refuses parts that do not exist, unpublished items and other families', function () {
    $this->getJson($this->url.'paragraph:9', $this->h)->assertNotFound();
    $this->getJson($this->url.'anything', $this->h)->assertUnprocessable();
    $this->item->update(['status' => 'draft']);
    $this->getJson($this->url.'paragraph:0', $this->h)->assertNotFound();

    $other = parentUser(['phone' => '+27820000999']);
    $h = ['Authorization' => 'Bearer '.$other->createToken('device')->plainTextToken];
    $this->getJson($this->url.'paragraph:0', $h)->assertForbidden();
});

it('saves badge wording and read-aloud voices from HQ settings', function () {
    [$admin, $secret] = staffWith2fa();
    signInHq($admin, $secret);

    $this->put('/hq/settings/badges', ['badges' => [['key' => 'first_session', 'name' => 'Off we go', 'description' => 'Finish your first coaching session.', 'icon' => '🚀', 'active' => true]]])->assertSessionHasNoErrors();
    expect(DB::table('badges')->where('key', 'first_session')->value('name'))->toBe('Off we go');
    $this->put('/hq/settings/badges', ['badges' => [['key' => 'made_up', 'name' => 'x', 'description' => 'x', 'icon' => 'x']]])->assertSessionHasErrors('badges.0.key');

    $this->put('/hq/settings/voices', ['voices' => [['language' => 'zu', 'source' => 'azure', 'voice' => 'zu-ZA-ThandoNeural']]])->assertSessionHasNoErrors();
    expect(DB::table('speech_voices')->where('language', 'zu')->value('source'))->toBe('azure');
    $this->put('/hq/settings/voices', ['voices' => [['language' => 'zu', 'source' => 'robot', 'voice' => '<x>']]])->assertSessionHasErrors(['voices.0.source', 'voices.0.voice']);
});
