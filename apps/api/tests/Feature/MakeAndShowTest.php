<?php

use App\Domain\Integrations\IntegrationManager;
use App\Domain\Workbench\MediaTools;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\ChallengeEvidence;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\PortfolioItem;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;
use Database\Seeders\WorkbenchSeeder;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class, WorkbenchSeeder::class]);
    Storage::fake('local');
    $this->parent = parentUser();
    $this->g = ['Authorization' => 'Bearer '.$this->parent->createToken('phone', ['guardian'])->plainTextToken];
    $this->kid = LearnerProfile::factory()->aged(11)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '6')->value('id'), 'onboarded_at' => now()]);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('kid', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
    $this->bridge = Challenge::query()->where('title->en', 'Paper bridge')->sole();
});

/** Fakes the vision check: $verdicts are returned in order. */
function fakeVision(array $verdicts): void
{
    Http::swap(new Factory);
    $i = 0;
    Http::fake(['api.anthropic.com/*' => function (HttpRequest $r) use (&$i, $verdicts) {
        $v = $verdicts[min($i++, count($verdicts) - 1)];

        return Http::response(['content' => [['type' => 'text', 'text' => json_encode($v)]], 'usage' => ['input_tokens' => 100, 'output_tokens' => 20], 'model' => 'claude-sonnet-5-5']);
    }, '*' => Http::response([], 200)]);
    Http::preventStrayRequests();
    app(IntegrationManager::class)->save('anthropic', ['api_key' => 'sk-test'], true);
}

function photo(): UploadedFile
{
    return UploadedFile::fake()->image('bridge.png', 2400, 1800);
}

it('re-encodes photos, checks them automatically, and passes a make with a reflection', function () {
    $ok = ['matches_brief' => true, 'safe' => true, 'faces' => false, 'personal_info' => false];
    fakeVision([['matches_brief' => true, 'safe' => true, 'faces' => true, 'personal_info' => false], $ok]);
    $attempt = $this->postJson("{$this->base}/challenges/{$this->bridge->uuid}/attempts", [], $this->child)->assertCreated()->json('data');
    expect($attempt['design'])->toBe(['evidence' => [], 'reflection' => '']);

    $face = $this->post("{$this->base}/challenge-attempts/{$attempt['uuid']}/evidence", ['kind' => 'photo', 'file' => photo()], $this->child)->assertCreated()->json('data');
    expect($face['status'])->toBe('failed')->and($face['reason'])->toContain('faces');
    $this->getJson($face['url'], $this->g)->assertNotFound(); // never shown to the family
    $this->get($face['url'], $this->child)->assertOk(); // the learner can still see their own upload

    $good = $this->post("{$this->base}/challenge-attempts/{$attempt['uuid']}/evidence", ['kind' => 'photo', 'file' => photo()], $this->child)->json('data');
    expect($good['status'])->toBe('passed');
    $stored = ChallengeEvidence::query()->where('uuid', $good['uuid'])->sole();
    expect($stored->mime)->toBe('image/jpeg');
    [$w] = getimagesizefromstring((string) Storage::disk('local')->get($stored->path));
    expect($w)->toBe(1600); // scaled down; EXIF cannot survive re-encoding
    $this->get($good['url'], $this->g)->assertOk()->assertHeader('Content-Type', 'image/jpeg');

    $short = ['evidence' => [$good['uuid']], 'reflection' => 'It held coins.'];
    $r = $this->postJson("{$this->base}/challenge-attempts/{$attempt['uuid']}/test", ['design' => $short], $this->child)->json('data');
    expect($r['passed'])->toBeFalse()->and(collect($r['result']['checks'])->firstWhere('key', 'reflection')['message'])->toBe('workbench.make.reflection.short');

    // A failed photo can't be picked as evidence.
    $design = ['evidence' => [$face['uuid'], $good['uuid']], 'reflection' => 'I folded the paper into a U shape and it held eight coins before it bent.'];
    $r = $this->postJson("{$this->base}/challenge-attempts/{$attempt['uuid']}/test", ['design' => $design], $this->child)->json('data');
    expect($r['passed'])->toBeTrue()->and($r['result']['stats']['evidence'])->toBe([$good['uuid']])->and($r['first_pass'])->toBeTrue();
    expect(PortfolioItem::query()->sole()->snapshot['design']['evidence'])->toContain($good['uuid']);
});

it('refuses kinds the make does not take, too many photos, and wrong files', function () {
    fakeVision([['matches_brief' => true, 'safe' => true, 'faces' => false, 'personal_info' => false]]);
    $id = $this->postJson("{$this->base}/challenges/{$this->bridge->uuid}/attempts", [], $this->child)->json('data.uuid');
    $this->post("{$this->base}/challenge-attempts/{$id}/evidence", ['kind' => 'video', 'file' => UploadedFile::fake()->create('a.mp4', 100, 'video/mp4')], $this->child)->assertJsonValidationErrors('kind');
    $this->post("{$this->base}/challenge-attempts/{$id}/evidence", ['kind' => 'photo', 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')], $this->child)->assertJsonValidationErrors('file');
    foreach (range(1, 3) as $n) {
        $this->post("{$this->base}/challenge-attempts/{$id}/evidence", ['kind' => 'photo', 'file' => photo()], $this->child)->assertCreated();
    }
    $this->post("{$this->base}/challenge-attempts/{$id}/evidence", ['kind' => 'photo', 'file' => photo()], $this->child)->assertJsonValidationErrors('file');
    $one = ChallengeEvidence::query()->first();
    $this->deleteJson("{$this->base}/evidence/{$one->uuid}", [], $this->g)->assertNotFound(); // only the learner removes
    $this->deleteJson("{$this->base}/evidence/{$one->uuid}", [], $this->child)->assertOk();
    Storage::disk('local')->assertMissing($one->path);
    $this->post("{$this->base}/challenge-attempts/{$id}/evidence", ['kind' => 'photo', 'file' => photo()], $this->g)->assertForbidden();
});

it('checks a video by its real length and a frame, and fails voice notes when speech is not connected', function () {
    fakeVision([['matches_brief' => true, 'safe' => true, 'faces' => false, 'personal_info' => false]]);
    $this->mock(MediaTools::class, function ($m) {
        $m->shouldReceive('available')->andReturn(true);
        $m->shouldReceive('probe')->andReturn(['duration' => 45.0, 'video' => true, 'audio' => true], ['duration' => 20.0, 'video' => true, 'audio' => true]);
        $img = imagecreatetruecolor(200, 120);
        ob_start();
        imagejpeg($img);
        $m->shouldReceive('frame')->andReturn((string) ob_get_clean());
    });
    $story = Challenge::query()->where('title->en', 'Stop-motion story')->sole();
    $shaker = Challenge::query()->where('title->en', 'Musical shaker')->sole();
    // Open level 2 by passing level 1 directly.
    foreach (Challenge::query()->where('engine', 'make')->whereIn('title->en', ['Paper bridge', 'Recycled robot', 'Clean-up poster'])->get() as $c) {
        ChallengeAttempt::create(['learner_profile_id' => $this->kid->id, 'challenge_id' => $c->id, 'version' => 1, 'design' => [], 'passed_at' => now()]);
    }
    $id = $this->postJson("{$this->base}/challenges/{$shaker->uuid}/attempts", [], $this->child)->assertCreated()->json('data.uuid');
    $voice = $this->post("{$this->base}/challenge-attempts/{$id}/evidence", ['kind' => 'voice', 'file' => UploadedFile::fake()->create('s.m4a', 50, 'audio/mp4')], $this->child)->json('data');
    expect($voice['status'])->toBe('failed')->and($voice['reason'])->toContain('photo instead');

    ChallengeAttempt::create(['learner_profile_id' => $this->kid->id, 'challenge_id' => $shaker->id, 'version' => 1, 'design' => [], 'passed_at' => now()]);
    $vid = $this->postJson("{$this->base}/challenges/{$story->uuid}/attempts", [], $this->child)->json('data.uuid');
    $long = $this->post("{$this->base}/challenge-attempts/{$vid}/evidence", ['kind' => 'video', 'file' => UploadedFile::fake()->create('a.mp4', 500, 'video/mp4')], $this->child)->json('data');
    expect($long['status'])->toBe('failed')->and($long['reason'])->toContain('longer');
    $this->deleteJson("{$this->base}/evidence/{$long['uuid']}", [], $this->child)->assertOk();
    $ok = $this->post("{$this->base}/challenge-attempts/{$vid}/evidence", ['kind' => 'video', 'file' => UploadedFile::fake()->create('b.mp4', 500, 'video/mp4')], $this->child)->json('data');
    expect($ok['status'])->toBe('passed')->and($ok['duration'])->toEqual(20)->and($ok['poster'])->not->toBeNull();
    $this->get($ok['poster'], $this->g)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
});

it('never shows unchecked evidence when no AI provider is connected', function () {
    $id = $this->postJson("{$this->base}/challenges/{$this->bridge->uuid}/attempts", [], $this->child)->json('data.uuid');
    $e = $this->post("{$this->base}/challenge-attempts/{$id}/evidence", ['kind' => 'photo', 'file' => photo()], $this->child)->json('data');
    expect($e['status'])->toBe('failed')->and($e['reason'])->toContain('try again a little later');
    $this->getJson($e['url'], $this->g)->assertNotFound();
});
