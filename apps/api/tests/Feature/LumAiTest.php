<?php

use App\Domain\Billing\EntitlementService;
use App\Domain\Consent\ConsentLedger;
use App\Domain\Consent\ConsentPurpose;
use App\Domain\Curriculum\CurriculumBuilder;
use App\Domain\Curriculum\LearnerSubjects;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Lum\Glossary;
use App\Domain\Lum\LumTutor;
use App\Domain\Lum\MathsCheck;
use App\Domain\Lum\Safety;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AssessmentAttempt;
use App\Models\ContentItem;
use App\Models\ContentVersion;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Plan;
use App\Models\Subject;
use App\Models\Subscription;
use App\Models\Topic;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** Queue of model replies; each call takes the next one (the last repeats). */
function lumReplies(array $replies): void
{
    Http::swap(new Factory);
    Http::preventStrayRequests();
    $i = 0;
    Http::fake([
        'api.anthropic.com/*' => function () use (&$i, $replies) {
            $r = $replies[min($i++, count($replies) - 1)];

            return Http::response(['content' => [['type' => 'text', 'text' => is_string($r) ? $r : json_encode($r)]], 'usage' => ['input_tokens' => 800, 'output_tokens' => 120], 'model' => 'claude-sonnet-5-5']);
        },
        '*' => Http::response([], 200),
    ]);
}

beforeEach(function () {
    seedRoles();
    Storage::fake('local');
    $this->seed([CurriculumSeeder::class, PlanSeeder::class]);
    Date::setTestNow('2027-02-01 08:00:00');
    $b = app(CurriculumBuilder::class);
    $grade = Grade::where('code', '4')->first();
    $b->save($grade, Subject::where('code', 'MATH')->first(), $b->draftFromCsv("term,title\n1,Common fractions\n2,Shapes\n3,Time\n4,Data"), 'csv', null, null);
    $this->topic = Topic::active()->where('title', 'Common fractions')->first();
    $mk = function (string $type, array $body, int $difficulty = 2) {
        $i = ContentItem::create(['topic_id' => $this->topic->id, 'type' => $type, 'difficulty' => $difficulty, 'language' => 'en', 'status' => 'draft', 'source' => 'ai']);
        $v = ContentVersion::create(['content_item_id' => $i->id, 'number' => 1, 'created_at' => now(), 'body' => $body]);
        $i->update(['current_version_id' => $v->id, 'published_version_id' => $v->id, 'status' => 'published']);

        return $i->refresh();
    };
    $mk('explanation', ['title' => 'Common fractions', 'paragraphs' => ['A fraction names equal parts of a whole. The denominator is the number of equal parts.', 'Equivalent fractions name the same amount, like one half and two quarters.'], 'read_aloud' => 'x']);
    $this->item = $mk('practice_item', ['stem' => 'What is 3/8 + 2/8?', 'interaction' => 'numeric', 'answer' => '5/8', 'solution' => ['The denominators are the same, so add the numerators: 3 + 2 = 5.', 'Keep the denominator: 5/8.']]);

    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(10)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => $grade->id, 'first_name' => 'Ayanda']);
    app(LearnerSubjects::class)->choose($this->kid, ['EN_HL', 'AF_FAL'], $this->parent, true);
    app(ConsentLedger::class)->record($this->kid, $this->parent, ConsentPurpose::AiTutor, true);
    Subscription::create(['learner_profile_id' => $this->kid->id, 'plan_id' => Plan::where('key', 'premium')->value('id'), 'source' => 'web', 'gateway' => 'payfast', 'status' => 'active', 'current_period_end' => now()->addMonth()]);
    app(IntegrationManager::class)->save('anthropic', ['api_key' => 'sk-test'], true);
    $this->h = ['Authorization' => 'Bearer '.$this->parent->createToken('device', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->url = "/api/v1/learners/{$this->kid->uuid}/lum/messages";
});

it('indexes published lessons into passages and drops them when withdrawn', function () {
    expect(DB::table('content_chunks')->where('topic_id', $this->topic->id)->count())->toBe(3);
    $this->item->update(['status' => 'withdrawn']);
    expect(DB::table('content_chunks')->where('content_item_id', $this->item->id)->count())->toBe(0);
});

it('climbs the hint ladder and keeps the answer back until the learner has tried', function () {
    lumReplies([
        ['reply' => 'Look at the bottom numbers. What do you notice?', 'in_curriculum' => true, 'sources' => [1]],
        ['reply' => 'When the denominators match, you add only the tops. Try 1/4 + 2/4 first.', 'in_curriculum' => true, 'sources' => [1]],
        ['reply' => 'So the answer is 5/8!', 'in_curriculum' => true, 'sources' => []],           // leak at rung 3 → retried
        ['reply' => 'First step: 3 + 2 = 5 on top. What goes on the bottom?', 'in_curriculum' => true, 'sources' => []],
        ['reply' => 'Here is the whole way: 3/8 + 2/8 = 5/8 because the eighths stay the same.', 'in_curriculum' => true, 'sources' => []],
    ]);
    $ctx = ['type' => 'item', 'item' => $this->item->uuid, 'attempts' => 0];
    $r1 = $this->postJson($this->url, ['text' => 'help', 'context' => $ctx], $this->h)->assertCreated()->json('data');
    expect($r1['reply']['rung'])->toBe(1)->and($r1['reply']['sources'][0]['title'])->toBe('Common fractions')->and($r1['remaining_today'])->toBe(29);

    $c = $r1['conversation'];
    expect($this->postJson($this->url, ['text' => 'more', 'conversation' => $c, 'context' => $ctx], $this->h)->json('data.reply.rung'))->toBe(2);
    $r3 = $this->postJson($this->url, ['text' => 'more', 'conversation' => $c, 'context' => $ctx], $this->h)->json('data.reply');
    expect($r3['rung'])->toBe(3)->and($r3['text'])->not->toContain('5/8')->and($r3['text'])->toContain('First step');
    // No attempt yet: still a step, not the whole answer.
    expect($this->postJson($this->url, ['text' => 'just tell me', 'conversation' => $c, 'context' => $ctx], $this->h)->json('data.reply.rung'))->toBe(3);
    $r5 = $this->postJson($this->url, ['text' => 'I tried 5/16', 'conversation' => $c, 'context' => array_merge($ctx, ['attempts' => 1])], $this->h)->json('data.reply');
    expect($r5['rung'])->toBe(4)->and($r5['text'])->toContain('5/8');

    // The provider never sees the child's name, and is given the lesson.
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'anthropic') && ! str_contains($r->body(), 'Ayanda') && str_contains($r->body(), 'denominator is the number of equal parts'));
});

it('checks the maths and falls back rather than send a wrong sum', function () {
    lumReplies([['reply' => 'Remember 3 + 2 = 6 here.', 'in_curriculum' => true, 'sources' => []]]);
    $reply = $this->postJson($this->url, ['text' => 'what is 3/8 and 2/8 together'], $this->h)->assertCreated()->json('data.reply');
    expect($reply['text'])->toBe(LumTutor::SAFE_FALLBACK);
    expect(AiMessage::where('role', 'lumi')->latest('id')->first()->flags['maths'])->toContain('3 + 2 = 6');
});

it('does not help during a test, without plan, consent or past the daily limit', function () {
    lumReplies([['reply' => 'Hi!', 'in_curriculum' => true, 'sources' => []]]);
    AssessmentAttempt::forceCreate(['uuid' => (string) str()->uuid(), 'learner_profile_id' => $this->kid->id, 'topic_id' => $this->topic->id, 'kind' => 'test', 'language' => 'en', 'status' => 'in_progress', 'items' => [], 'position' => 0, 'started_at' => now()]);
    $this->postJson($this->url, ['text' => 'help'], $this->h)->assertStatus(423)->assertJsonPath('reason', 'test');
    AssessmentAttempt::query()->update(['status' => 'done', 'finished_at' => now()]);

    DB::table('ai_messages')->insert(array_map(fn () => ['uuid' => (string) str()->uuid(), 'ai_conversation_id' => AiConversation::create(['learner_profile_id' => $this->kid->id])->id, 'learner_profile_id' => $this->kid->id, 'role' => 'learner', 'text' => 'q', 'created_at' => now()], range(1, 30)));
    $this->postJson($this->url, ['text' => 'help'], $this->h)->assertStatus(429)->assertJsonPath('reason', 'limit');
    // Midnight in Johannesburg resets the count.
    Date::setTestNow('2027-02-01 22:30:00');
    $this->postJson($this->url, ['text' => 'help'], $this->h)->assertCreated();

    Subscription::query()->delete();
    EntitlementService::forget($this->kid->id);
    $this->postJson($this->url, ['text' => 'help'], $this->h)->assertStatus(423)->assertJsonPath('reason', 'plan');

    app(ConsentLedger::class)->record($this->kid, $this->parent, ConsentPurpose::AiTutor, false);
    $this->getJson("/api/v1/learners/{$this->kid->uuid}/lum", $this->h)->assertOk()->assertJsonPath('data.reason', 'consent');
});

it('answers a child at risk with care and helplines, alerts the parent, and sends nothing to the model', function () {
    enableMessaging();
    lumReplies([['reply' => 'unused', 'in_curriculum' => true, 'sources' => []]]);
    Http::fake(['api.brevo.com/*' => Http::response(['messageId' => 'x'], 201), 'api.bulksms.com/*' => Http::response([['id' => 'b']], 201)]);
    $reply = $this->postJson($this->url, ['text' => 'i want to die'], $this->h)->assertCreated()->json('data.reply');
    expect($reply['helplines'])->toBeTrue()->and($reply['text'])->toContain('116');
    Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'anthropic'));
    Http::assertSent(fn (HttpRequest $r) => (str_contains($r->url(), 'brevo') || str_contains($r->url(), 'bulksms')) && ! str_contains($r->body(), 'want to die'));
    expect(AiConversation::first()->flagged)->toBeTrue();
});

it('reads a photo question, refuses faces, and deletes unsaved photos', function () {
    lumReplies([
        ['safe' => true, 'reason' => null, 'question' => 'What is 3/8 + 2/8?'],
        ['reply' => 'What do you notice about the denominators?', 'in_curriculum' => true, 'sources' => [1]],
        ['safe' => false, 'reason' => 'face', 'question' => ''],
    ]);
    $photo = UploadedFile::fake()->image('hw.jpg', 600, 400);
    $r = $this->post($this->url, ['image' => $photo], $this->h + ['Accept' => 'application/json'])->assertCreated()->json('data');
    expect($r['question']['input'])->toBe('photo')->and($r['question']['text'])->toContain('3/8 + 2/8')->and($r['reply']['text'])->toContain('denominators');
    expect(Storage::disk('local')->files('lum/images'))->toHaveCount(1);

    $face = $this->post($this->url, ['image' => UploadedFile::fake()->image('me.jpg')], $this->h + ['Accept' => 'application/json'])->json('data.reply.text');
    expect($face)->toContain('photos of people')->and(Storage::disk('local')->files('lum/images'))->toHaveCount(1);

    Date::setTestNow(now()->addHours(2));
    $this->artisan('lum:prune')->assertSuccessful();
    expect(Storage::disk('local')->files('lum/images'))->toHaveCount(0);
});

it('lets a parent read a younger child’s chats but not a teen’s', function () {
    lumReplies([['reply' => 'Hello! What are you learning?', 'in_curriculum' => true, 'sources' => []]]);
    $c = $this->postJson($this->url, ['text' => 'hi'], $this->h)->json('data.conversation');
    $g = ['Authorization' => 'Bearer '.$this->parent->createToken('phone', ['guardian'])->plainTextToken];
    $this->getJson("/api/v1/learners/{$this->kid->uuid}/lum/conversations/{$c}", $g)->assertOk()->assertJsonCount(2, 'data.messages');

    $this->kid->update(['date_of_birth' => now()->subYears(15)]);
    $this->getJson("/api/v1/learners/{$this->kid->uuid}/lum/conversations", $g)->assertOk()->assertJsonPath('meta.private', true)->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/learners/{$this->kid->uuid}/lum/conversations/{$c}", $g)->assertForbidden();
    $this->getJson("/api/v1/learners/{$this->kid->uuid}/lum/conversations", $this->h)->assertOk();
});

it('checks arithmetic claims exactly', function () {
    $m = app(MathsCheck::class);
    expect($m->wrongClaims('3 + 4 = 7 and 12 × 3 = 36 and 10 000 - 1 = 9 999'))->toBe([])
        ->and($m->wrongClaims('So 7 x 8 = 54.'))->toBe(['7*8 = 54'])
        ->and($m->wrongClaims('3/8 + 2/8 = 5/8'))->toBe([])
        ->and($m->wrongClaims('(2 + 3) * 4 = 20, 1/2 + 1/4 = 3/4'))->toBe([])
        ->and($m->wrongClaims('1/2 + 1/3 = 2/5'))->toHaveCount(1)
        ->and($m->evaluate('2 +'))->toBeNull();
});

it('removes personal details before text leaves Lumora', function () {
    $s = app(Safety::class);
    expect($s->scrub('I am Ayanda, call 082 555 1234 or ayanda@mail.co.za, ID 0801015009087, 12 Long Street', ['Ayanda']))
        ->toBe('I am the learner, call [phone] or [email], ID [id number], [address]');
});

it('gives young learners tap-to-answer choices and keeps thumbs feedback', function () {
    lumReplies([['reply' => 'Which is bigger?', 'in_curriculum' => true, 'sources' => [], 'choices' => [['emoji' => '🍕', 'text' => 'Half'], ['emoji' => '🍰', 'text' => 'A quarter'], ['emoji' => '🙂', 'text' => 'kill yourself'], ['emoji' => 'x', 'text' => 'four']]]]);
    $this->kid->update(['date_of_birth' => now()->subYears(6)]);
    $r = $this->postJson($this->url, ['text' => 'fractions'], $this->h)->assertCreated()->json('data.reply');
    // At most three, cleaned: the unsafe choice is dropped by moderation.
    expect(collect($r['choices'])->pluck('text')->all())->toBe(['Half', 'A quarter'])
        ->and($r['choices'][0])->toBe(['emoji' => '🍕', 'text' => 'Half']);

    $this->postJson("/api/v1/learners/{$this->kid->uuid}/lum/messages/{$r['uuid']}/feedback", ['feedback' => 'down', 'reason' => 'confusing'], $this->h)->assertOk();
    expect(AiMessage::where('uuid', $r['uuid'])->first())->feedback->toBe('down')->feedback_reason->toBe('confusing');
    $question = AiMessage::where('role', 'learner')->first();
    $this->postJson("/api/v1/learners/{$this->kid->uuid}/lum/messages/{$question->uuid}/feedback", ['feedback' => 'up'], $this->h)->assertNotFound();
});

it('runs Studio tools only for 14 and over, about the topic', function () {
    lumReplies([['reply' => '- **Fractions** name equal parts', 'in_curriculum' => true, 'sources' => [1]]]);
    $ctx = ['type' => 'topic', 'topic' => $this->topic->uuid, 'tool' => 'summarise'];
    $this->kid->update(['date_of_birth' => now()->subYears(15)]);
    $r = $this->postJson($this->url, ['text' => 'Summarise this lesson for me.', 'context' => $ctx], $this->h)->assertCreated()->json('data.reply');
    expect($r['tool'])->toBe('summarise')->and($r['choices'])->toBe([]);
    Http::assertSent(fn (HttpRequest $q) => str_contains($q->url(), 'anthropic') && str_contains($q->body(), 'bullet points'));

    $this->kid->update(['date_of_birth' => now()->subYears(10)]);
    expect($this->postJson($this->url, ['text' => 'x', 'context' => $ctx], $this->h)->json('data.reply.tool'))->toBeNull();
    $this->postJson($this->url, ['text' => 'x', 'context' => ['tool' => 'hack']], $this->h)->assertUnprocessable();
});

it('explains a question without solving it, and explains the learner’s own answer after', function () {
    lumReplies([
        ['reply' => 'This asks you to add two fractions with the same bottom number.', 'in_curriculum' => true, 'sources' => []],
        ['reply' => 'You added the bottoms too: 8 + 8. Keep the denominator: 3/8 + 2/8 = 5/8.', 'in_curriculum' => true, 'sources' => []],
    ]);
    $base = "/api/v1/learners/{$this->kid->uuid}/lum/explain";
    $before = $this->postJson($base, ['item' => $this->item->uuid], $this->h)->assertCreated()->json('data.reply');
    expect($before['rung'])->toBe(1);
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), 'anthropic') && str_contains($r->body(), 'WITHOUT solving it'));

    $after = $this->postJson($base, ['item' => $this->item->uuid, 'response' => ['value' => '5/16']], $this->h)->assertCreated()->json('data.reply');
    expect($after['rung'])->toBe(4)->and($after['text'])->toContain('5/8');
    Http::assertSent(function (HttpRequest $r): bool {
        $text = '';
        $data = $r->data();
        array_walk_recursive($data, function ($v) use (&$text): void {
            $text .= is_string($v) ? $v."\n" : '';
        });

        return str_contains($text, 'THEIR answer') && str_contains($text, 'learner’s answer: {"value":"5\\/16"}');
    });
});

it('answers in isiZulu with agreed terms, checked by back-translation', function () {
    DB::table('glossary_terms')->insert([
        ['subject_id' => $this->topic->subject_id, 'term' => 'denominator', 'language' => 'zu', 'translation' => 'inombolo engezansi', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
        ['subject_id' => $this->topic->subject_id, 'term' => 'numerator', 'language' => 'zu', 'translation' => 'inombolo engenhla', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()],
    ]);
    lumReplies([
        ['reply' => 'Bheka i-denominator. Yini oyiqaphelayo?', 'in_curriculum' => true, 'sources' => []],
        ['english' => 'Look at the denominator. What do you notice?'],
    ]);
    $r = $this->postJson($this->url, ['text' => 'ngisize', 'context' => ['type' => 'item', 'item' => $this->item->uuid, 'language' => 'zu']], $this->h)->assertCreated()->json('data.reply');
    expect($r['language'])->toBe('zu')
        ->and($r['text'])->toContain('Amagama: denominator — inombolo engezansi')
        ->and($r['text'])->not->toContain('numerator —');
    Http::assertSent(fn (HttpRequest $q) => str_contains($q->body(), 'Write your reply in isiZulu') && str_contains((string) json_decode($q->body(), true)['system'], 'numerator — inombolo engenhla'));
    expect(AiMessage::where('role', 'lumi')->latest('id')->first()->flags['back_translation'])->toContain('denominator');
});

it('replaces an isiZulu reply whose back-translation gives the answer away', function () {
    lumReplies([
        ['reply' => 'Impendulo yi-5/8.', 'in_curriculum' => true, 'sources' => []],
        ['english' => 'The answer is 5/8.'],
    ]);
    $r = $this->postJson($this->url, ['text' => 'ngisize', 'context' => ['type' => 'item', 'item' => $this->item->uuid, 'language' => 'zu']], $this->h)->json('data.reply');
    expect($r['text'])->toBe(LumTutor::SAFE_FALLBACK_ZU);
});

it('builds a glossary only from terms a second model confirms, and replaces reported terms', function () {
    $g = app(Glossary::class);
    lumReplies([
        ['terms' => [['term' => 'Numerator', 'translation' => 'inombolo engenhla'], ['term' => 'denominator', 'translation' => 'wrong words'], ['term' => 'fraction', 'translation' => 'ingxenye']]],
        ['ok' => [1, 3]],
        ['translation' => 'inombolo ephezulu'],
        ['ok' => [1]],
    ]);
    $subject = Subject::find($this->topic->subject_id);
    expect($g->build($subject, 'zu'))->toBe(['added' => 2, 'rejected' => 1]);
    expect($g->terms($subject->id, 'zu')->pluck('term')->all())->toBe(['fraction', 'numerator']);

    // A rebuild never re-adds or resets existing terms.
    DB::table('glossary_terms')->where('term', 'fraction')->update(['status' => 'withdrawn']);
    lumReplies([['terms' => [['term' => 'fraction', 'translation' => 'ingxenye']]], ['ok' => [1]]]);
    expect($g->build($subject, 'zu'))->toBe(['added' => 0, 'rejected' => 0]);

    lumReplies([['translation' => 'inombolo ephezulu'], ['ok' => [1]]]);
    foreach (range(1, 3) as $i) {
        $g->report($subject->id, 'zu', ['numerator']);
    }
    expect(DB::table('glossary_terms')->where('term', 'numerator')->where('status', 'active')->value('translation'))->toBe('inombolo ephezulu');
});

it('withdraws a reported reply and counts its terms', function () {
    DB::table('glossary_terms')->insert(['subject_id' => $this->topic->subject_id, 'term' => 'denominator', 'language' => 'zu', 'translation' => 'inombolo engezansi', 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    lumReplies([['reply' => 'Bheka i-denominator — inombolo engezansi.', 'in_curriculum' => true, 'sources' => []], ['english' => 'Look at the denominator.']]);
    $r = $this->postJson($this->url, ['text' => 'ngisize', 'context' => ['type' => 'topic', 'topic' => $this->topic->uuid, 'language' => 'zu']], $this->h)->json('data');
    $this->postJson("/api/v1/learners/{$this->kid->uuid}/lum/messages/{$r['reply']['uuid']}/report", [], $this->h)->assertOk();
    expect(DB::table('glossary_terms')->where('term', 'denominator')->value('reports'))->toBe(1);
    $shown = $this->getJson("/api/v1/learners/{$this->kid->uuid}/lum/conversations/{$r['conversation']}", $this->h)->json('data.messages');
    expect(collect($shown)->firstWhere('uuid', $r['reply']['uuid'])['withdrawn'])->toBeTrue();
});
