<?php

use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiRequest;
use App\Domain\Curriculum\CurriculumBuilder;
use App\Domain\Curriculum\CurriculumDraft;
use App\Domain\Integrations\IntegrationManager;
use App\Jobs\BuildCurriculumFromDocument;
use App\Models\CurriculumVersion;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Four terms of topics adding up to a normal school year. */
function yearCsv(string $prefix = 'Topic'): string
{
    $rows = ['term,title,weeks,caps_reference,summary,outcomes'];
    for ($term = 1; $term <= 4; $term++) {
        for ($i = 1; $i <= 3; $i++) {
            $rows[] = "{$term},{$prefix} {$term}.{$i},3,CAPS p.{$term}{$i},What it covers,Count to 100|Compare numbers";
        }
    }

    return implode("\n", $rows);
}

function aiJson(): array
{
    $terms = [];
    for ($term = 1; $term <= 4; $term++) {
        $terms[] = ['term' => $term, 'topics' => [
            ['title' => "Whole numbers {$term}", 'weeks' => 5, 'caps_reference' => "ATP T{$term}", 'summary' => 'Counting and place value', 'outcomes' => ['Order numbers', 'Round to 10']],
            ['title' => "Patterns {$term}", 'weeks' => 5, 'caps_reference' => "ATP T{$term}", 'summary' => 'Number patterns', 'outcomes' => ['Extend a pattern']],
        ]];
    }

    return ['terms' => $terms];
}

beforeEach(function () {
    seedRoles();
    enableMessaging();
    $this->seed(CurriculumSeeder::class);
    $this->g4 = Grade::where('code', '4')->first();
    $this->maths = Subject::where('code', 'MATH')->first();
    $this->builder = app(CurriculumBuilder::class);
});

it('sets the subject choice rules for each grade', function () {
    $selection = fn (string $grade, string $subject) => DB::table('grade_subject')
        ->where('grade_id', Grade::where('code', $grade)->value('id'))->where('subject_id', Subject::where('code', $subject)->value('id'))->value('selection');

    expect($selection('4', 'EN_HL'))->toBe('home_language')
        ->and($selection('4', 'ZU_FAL'))->toBe('additional_language')
        ->and($selection('R', 'ZU_FAL'))->toBeNull()
        ->and($selection('12', 'MATH'))->toBe('maths')
        ->and($selection('12', 'MATH_LIT'))->toBe('maths')
        ->and($selection('12', 'PHYS_SCI'))->toBe('elective')
        ->and($selection('12', 'LO'))->toBe('fixed');
});

it('imports a CSV, checks it and makes it live, retiring the previous version', function () {
    $first = $this->builder->save($this->g4, $this->maths, $this->builder->draftFromCsv(yearCsv()), 'csv', 'a.csv', null);
    expect($first->status)->toBe('active')->and($first->topics()->count())->toBe(12)
        ->and(Topic::where('curriculum_version_id', $first->id)->first()->outcomes()->count())->toBe(2);

    $second = $this->builder->save($this->g4, $this->maths, $this->builder->draftFromCsv(yearCsv('Unit')), 'csv', 'b.csv', null);
    expect($second->status)->toBe('active')->and($first->refresh()->status)->toBe('retired')
        ->and(Topic::active()->where('grade_id', $this->g4->id)->where('subject_id', $this->maths->id)->pluck('title')->first())->toBe('Unit 1.1');
});

it('refuses a topic list that fails the checks', function () {
    $draft = new CurriculumDraft;
    $draft->add(1, 'Only one topic', 2, null, null, []);
    $draft->add(1, 'Only one topic', 2, null, null, []);
    $checks = $draft->check();

    expect($checks['errors'])->toContain('Term 2 has no topics.')
        ->and(implode(' ', $checks['errors']))->toContain('appears more than once')
        ->and(implode(' ', $checks['errors']))->toContain('weeks');

    $version = $this->builder->save($this->g4, $this->maths, $draft, 'csv', 'bad.csv', null);
    expect($version->status)->toBe('failed');
    expect(fn () => $this->builder->activate($version, null))->toThrow(ValidationException::class);
});

it('reads a DBE document with the AI into a live version', function () {
    app(IntegrationManager::class)->save('anthropic', ['api_key' => 'sk-test'], true);
    app(IntegrationManager::class)->makePrimary('anthropic');
    Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => json_encode(aiJson())]], 'usage' => ['input_tokens' => 9000, 'output_tokens' => 1200]])]);

    $version = $this->builder->fromDocument($this->g4, $this->maths, '%PDF-1.4 fake', 'g4-maths-atp.pdf', null);

    expect($version->status)->toBe('active')->and($version->topics()->count())->toBe(8);
    Http::assertSent(function ($request) {
        $body = $request->data();

        return $request->hasHeader('x-api-key', 'sk-test')
            && $body['model'] === 'claude-sonnet-5-5'
            && ! array_key_exists('temperature', $body)
            && $body['messages'][0]['content'][0]['type'] === 'document';
    });
    $usage = DB::table('ai_usage')->first();
    expect($usage->purpose)->toBe('curriculum_extract')->and($usage->cost_micro_usd)->toBe(9000 * 3 + 1200 * 15);
});

it('falls back to the next AI provider and records a failed read when all fail', function () {
    $m = app(IntegrationManager::class);
    $m->save('anthropic', ['api_key' => 'a'], true);
    $m->makePrimary('anthropic');
    $m->save('gemini', ['api_key' => 'g'], true);
    Http::fake([
        'api.anthropic.com/*' => Http::response(['error' => ['message' => 'overloaded']], 529),
        'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode(aiJson())]]]]], 'usageMetadata' => ['promptTokenCount' => 10, 'candidatesTokenCount' => 5]]),
    ]);

    $response = app(AiGateway::class)->complete(AiRequest::single('test', 'sys', 'hello', json: true));
    expect($response->provider)->toBe('gemini')->and($response->json())->toHaveKey('terms');
    Http::assertSent(fn ($r) => str_contains($r->url(), 'gemini-3.8-flash:generateContent') && $r->hasHeader('x-goog-api-key', 'g') && ! isset($r->data()['generationConfig']['temperature']));
});

it('records a failed read when every AI provider fails', function () {
    app(IntegrationManager::class)->save('openai', ['api_key' => 'o'], true);
    Http::fake(['*' => Http::response('down', 500)]);

    $failed = $this->builder->fromDocument($this->g4, $this->maths, '%PDF', 'x.pdf', null);
    expect($failed->status)->toBe('failed')->and($failed->checks['errors'][0])->toContain('not available');
    Http::assertSent(fn ($r) => $r->hasHeader('Authorization', 'Bearer o') && ($r->data()['messages'][1]['content'][0]['type'] ?? null) === 'file');
});

it('refuses prerequisite loops', function () {
    $v = $this->builder->save($this->g4, $this->maths, $this->builder->draftFromCsv(yearCsv()), 'csv', null, null);
    [$a, $b, $c] = Topic::where('curriculum_version_id', $v->id)->orderBy('term')->orderBy('sequence')->take(3)->get()->all();

    $this->builder->addPrerequisite($b, $a);
    $this->builder->addPrerequisite($c, $b);
    expect(fn () => $this->builder->addPrerequisite($a, $c))->toThrow(ValidationException::class)
        ->and(fn () => $this->builder->addPrerequisite($a, $a))->toThrow(ValidationException::class)
        ->and($c->prerequisites()->pluck('topics.id')->all())->toBe([$b->id]);
});

it('lets content editors run HQ → Curriculum and keeps support out', function () {
    Storage::fake('local');
    Queue::fake();
    [$editor, $secret] = staffWith2fa('content_editor', 'ed@lumora.co.za');
    signInHq($editor, $secret);

    $this->get('/hq/curriculum?grade=4&subject=MATH')->assertOk()
        ->assertInertia(fn ($page) => $page->component('hq/Curriculum')->where('grade.code', '4')->where('subject.code', 'MATH')->where('aiReady', false));

    $csv = UploadedFile::fake()->createWithContent('g4.csv', yearCsv());
    $this->post('/hq/curriculum/upload', ['grade_id' => $this->g4->id, 'subject_id' => $this->maths->id, 'file' => $csv, 'dry_run' => true])->assertSessionHas('status');
    expect(CurriculumVersion::count())->toBe(0);
    $this->post('/hq/curriculum/upload', ['grade_id' => $this->g4->id, 'subject_id' => $this->maths->id, 'file' => UploadedFile::fake()->createWithContent('g4.csv', yearCsv())])->assertSessionHas('status');
    expect(CurriculumVersion::where('status', 'active')->count())->toBe(1);

    $topic = Topic::active()->first();
    $this->put("/hq/curriculum/topics/{$topic->id}", ['title' => 'Place value to 10 000', 'weeks' => 2, 'outcomes' => ['Read 4-digit numbers']])->assertSessionHas('status');
    expect($topic->refresh()->title)->toBe('Place value to 10 000')->and($topic->outcomes()->pluck('statement')->all())->toBe(['Read 4-digit numbers']);

    $this->post('/hq/curriculum/upload', ['grade_id' => $this->g4->id, 'subject_id' => $this->maths->id, 'file' => UploadedFile::fake()->create('atp.pdf', 100, 'application/pdf')])->assertSessionHas('status');
    Queue::assertPushed(BuildCurriculumFromDocument::class);

    $this->post('/hq/sign-out');
    [$support, $s2] = staffWith2fa('support', 'sam@lumora.co.za');
    signInHq($support, $s2);
    $this->get('/hq/curriculum')->assertForbidden();
});

it('lets a learner choose subjects for their grade and shows only those topics', function () {
    $parent = parentUser();
    $g4 = LearnerProfile::factory()->create(['guardian_user_id' => $parent->id, 'grade_id' => $this->g4->id]);
    $this->builder->save($this->g4, $this->maths, $this->builder->draftFromCsv(yearCsv()), 'csv', null, null);
    $token = $parent->createToken('phone', ['guardian'])->plainTextToken;
    $h = ['Authorization' => "Bearer {$token}"];

    $this->getJson("/api/v1/learners/{$g4->uuid}/subjects", $h)->assertOk()
        ->assertJsonPath('data.chosen', false)->assertJsonPath('data.grade.code', '4')->assertJsonCount(12, 'data.options.home_language');

    $this->putJson("/api/v1/learners/{$g4->uuid}/subjects", ['subjects' => ['EN_HL', 'EN_FAL']], $h)->assertUnprocessable()->assertJsonValidationErrors('additional_language');
    $data = $this->putJson("/api/v1/learners/{$g4->uuid}/subjects", ['subjects' => ['EN_HL', 'ZU_FAL']], $h)->assertOk()->json('data');
    expect(collect($data['subjects'])->pluck('code'))->toContain('MATH', 'EN_HL', 'ZU_FAL')->not->toContain('AF_HL');

    $this->getJson("/api/v1/learners/{$g4->uuid}/subjects/MATH/topics", $h)->assertOk()->assertJsonCount(4, 'data.terms')->assertJsonPath('data.terms.0.topics.0.title', 'Topic 1.1');
    $this->getJson("/api/v1/learners/{$g4->uuid}/subjects/PHYS_SCI/topics", $h)->assertNotFound();

    $topic = Topic::active()->first();
    $this->getJson("/api/v1/learners/{$g4->uuid}/topics/{$topic->uuid}", $h)->assertOk()->assertJsonPath('data.catch_up', false);

    // A Grade 7 topic is not open to a Grade 4 learner (only as catch-up in a plan, Sprint 3D).
    $g7 = Grade::where('code', '7')->first();
    $this->builder->save($g7, $this->maths, $this->builder->draftFromCsv(yearCsv('Senior')), 'csv', null, null);
    $other = Topic::active()->where('grade_id', $g7->id)->first();
    $this->getJson("/api/v1/learners/{$g4->uuid}/topics/{$other->uuid}", $h)->assertNotFound();
});

it('needs a parent to change a Grade 10–12 learner’s subjects once chosen', function () {
    $parent = parentUser();
    $teenUser = User::factory()->create(['phone' => '+27829990000']);
    $teenUser->assignRole('learner');
    $teen = LearnerProfile::factory()->create(['guardian_user_id' => $parent->id, 'user_id' => $teenUser->id, 'grade_id' => Grade::where('code', '11')->value('id')]);
    $choice = ['EN_HL', 'AF_FAL', 'MATH', 'PHYS_SCI', 'LIFE_SCI', 'GEOGRAPHY'];
    $teenH = ['Authorization' => 'Bearer '.$teenUser->createToken('phone', ['learner:'.$teen->uuid])->plainTextToken];

    $this->putJson("/api/v1/learners/{$teen->uuid}/subjects", ['subjects' => ['EN_HL', 'AF_FAL', 'MATH', 'PHYS_SCI']], $teenH)->assertUnprocessable()->assertJsonValidationErrors('electives');
    $this->putJson("/api/v1/learners/{$teen->uuid}/subjects", ['subjects' => [...$choice, 'MATH_LIT']], $teenH)->assertUnprocessable()->assertJsonValidationErrors('maths');
    $this->putJson("/api/v1/learners/{$teen->uuid}/subjects", ['subjects' => $choice], $teenH)->assertOk()->assertJsonPath('data.locked', true)->assertJsonCount(7, 'data.subjects');

    $this->putJson("/api/v1/learners/{$teen->uuid}/subjects", ['subjects' => ['EN_HL', 'AF_FAL', 'MATH_LIT', 'BUSINESS', 'LIFE_SCI', 'GEOGRAPHY']], $teenH)->assertUnprocessable()->assertJsonValidationErrors('electives');

    $parentH = ['Authorization' => 'Bearer '.$parent->createToken('phone', ['guardian'])->plainTextToken];
    $this->putJson("/api/v1/learners/{$teen->uuid}/subjects", ['subjects' => ['EN_HL', 'AF_FAL', 'MATH_LIT', 'BUSINESS', 'LIFE_SCI', 'GEOGRAPHY']], $parentH)->assertOk()->assertJsonPath('data.locked', false);
    expect(DB::table('learner_subjects')->where('learner_profile_id', $teen->id)->whereNotNull('approved_by_user_id')->count())->toBe(7);
});
