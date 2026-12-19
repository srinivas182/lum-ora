<?php

use App\Domain\Content\ContentEngine;
use App\Domain\Content\ContentSchema;
use App\Domain\Content\MathsVerifier;
use App\Domain\Curriculum\CurriculumBuilder;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Platform\PlatformSettings;
use App\Models\ContentCheck;
use App\Models\ContentItem;
use App\Models\ContentJob;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Subject;
use App\Models\Topic;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** A practice question; $answer lets a test make the answer key wrong. */
function question(int $n, int $d, string $answer = '7'): array
{
    // Distinct stems: the bank's duplicate check (4C) rejects near-identical questions.
    $words = ['oranges', 'taxis', 'mielies', 'chickens', 'marbles', 'buses', 'books', 'goats', 'pencils', 'apples'];
    $tag = substr(md5("{$n}-{$d}-".random_int(1, PHP_INT_MAX)), 0, 10);

    return ['stem' => "{$tag}: Thandi has 3 {$words[$n % 10]} and gets 4 more {$words[($n + $d) % 10]}. How many now?", 'interaction' => 'numeric', 'answer' => $answer, 'tolerance' => 0, 'check_expression' => '3 + 4', 'solution' => ['Add 3 and 4.'], 'skills' => ['addition']];
}

/**
 * Fakes the AI: generation answers by the kind of prompt, review passes
 * unless told otherwise. Records every review so tests can count them.
 */
function fakeAi(array &$log, ?Closure $practice = null, bool $reviewPasses = true): void
{
    Http::swap(new Factory);
    Http::fake(['api.anthropic.com/*' => function (HttpRequest $r) use (&$log, $practice, $reviewPasses) {
        $system = (string) $r->data()['system'];
        $prompt = (string) $r->data()['messages'][0]['content'][0]['text'];
        if (str_contains($system, 'strict reviewer')) {
            $log[] = 'review';
            $score = $reviewPasses ? 5 : 2;
            $body = ['accuracy' => $score, 'caps_alignment' => 5, 'age_appropriate' => 5, 'language' => 5, 'bias' => 5, 'safe' => true, 'problems' => $reviewPasses ? [] : ['The answer is wrong.']];
        } elseif (str_contains($prompt, 'ONE short explanation')) {
            $log[] = 'explanation';
            $body = ['title' => 'Adding numbers', 'paragraphs' => ['When we add, we put groups together.'], 'key_terms' => [['term' => 'sum', 'meaning' => 'the answer to an addition']], 'read_aloud' => 'When we add, we put groups together.'];
        } elseif (str_contains($prompt, 'worked examples')) {
            $log[] = 'worked';
            $body = ['items' => [
                ['problem' => 'Thabo has 3 oranges and gets 4 more.', 'steps' => [['text' => 'Start with 3.'], ['text' => 'Count on 4: 7.']], 'answer' => '7', 'check_expression' => '3+4'],
                ['problem' => 'A taxi has 12 people and 5 get off.', 'steps' => [['text' => 'Start with 12.'], ['text' => 'Take away 5: 7.']], 'answer' => '7', 'check_expression' => '12-5'],
            ]];
        } else {
            preg_match('/Write (\d+) different practice questions at difficulty (\d)/', $prompt, $m);
            $log[] = 'practice';
            $count = (int) $m[1];
            $d = (int) $m[2];
            $body = ['items' => array_map(fn ($i) => $practice ? $practice($i, $d, $prompt) : question($i, $d), range(1, $count))];
        }

        return Http::response(['content' => [['type' => 'text', 'text' => json_encode($body)]], 'usage' => ['input_tokens' => 1000, 'output_tokens' => 500]]);
    }, '*' => Http::response(['messages' => [['messageId' => 'x']], 'id' => 'x'], 201)]);
    Http::preventStrayRequests();
}

beforeEach(function () {
    seedRoles();
    enableMessaging();
    $this->seed(CurriculumSeeder::class);
    app(IntegrationManager::class)->save('anthropic', ['api_key' => 'sk-test'], true);
    app(IntegrationManager::class)->makePrimary('anthropic');
    app(PlatformSettings::class)->set('content_items_per_topic', 10, null);

    $builder = app(CurriculumBuilder::class);
    $g4 = Grade::where('code', '4')->first();
    $rows = ['term,title,weeks,outcomes'];
    foreach ([1, 2, 3, 4] as $t) {
        $rows[] = "{$t},Addition {$t},10,Add whole numbers";
    }
    $builder->save($g4, Subject::where('code', 'MATH')->first(), $builder->draftFromCsv(implode("\n", $rows)), 'csv', null, null);
    $this->topic = Topic::active()->where('title', 'Addition 1')->first();
    $this->engine = app(ContentEngine::class);
    $this->log = [];
});

it('validates content bodies and verifies maths answers', function () {
    $schema = new ContentSchema;
    expect($schema->validate('practice_item', question(1, 1)))->toBe([])
        ->and($schema->validate('practice_item', ['stem' => 'Pick one', 'interaction' => 'multiple_choice', 'options' => [['id' => 'a', 'text' => '1'], ['id' => 'b', 'text' => '1']], 'correct' => 'c', 'solution' => ['x']]))
        ->toContain('Two options say the same thing.', '“correct” must be one of the option ids.')
        ->and($schema->validate('explanation', ['title' => 'Shapes', 'paragraphs' => ['A square has four sides.'], 'read_aloud' => 'A square has four sides.', 'diagram_svg' => '<svg onload="alert(1)"></svg>']))
        ->toContain('The diagram contains scripts, events or links.');

    expect($this->engine->verifyMaths('practice_item', question(1, 1, '8'), true)['pass'])->toBeFalse()
        ->and($this->engine->verifyMaths('practice_item', question(1, 1, '7'), true)['pass'])->toBeTrue()
        ->and($this->engine->verifyMaths('practice_item', ['interaction' => 'numeric', 'answer' => '7'], true)['note'])->toContain('needs a check expression')
        ->and($this->engine->verifyMaths('practice_item', ['interaction' => 'multiple_choice', 'options' => [['id' => 'a', 'text' => '3/4'], ['id' => 'b', 'text' => '0.75']], 'correct' => 'a', 'check_expression' => '6/8'], true)['note'])->toBe('Another option is also correct.')
        ->and((new MathsVerifier)->evaluate('(2 + 3) × 4 − 10% '))->toEqualWithDelta(19.9, 1e-9);
});

it('fills a topic automatically: generate, check, publish', function () {
    fakeAi($this->log);
    $job = ContentJob::create(['topic_id' => $this->topic->id, 'language' => 'en', 'status' => 'queued']);
    $this->engine->fill($job);

    expect($job->refresh()->status)->toBe('done')->and($job->published)->toBe(13)->and($job->failed)->toBe(0)
        ->and(ContentItem::where('status', 'published')->count())->toBe(13)
        ->and(ContentItem::where('type', 'practice_item')->where('difficulty', 5)->count())->toBe(2)
        ->and(ContentCheck::where('result', 'pass')->count())->toBe(13 * 4)
        ->and($this->engine->needs($this->topic, 'en'))->toBe(['explanation' => 0, 'worked_example' => 0, 'practice' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0]])
        ->and(DB::table('ai_usage')->where('purpose', 'content_review')->count())->toBe(13);
    Http::assertNotSent(fn ($r) => array_key_exists('temperature', $r->data()));
});

it('regenerates a wrong answer with feedback, and leaves it as a draft after three tries', function () {
    $calls = 0;
    fakeAi($this->log, function (int $i, int $d, string $prompt) use (&$calls) {
        $calls++;

        // First attempt for each question has a wrong key; the retry (which carries feedback) is right.
        return question($i, $d, str_contains($prompt, 'previous attempt failed') ? '7' : '8');
    });
    $items = $this->engine->generate($this->topic->load(['grade', 'subject', 'outcomes']), 'practice_item', 'en', 3, 1);

    expect($items[0]->status)->toBe('published')->and($items[0]->attempts)->toBe(2)->and($items[0]->versions()->count())->toBe(2)
        ->and(ContentCheck::where('check', 'maths_verify')->where('result', 'fail')->first()->details['note'])->toContain('working gives 7');

    fakeAi($this->log, fn ($i, $d) => question($i, $d, '9'));
    $stuck = $this->engine->generate($this->topic, 'practice_item', 'en', 3, 1)[0];
    expect($stuck->status)->toBe('draft')->and($stuck->attempts)->toBe(3)->and($stuck->published_version_id)->toBeNull();
});

it('does not publish what the reviewer rejects', function () {
    fakeAi($this->log, reviewPasses: false);
    $item = $this->engine->generate($this->topic->load(['grade', 'subject', 'outcomes']), 'explanation', 'en', null, 1)[0];
    expect($item->status)->toBe('draft')->and(ContentCheck::where('check', 'ai_review')->where('result', 'fail')->count())->toBe(3);
});

it('pauses bulk generation at the monthly budget', function () {
    fakeAi($this->log);
    app(PlatformSettings::class)->set('ai_monthly_budget_usd', 0, null);
    $job = ContentJob::create(['topic_id' => $this->topic->id, 'language' => 'en', 'status' => 'queued']);
    $this->engine->fill($job);

    expect($job->refresh()->status)->toBe('paused')->and($this->log)->toBe([]);
});

it('hides a reported item for that learner, and withdraws and replaces it after two reports', function () {
    fakeAi($this->log);
    $this->engine->fill(ContentJob::create(['topic_id' => $this->topic->id, 'language' => 'en', 'status' => 'queued']));
    $parent = parentUser();
    $kids = LearnerProfile::factory()->count(2)->create(['guardian_user_id' => $parent->id, 'grade_id' => $this->topic->grade_id]);
    $h = ['Authorization' => 'Bearer '.$parent->createToken('phone', ['guardian'])->plainTextToken];

    $lesson = $this->getJson("/api/v1/learners/{$kids[0]->uuid}/topics/{$this->topic->uuid}/lesson", $h)->assertOk()
        ->assertJsonPath('data.coming_soon', false)->assertJsonPath('data.explanation.body.title', 'Adding numbers')->assertJsonCount(2, 'data.worked_examples')->json('data');
    $example = $lesson['worked_examples'][0]['uuid'];

    // First report: hidden for this learner; the reviewer looks again and keeps it.
    $this->postJson("/api/v1/learners/{$kids[0]->uuid}/content/{$example}/report", ['reason' => 'wrong_answer'], $h)->assertCreated();
    $this->getJson("/api/v1/learners/{$kids[0]->uuid}/topics/{$this->topic->uuid}/lesson", $h)->assertJsonCount(1, 'data.worked_examples');
    $this->getJson("/api/v1/learners/{$kids[1]->uuid}/topics/{$this->topic->uuid}/lesson", $h)->assertJsonCount(2, 'data.worked_examples');
    expect(ContentItem::where('uuid', $example)->value('status'))->toBe('published');

    // Second learner: withdrawn for everyone and a replacement published.
    $this->postJson("/api/v1/learners/{$kids[1]->uuid}/content/{$example}/report", ['reason' => 'confusing', 'details' => 'I did not get step 2'], $h)->assertCreated();
    $old = ContentItem::where('uuid', $example)->first();
    expect($old->status)->toBe('archived')
        ->and(ContentItem::where('replaces_id', $old->id)->value('status'))->toBe('published');
    $this->getJson("/api/v1/learners/{$kids[1]->uuid}/topics/{$this->topic->uuid}/lesson", $h)->assertJsonCount(2, 'data.worked_examples');
});

it('withdraws a reported item when the recheck fails', function () {
    fakeAi($this->log);
    $item = $this->engine->generate($this->topic->load(['grade', 'subject', 'outcomes']), 'explanation', 'en', null, 1)[0];
    $parent = parentUser();
    $kid = LearnerProfile::factory()->create(['guardian_user_id' => $parent->id, 'grade_id' => $this->topic->grade_id]);

    fakeAi($this->log, reviewPasses: false);
    $this->postJson("/api/v1/learners/{$kid->uuid}/content/{$item->uuid}/report", ['reason' => 'typo'], ['Authorization' => 'Bearer '.$parent->createToken('phone', ['guardian'])->plainTextToken])->assertCreated();
    expect(in_array($item->refresh()->status, ['withdrawn', 'archived'], true))->toBeTrue();
});

it('shows "Coming soon" for a topic without content', function () {
    $parent = parentUser();
    $kid = LearnerProfile::factory()->create(['guardian_user_id' => $parent->id, 'grade_id' => $this->topic->grade_id]);
    $this->getJson("/api/v1/learners/{$kid->uuid}/topics/{$this->topic->uuid}/lesson", ['Authorization' => 'Bearer '.$parent->createToken('phone', ['guardian'])->plainTextToken])->assertOk()->assertJsonPath('data.coming_soon', true);
});

it('runs HQ → Content for editors and reviewers, not support', function () {
    fakeAi($this->log);
    [$editor, $secret] = staffWith2fa('content_editor', 'ed@lumora.co.za');
    signInHq($editor, $secret);

    $this->get('/hq/content?grade=4&subject=MATH')->assertOk()->assertInertia(fn ($p) => $p->component('hq/Content')->has('topics', 4)->where('aiReady', true));
    $this->post("/hq/content/topics/{$this->topic->id}/fill", ['language' => 'en'])->assertSessionHas('status');
    expect(ContentItem::where('status', 'published')->count())->toBe(13);

    $this->get("/hq/content?grade=4&subject=MATH&topic={$this->topic->uuid}")->assertInertia(fn ($p) => $p->has('selected.items', 13));

    $item = ContentItem::where('type', 'practice_item')->first();
    $bad = question(1, 1, '8');
    $this->put("/hq/content/items/{$item->uuid}", ['body' => json_encode($bad)])->assertSessionHas('error');
    expect($item->refresh()->versions()->count())->toBe(2)->and($item->publishedVersion->number)->toBe(1);
    $this->put("/hq/content/items/{$item->uuid}", ['body' => json_encode(question(1, 1, '7') + ['stem' => 'Edited: what is 3 + 4?'])])->assertSessionHas('status');
    expect($item->refresh()->publishedVersion->number)->toBe(3)->and($item->source)->toBe('human');
    $first = $item->versions()->where('number', 1)->first();
    $this->post("/hq/content/items/{$item->uuid}/rollback/{$first->id}")->assertSessionHas('status');
    expect($item->refresh()->published_version_id)->toBe($first->id);

    $this->post("/hq/content/items/{$item->uuid}/withdraw")->assertSessionHas('status');
    expect(ContentItem::where('replaces_id', $item->id)->value('status'))->toBe('published');

    $this->post('/hq/sign-out');
    [$reviewer, $s2] = staffWith2fa('content_reviewer', 'rev@lumora.co.za');
    signInHq($reviewer, $s2);
    $this->get('/hq/content')->assertOk();
    $this->put("/hq/content/items/{$item->uuid}", ['body' => '{}'])->assertForbidden();

    $this->post('/hq/sign-out');
    [$support, $s3] = staffWith2fa('support', 'sam@lumora.co.za');
    signInHq($support, $s3);
    $this->get('/hq/content')->assertForbidden();
});
