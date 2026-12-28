<?php

use App\Domain\Discovery\DiscoveryBody;
use App\Domain\Discovery\DiscoveryGenerator;
use App\Domain\Discovery\DiscoveryImages;
use App\Domain\Discovery\DiscoveryPlayer;
use App\Domain\Identity\ParentPinService;
use App\Domain\Integrations\IntegrationManager;
use App\Jobs\GenerateDiscoveryActivity;
use App\Jobs\IllustrateDiscoveryActivity;
use App\Models\DiscoveryActivity;
use App\Models\DiscoveryImage;
use App\Models\Grade;
use App\Models\LearnerProfile;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\DiscoverySeeder;
use Database\Seeders\StrengthMapSeeder;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/** A whole generated activity, as the content model would write it. */
function generatedActivity(string $signalArea = 'making'): array
{
    $o = fn (string $en, string $area, bool $correct = false) => ['label' => ['en' => $en, 'zu' => "zu {$en}"], 'icon' => '🔧', 'correct' => $correct, 'signals' => [['area' => $area, 'kind' => 'interest', 'value' => 0.8]]];

    return [
        'title' => ['en' => 'The bike workshop', 'zu' => 'Ishabhu yamabhayisikili'], 'intro' => ['en' => 'Help fix the bikes!', 'zu' => 'Siza ukulungisa amabhayisikili!'], 'minutes' => 5,
        'items' => [
            ['kind' => 'choice', 'prompt' => ['en' => 'What would you do first?', 'zu' => 'Ungaqala ngani?'], 'difficulty' => null, 'options' => [$o('Fix the chain', $signalArea), $o('Paint the frame', 'creating'), $o('Teach a friend', 'people')]],
            ['kind' => 'choice', 'prompt' => ['en' => 'Which part is most fun?', 'zu' => 'Yiphi ingxenye emnandi?'], 'difficulty' => null, 'options' => [$o('The gears', 'making'), $o('The design', 'creating')]],
            ['kind' => 'choice', 'prompt' => ['en' => 'Who would you ride with?', 'zu' => 'Ungagibela nobani?'], 'difficulty' => null, 'options' => [$o('My team', 'people'), $o('On my own to explore', 'nature')]],
        ],
    ];
}

/** Fake Anthropic: the writer, the second reviewer and the picture checker. */
function fakeDiscoveryAi(array &$log, bool $reviewPasses = true): void
{
    Http::swap(new Factory);
    Http::fake([
        'api.anthropic.com/*' => function (HttpRequest $r) use (&$log, $reviewPasses) {
            $system = (string) $r->data()['system'];
            if (str_contains($system, 'second reviewer of discovery')) {
                $log[] = 'review';
                $body = ['safe' => true, 'age_appropriate' => 5, 'bias' => 5, 'isizulu' => 5, 'mismatched' => $reviewPasses ? [] : ['item 1 option 3: teaching a friend is people, fine; but item 3 option 2 suggests nature weakly'], 'problems' => []];
            } elseif (str_contains($system, 'check pictures')) {
                $log[] = 'vision';
                $body = ['safe' => true, 'has_words' => false, 'matches' => true, 'problems' => []];
            } else {
                $log[] = 'write';
                $body = generatedActivity();
            }

            return Http::response(['content' => [['type' => 'text', 'text' => json_encode($body)]], 'usage' => ['input_tokens' => 900, 'output_tokens' => 700], 'model' => 'claude-sonnet-5-5']);
        },
        'api.openai.com/v1/images/generations' => function () use (&$log) {
            $log[] = 'image';

            return Http::response(['data' => [['b64_json' => base64_encode(str_repeat('RIFF-webp-bytes', 20))]]]);
        },
        'api.openai.com/v1/models/*' => Http::response(['id' => 'gpt-image-1']),
        '*' => Http::response([], 200),
    ]);
    Http::preventStrayRequests();
}

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class, DiscoverySeeder::class]);
    $this->parent = parentUser();
    $this->g = ['Authorization' => 'Bearer '.$this->parent->createToken('phone', ['guardian'])->plainTextToken];
    $this->kid = LearnerProfile::factory()->aged(10)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '5')->value('id'), 'first_name' => 'Thabo']);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('device', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}/discovery";
});

it('suggests one activity for the learner’s own world and lists the rest', function () {
    $list = $this->getJson($this->base, $this->child)->assertOk()->json('data');
    expect($list['activities'])->toHaveCount(3)->and($list['suggested'])->not->toBeNull()
        ->and(collect($list['activities'])->pluck('title')->all())->toContain('The class fair');
    $zu = $this->getJson("{$this->base}?lang=zu", $this->child)->json('data.activities');
    expect(collect($zu)->pluck('title')->all())->toContain('Umbukiso wekilasi');

    $other = parentUser(['email' => 'o@example.co.za', 'phone' => '+27821119999']);
    $this->getJson($this->base, ['Authorization' => 'Bearer '.$other->createToken('p', ['guardian'])->plainTextToken])->assertForbidden();

    $little = DiscoveryActivity::query()->where('world', 'little')->firstOrFail();
    $this->postJson("{$this->base}/{$little->uuid}/attempts", [], $this->child)->assertNotFound(); // another world
});

it('turns answers into Strength Map evidence, and never sends answer keys or signals', function () {
    $fair = DiscoveryActivity::query()->where('title->en', 'The class fair')->firstOrFail();
    $play = $this->postJson("{$this->base}/{$fair->uuid}/attempts", [], $this->child)->assertCreated()->json('data');
    expect(json_encode($play))->not->toContain('signals')->not->toContain('correct');

    $first = $play['items'][0];
    $build = collect($first['options'])->firstWhere('label', 'Build the stalls');
    $this->postJson("{$this->base}/attempts/{$play['attempt']}/responses", ['item' => $first['id'], 'option' => $build['id']], $this->child)->assertOk()->assertJsonPath('data.correct', null);
    $this->postJson("{$this->base}/attempts/{$play['attempt']}/responses", ['item' => $first['id'], 'option' => 999999], $this->child)->assertUnprocessable();

    expect(DB::table('strength_evidence')->where('learner_profile_id', $this->kid->id)->sole()->note)->toBe('You chose “Build the stalls”');
    // Resuming shows what was answered.
    expect($this->postJson("{$this->base}/{$fair->uuid}/attempts", [], $this->child)->json('data.answered'))->toBe([$first['id']]);

    foreach (array_slice($play['items'], 1) as $item) {
        $this->postJson("{$this->base}/attempts/{$play['attempt']}/responses", ['item' => $item['id'], 'option' => $item['options'][3]['id']], $this->child)->assertOk();
    }
    $done = $this->postJson("{$this->base}/attempts/{$play['attempt']}/finish", [], $this->child)->assertOk()->json('data.areas');
    expect($done[0]['key'])->toBe('making')->and($done[0]['says'])->toBe('Something is starting here. Let’s find out more.'); // one activity: never confident
    expect(collect($this->getJson($this->base, $this->child)->json('data.activities'))->firstWhere('title', 'The class fair')['done'])->toBeTrue();
});

it('marks puzzle answers right or wrong and only counts right ones as strengths', function () {
    $puzzles = DiscoveryActivity::query()->where('title->en', 'Puzzle trail')->firstOrFail();
    $play = $this->postJson("{$this->base}/{$puzzles->uuid}/attempts", [], $this->child)->json('data');
    $q = $play['items'][0]; // 2, 4, 6, 8, …
    $ten = collect($q['options'])->firstWhere('label', '10');
    $nine = collect($q['options'])->firstWhere('label', '9');
    $this->postJson("{$this->base}/attempts/{$play['attempt']}/responses", ['item' => $q['id'], 'option' => $nine['id']], $this->child)->assertJsonPath('data.correct', false);
    expect((float) DB::table('strength_evidence')->sole()->value)->toBe(-0.3);
    $this->postJson("{$this->base}/attempts/{$play['attempt']}/responses", ['item' => $q['id'], 'option' => $ten['id']], $this->child)->assertJsonPath('data.correct', true);
    $row = DB::table('strength_evidence')->sole(); // the second answer replaces the first
    expect((float) $row->value)->toBe(0.8)->and($row->kind)->toBe('ability')->and($row->note)->toBe('You solved “What comes next? 2, 4, 6, 8, …”');
});

it('writes, checks, publishes and illustrates activities automatically', function () {
    $log = [];
    fakeDiscoveryAi($log);
    Storage::fake('public');
    app(IntegrationManager::class)->save('anthropic', ['api_key' => 'sk-test'], true);
    app(IntegrationManager::class)->save('openai_images', ['api_key' => 'sk-img'], true);

    $activity = app(DiscoveryGenerator::class)->generate('little');
    expect($activity->status)->toBe('published')->and($activity->setting)->toBe('rural') // the built-ins already use township; ties go in list order
        ->and($activity->checks['review']['pass'])->toBeTrue()->and(array_slice($log, 0, 2))->toBe(['write', 'review']);

    // Publishing queued the pictures (run at once in tests); a second run makes none.
    expect(app(DiscoveryImages::class)->illustrate($activity))->toBe(0)->and(array_count_values($log))->toMatchArray(['image' => 7, 'vision' => 7]);
    $images = DiscoveryImage::query()->get();
    expect($images)->toHaveCount(7)->and($images->every(fn ($i) => $i->status === 'active'))->toBeTrue()
        ->and($images->pluck('tags.skin')->unique()->count())->toBe(4) // balanced across skin tones
        ->and($images->pluck('tags.gender')->unique()->count())->toBe(2);
    Storage::disk('public')->assertExists($images->first()->path);
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'images/generations') && str_contains($r->body(), 'No words') && $r['quality'] === 'low');
    $play = app(DiscoveryPlayer::class)->show($activity->refresh(), 'en');
    expect($play['items'][0]['options'][0]['image'])->toContain('/storage/discovery/');
});

it('keeps an activity out of learners’ hands when the second review disagrees', function () {
    $log = [];
    fakeDiscoveryAi($log, reviewPasses: false);
    app(IntegrationManager::class)->save('anthropic', ['api_key' => 'sk-test'], true);
    Queue::fake();
    $activity = app(DiscoveryGenerator::class)->generate('rising');
    expect($activity->status)->toBe('rejected')->and($activity->checks['review']['mismatched'])->toHaveCount(1);
    Queue::assertNotPushed(IllustrateDiscoveryActivity::class);
    expect(collect($this->getJson($this->base, $this->child)->json('data.activities'))->pluck('title'))->not->toContain('The bike workshop');
});

it('lets HQ edit with versions, roll back, publish, withdraw and ask for more', function () {
    Queue::fake();
    [$editor, $secret] = staffWith2fa('content_editor', 'editor@lumora.co.za');
    signInHq($editor, $secret);
    $fair = DiscoveryActivity::query()->where('title->en', 'The class fair')->firstOrFail();
    $this->get("/hq/discovery?world=rising&activity={$fair->uuid}")->assertOk();

    $body = app(DiscoveryBody::class)->of($fair);
    $body['title']['en'] = 'The big class fair';
    $this->put("/hq/discovery/{$fair->uuid}", ['body' => $body])->assertRedirect();
    expect($fair->refresh()->version)->toBe(2)->and($fair->title['en'])->toBe('The big class fair');
    $body['items'][0]['options'] = [$body['items'][0]['options'][0]];
    $this->put("/hq/discovery/{$fair->uuid}", ['body' => $body])->assertSessionHasErrors('items.0.options');

    $this->post("/hq/discovery/{$fair->uuid}/rollback/1")->assertRedirect();
    expect($fair->refresh()->title['en'])->toBe('The class fair')->and($fair->version)->toBe(3);

    $this->post("/hq/discovery/{$fair->uuid}/status", ['status' => 'withdrawn'])->assertRedirect();
    expect(collect($this->getJson($this->base, $this->child)->json('data.activities'))->pluck('title'))->not->toContain('The class fair');

    app(IntegrationManager::class)->save('anthropic', ['api_key' => 'sk-test'], true);
    $this->post('/hq/discovery/generate', ['world' => 'future', 'focus' => 'nature'])->assertRedirect();
    Queue::assertPushed(GenerateDiscoveryActivity::class, fn ($j) => $j->world === 'future' && $j->focus === 'nature');

    $this->post('/hq/sign-out');
    [$reviewer, $s2] = staffWith2fa('content_reviewer', 'reviewer@lumora.co.za');
    signInHq($reviewer, $s2);
    $this->get('/hq/discovery')->assertOk();
    $this->post("/hq/discovery/{$fair->uuid}/status", ['status' => 'published'])->assertForbidden();
});

it('tests the image provider connection without paying for a picture', function () {
    $log = [];
    fakeDiscoveryAi($log);
    app(IntegrationManager::class)->save('openai_images', ['api_key' => 'sk-img', 'model' => 'gpt-image-1'], true);
    $result = app(IntegrationManager::class)->test('openai_images');
    expect($result->ok)->toBeTrue()->and($result->message)->toContain('gpt-image-1')->and($log)->toBe([]);
    Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'images/generations'));
});

it('suggests this week’s activity on the learner home and serves the Explore and play pages on the website', function () {
    $this->getJson("/api/v1/learners/{$this->kid->uuid}/home", $this->child)->assertOk()->assertJsonPath('data.discovery.kind', fn ($k) => is_string($k) && $k !== ''); // which one depends on the week number
    $fair = DiscoveryActivity::query()->where('title->en', 'The class fair')->firstOrFail();
    $puzzles = DiscoveryActivity::query()->where('title->en', 'Puzzle trail')->firstOrFail();
    foreach (DiscoveryActivity::query()->where('world', 'rising')->where('status', 'published')->get() as $a) {
        $play = $this->postJson("{$this->base}/{$a->uuid}/attempts", [], $this->child)->json('data');
        foreach ($play['items'] as $item) {
            $answer = isset($item['question']) ? ['response' => $item['question']['mode'] === 'order' ? ['order' => collect($item['question']['items'])->pluck('id')->all()] : ['placement' => collect($item['question']['items'])->mapWithKeys(fn ($i) => [$i['id'] => 'g0'])->all()]] : ['option' => $item['options'][0]['id']];
            $this->postJson("{$this->base}/attempts/{$play['attempt']}/responses", ['item' => $item['id']] + $answer, $this->child)->assertOk();
        }
        $this->postJson("{$this->base}/attempts/{$play['attempt']}/finish", [], $this->child)->assertOk();
    }
    $this->getJson("/api/v1/learners/{$this->kid->uuid}/home", $this->child)->assertJsonPath('data.discovery', null); // all done this week

    $this->kid->update(['onboarded_at' => now()]);
    app('auth')->forgetGuards(); // the bearer-token calls above set the API guard
    app(ParentPinService::class)->set($this->parent, '4826', null, true);
    app('auth')->shouldUse('web');
    $this->actingAs($this->parent, 'web')->post("/learn/open/{$this->kid->uuid}")->assertRedirect('/learn/home');
    $this->get('/learn/explore')->assertOk()->assertInertia(fn ($p) => $p->component('learn/Explore'));
    $this->get("/learn/explore/{$fair->uuid}")->assertOk()->assertInertia(fn ($p) => $p->component('learn/Discover')->where('activityUuid', $fair->uuid));
    $this->get('/learn/explore/not-a-uuid')->assertNotFound();
});

it('plays sort and order tasks with the learning drag-and-drop rules, without sending answers (Sprint 8A)', function () {
    $garden = DiscoveryActivity::query()->where('title->en', 'Garden puzzles')->firstOrFail();
    $play = $this->postJson("{$this->base}/{$garden->uuid}/attempts", [], $this->child)->assertCreated()->json('data');
    [$order, $sort] = [$play['items'][0], $play['items'][1]];
    expect($order['question']['interaction'])->toBe('drag_drop')->and($order['question']['mode'])->toBe('order')
        ->and($order['question'])->not->toHaveKey('correct_order')->and($sort['question'])->not->toHaveKey('correct')
        ->and(collect($sort['question']['buckets'])->pluck('label')->all())->toBe(['Living', 'Not living']);

    $right = DB::table('discovery_options')->where('discovery_item_id', $order['id'])->orderBy('position')->pluck('id')->map(fn ($id) => (string) $id)->all();
    $this->postJson("{$this->base}/attempts/{$play['attempt']}/responses", ['item' => $order['id'], 'response' => ['order' => array_reverse($right)]], $this->child)->assertJsonPath('data.correct', false);
    $this->postJson("{$this->base}/attempts/{$play['attempt']}/responses", ['item' => $order['id'], 'response' => ['order' => $right]], $this->child)->assertJsonPath('data.correct', true);
    $e = DB::table('strength_evidence')->sole();
    expect((float) $e->value)->toBe(0.8)->and($e->note)->toBe('You did “Put the growing steps in order.”');

    $placement = DB::table('discovery_options')->where('discovery_item_id', $sort['id'])->get()->mapWithKeys(fn ($o) => [(string) $o->id => 'g'.$o->group])->all();
    $this->postJson("{$this->base}/attempts/{$play['attempt']}/responses", ['item' => $sort['id'], 'response' => ['placement' => $placement]], $this->child)->assertJsonPath('data.correct', true);
    $this->postJson("{$this->base}/attempts/{$play['attempt']}/responses", ['item' => $sort['id']], $this->child)->assertUnprocessable();
});

it('adds a skippable discovery step to onboarding that starts the Strength Map (Sprint 8A)', function () {
    $new = LearnerProfile::factory()->aged(9)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '4')->value('id'), 'first_name' => 'Ayanda']);
    $h = ['Authorization' => 'Bearer '.$this->parent->createToken('device2', ['learner:'.$new->uuid])->plainTextToken];
    $state = $this->getJson("/api/v1/learners/{$new->uuid}/onboarding", $h)->assertOk()->json('data');
    expect($state['steps'])->toContain('discover')->and(array_search('discover', $state['steps'], true))->toBe(array_search('goals', $state['steps'], true) + 1)
        ->and($state['discover']['title'])->toBe('The class fair');

    $play = $this->postJson("/api/v1/learners/{$new->uuid}/discovery/{$state['discover']['activity']}/attempts", [], $h)->assertCreated()->json('data');
    $item = $play['items'][0];
    $this->postJson("/api/v1/learners/{$new->uuid}/discovery/attempts/{$play['attempt']}/responses", ['item' => $item['id'], 'option' => $item['options'][2]['id']], $h)->assertOk();
    $this->putJson("/api/v1/learners/{$new->uuid}/onboarding/discover", [], $h)->assertOk();
    expect($this->getJson("/api/v1/learners/{$new->uuid}/onboarding", $h)->json('data.done'))->toContain('discover')
        ->and(collect($this->getJson("/api/v1/learners/{$new->uuid}/strength-map", $h)->json('data.areas'))->firstWhere('key', 'making')['glow'])->toBeGreaterThan(0);
});

it('lets HQ turn an item into a sort task with groups, and checks every thing has a group (Sprint 8C)', function () {
    Queue::fake();
    [$editor, $secret] = staffWith2fa('content_editor', 'editor@lumora.co.za');
    signInHq($editor, $secret);
    $fair = DiscoveryActivity::query()->where('title->en', 'The class fair')->firstOrFail();
    $body = app(DiscoveryBody::class)->of($fair);
    $body['items'][0] = [
        'kind' => 'sort', 'prompt' => ['en' => 'Sort the stall things', 'zu' => 'Hlela izinto zesitolo'], 'difficulty' => null,
        'groups' => [['en' => 'Food', 'zu' => 'Ukudla'], ['en' => 'Games', 'zu' => 'Imidlalo']],
        'signals' => [['area' => 'leading', 'kind' => 'ability', 'value' => 0.8]],
        'options' => [
            ['label' => ['en' => 'Vetkoek', 'zu' => 'Amagwinya'], 'icon' => '🍩', 'correct' => false, 'signals' => [], 'group' => 0],
            ['label' => ['en' => 'Hoopla', 'zu' => 'Iringi'], 'icon' => '⭕', 'correct' => false, 'signals' => [], 'group' => 1],
            ['label' => ['en' => 'Juice', 'zu' => 'Ijusi'], 'icon' => '🧃', 'correct' => false, 'signals' => [], 'group' => 2],
        ],
    ];
    $this->put("/hq/discovery/{$fair->uuid}", ['body' => $body])->assertSessionHasErrors('items.0.options'); // group 2 does not exist
    $body['items'][0]['options'][2]['group'] = 0;
    $this->put("/hq/discovery/{$fair->uuid}", ['body' => $body])->assertRedirect()->assertSessionHasNoErrors();
    $saved = app(DiscoveryBody::class)->of($fair->refresh());
    expect($saved['items'][0]['kind'])->toBe('sort')->and($saved['items'][0]['groups'][1]['en'])->toBe('Games')
        ->and(collect($saved['items'][0]['options'])->pluck('group')->all())->toBe([0, 1, 0]);
});
