<?php

use App\Domain\Careers\Video\CareerVideoStudio;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Platform\PlatformSettings;
use App\Models\Career;
use App\Models\CareerVideo;
use App\Models\Grade;
use App\Models\LearnerProfile;
use Database\Seeders\CareerLibrarySeeder;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class, CareerLibrarySeeder::class]);
    Storage::fake('public');
    $this->career = Career::query()->where('slug', 'civil-engineer')->sole();
    $this->career->forceFill(['status' => 'published', 'name' => ['en' => 'Civil Engineer', 'zu' => 'Unjiniyela'], 'about' => ['en' => 'Plans and builds roads and bridges.', 'zu' => 'Uhlela akhe imigwaqo.'],
        'day' => ['en' => 'Checks drawings and visits sites.', 'zu' => 'Uhlola imidwebo.'], 'skills' => ['en' => ['Maths', 'Teamwork'], 'zu' => ['Izibalo', 'Ukusebenzisana']], 'checked_at' => now()])->save();
    Career::query()->whereKeyNot($this->career->id)->update(['status' => 'draft']);
});

function words(int $n, string $w = 'build'): string
{
    return trim(str_repeat("{$w} ", $n));
}

/** Fakes the writer, the reviewer and HeyGen; $heygen collects what was sent. */
function fakeStudio(array &$sent, bool $reviewPass = true, string $heygenStatus = 'completed', int $words = 150): void
{
    Http::swap(new Factory);
    Http::fake([
        'api.anthropic.com/*' => function (HttpRequest $r) use ($reviewPass, $words) {
            $system = (string) $r->data()['system'];
            $body = str_contains($system, 'You check the spoken script')
                ? ['matches_record' => true, 'age_ok' => true, 'no_salary_promises' => $reviewPass, 'no_real_people' => true, 'gender_neutral' => true, 'isizulu_same' => true, 'problems' => $reviewPass ? [] : ['Mentions a salary.']]
                : ['script' => ['en' => words(str_contains($system, '14–18') ? 220 : $words), 'zu' => words(150, 'yakha')]];

            return Http::response(['content' => [['type' => 'text', 'text' => json_encode($body)]], 'usage' => ['input_tokens' => 100, 'output_tokens' => 100], 'model' => 'claude-sonnet-5-5']);
        },
        'api.heygen.com/v3/videos' => function (HttpRequest $r) use (&$sent) {
            $sent[] = $r->data() + ['_key' => $r->header('x-api-key')[0] ?? null];

            return Http::response(['data' => ['video_id' => 'hg_'.count($sent), 'status' => 'waiting']]);
        },
        'api.heygen.com/v3/videos/*' => Http::response(['data' => ['id' => 'hg_1', 'status' => $heygenStatus, 'video_url' => 'https://files.heygen.example/v.mp4', 'thumbnail_url' => 'https://files.heygen.example/t.jpg', 'duration' => 61.5, 'failure_message' => $heygenStatus === 'failed' ? 'Avatar unavailable' : null]]),
        'files.heygen.example/*' => Http::response('BYTES', 200),
        '*' => Http::response([], 200),
    ]);
    Http::preventStrayRequests();
    app(IntegrationManager::class)->save('anthropic', ['api_key' => 'sk-test'], true);
}

it('writes and checks a script per age format, then makes, polls and keeps the video, counting its cost', function () {
    $sent = [];
    fakeStudio($sent);
    app(IntegrationManager::class)->save('heygen', ['api_key' => 'hg-secret', 'avatar_ids' => 'Anna_public, Tunde_public'], true);
    $studio = app(CareerVideoStudio::class);

    expect($studio->run())->toBe(['polled' => 0, 'scripted' => 2, 'started' => 2]);
    $videos = CareerVideo::query()->orderBy('world')->get()->keyBy('world');
    expect($videos['rising']->status)->toBe('rendering')->and($videos['future']->status)->toBe('rendering')
        ->and($videos['rising']->avatar_id)->not->toBe($videos['future']->avatar_id); // presenters rotate
    expect($sent[0])->toMatchArray(['type' => 'avatar', 'resolution' => '720p', 'aspect_ratio' => '16:9', '_key' => 'hg-secret'])->and($sent[0])->not->toHaveKey('voice_id');
    expect((int) DB::table('ai_usage')->where('purpose', 'career_video')->sum('cost_micro_usd'))->toBe(2 * 200 * 10_000);

    expect($studio->run()['polled'])->toBe(2);
    $rising = $videos['rising']->refresh();
    expect($rising->status)->toBe('ready')->and((float) $rising->duration)->toBe(61.5);
    Storage::disk('public')->assertExists("career-videos/{$rising->uuid}.mp4");
    Storage::disk('public')->assertExists("career-videos/{$rising->uuid}.jpg");
});

it('shows the ready video to 8–13 with its script, and the script for read-aloud before then; nothing for 1–7', function () {
    $sent = [];
    fakeStudio($sent);
    $studio = app(CareerVideoStudio::class);
    $studio->writeScript($this->career, 'rising');

    $parent = parentUser();
    $g = ['Authorization' => 'Bearer '.$parent->createToken('p', ['guardian'])->plainTextToken];
    $kid = LearnerProfile::factory()->aged(10)->create(['guardian_user_id' => $parent->id, 'grade_id' => Grade::where('code', '5')->value('id'), 'onboarded_at' => now()]);
    $video = $this->getJson("/api/v1/learners/{$kid->uuid}/careers/civil-engineer?lang=zu", $g)->json('data.video');
    expect($video['status'])->toBe('script')->and($video['url'])->toBeNull()->and($video['script'])->toStartWith('yakha')->and($video['made_with_ai'])->toBeTrue();

    CareerVideo::query()->where('world', 'rising')->update(['status' => 'ready', 'video_path' => 'career-videos/x.mp4']);
    expect($this->getJson("/api/v1/learners/{$kid->uuid}/careers/civil-engineer", $g)->json('data.video.url'))->toEndWith('career-videos/x.mp4');

    $little = LearnerProfile::factory()->aged(5)->create(['guardian_user_id' => $parent->id, 'grade_id' => Grade::where('code', 'R')->value('id'), 'onboarded_at' => now()]);
    expect($this->getJson("/api/v1/learners/{$little->uuid}/careers/civil-engineer", $g)->json('data.video'))->toBeNull();
});

it('rejects scripts that fail the check or the length, keeps a passed one, and stops after three tries', function () {
    $sent = [];
    fakeStudio($sent, reviewPass: false);
    $studio = app(CareerVideoStudio::class);
    $v = $studio->writeScript($this->career, 'rising');
    expect($v->status)->toBe('rejected')->and($v->checks['review']['problems'])->toBe(['Mentions a salary.'])->and($v->attempts)->toBe(1);

    fakeStudio($sent, words: 40); // far too short for 60 seconds
    expect($studio->writeScript($this->career, 'rising')->checks['problems'][0])->toContain('40 words');

    CareerVideo::query()->update(['attempts' => 3]);
    fakeStudio($sent);
    expect($studio->run(scripts: 5)['scripted'])->toBe(1); // only the future format is still open

    // A passing script is not thrown away by a later failed rewrite.
    $future = CareerVideo::query()->where('world', 'future')->sole();
    fakeStudio($sent, reviewPass: false);
    expect($studio->writeScript($this->career, 'future')->status)->toBe('scripted')->and($future->refresh()->checks['kept_previous'])->toBeTrue();
});

it('makes no video beyond the monthly cap, over the AI budget, or without a presenter; marks failures', function () {
    $sent = [];
    fakeStudio($sent, heygenStatus: 'failed');
    $studio = app(CareerVideoStudio::class);
    $studio->writeScript($this->career, 'rising');
    $studio->writeScript($this->career, 'future');
    $rising = CareerVideo::query()->where('world', 'rising')->sole();

    expect($studio->render($rising))->toBeFalse(); // no presenter connected
    app(IntegrationManager::class)->save('heygen', ['api_key' => 'hg', 'avatar_ids' => 'Anna_public'], true);
    app(PlatformSettings::class)->set('career_video_monthly_cap', 1);
    expect($studio->remainingThisMonth())->toBe(1)->and($studio->render($rising))->toBeTrue();
    expect($studio->render(CareerVideo::query()->where('world', 'future')->sole()))->toBeFalse(); // cap reached
    expect(count($sent))->toBe(1);

    $studio->poll($rising->refresh());
    expect($rising->refresh()->status)->toBe('failed')->and($rising->error)->toBe('Avatar unavailable');
});

it('lets HQ write a script and start a video from the career editor', function () {
    $sent = [];
    fakeStudio($sent);
    app(IntegrationManager::class)->save('heygen', ['api_key' => 'hg', 'avatar_ids' => 'Anna_public'], true);
    [$editor, $secret] = staffWith2fa('content_editor', 'editor@lumora.co.za');
    signInHq($editor, $secret);

    $this->post('/hq/careers/civil-engineer/videos/rising/script')->assertRedirect()->assertSessionHas('success');
    $this->get('/hq/careers?career=civil-engineer')->assertInertia(fn ($p) => $p->where('selected.videos.rising.status', 'scripted')->where('videoStudio.presenter', true));
    $this->post('/hq/careers/civil-engineer/videos/rising/render')->assertRedirect()->assertSessionHas('success');
    expect(CareerVideo::query()->sole()->status)->toBe('rendering');
    $this->post('/hq/careers/civil-engineer/videos/little/script')->assertNotFound();
    $this->post('/hq/careers/plumber/videos/rising/script')->assertStatus(422); // not published
});
