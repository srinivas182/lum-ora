<?php

use App\Domain\Curriculum\CurriculumBuilder;
use App\Domain\Safety\SafetyQueue;
use App\Models\AiConversation;
use App\Models\ContentItem;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Subject;
use App\Models\Topic;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class]);
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(15)->create(['guardian_user_id' => $this->parent->id, 'first_name' => 'Thabo', 'grade_id' => Grade::where('code', '10')->value('id')]);
    $b = app(CurriculumBuilder::class);
    $b->save(Grade::where('code', '10')->first(), Subject::where('code', 'MATH')->first(), $b->draftFromCsv("term,title\n1,Algebra"), 'csv', null, null);
    $topic = Topic::query()->where('title', 'Algebra')->sole();
    $item = ContentItem::create(['topic_id' => $topic->id, 'type' => 'practice_item', 'difficulty' => 2, 'language' => 'en', 'status' => 'published', 'source' => 'ai']);
    $this->report = DB::table('content_reports')->insertGetId(['content_item_id' => $item->id, 'learner_profile_id' => $this->kid->id, 'reason' => 'inappropriate', 'details' => 'private words', 'created_at' => now(), 'updated_at' => now()]);
    $this->conversation = AiConversation::create(['learner_profile_id' => $this->kid->id, 'flagged' => true, 'context_type' => 'free']);
    DB::table('ai_messages')->insert(['uuid' => (string) Str::uuid(), 'ai_conversation_id' => $this->conversation->id, 'learner_profile_id' => $this->kid->id, 'role' => 'lumi', 'text' => 'secret chat words',
        'flags' => json_encode(['reported' => true, 'withdrawn' => true]), 'created_at' => now()]);
});

it('gathers every flag into one queue once, without a learner’s words', function () {
    expect(app(SafetyQueue::class)->sync())->toBe(3)->and(app(SafetyQueue::class)->sync())->toBe(0);
    $cases = DB::table('safety_cases')->get();
    expect($cases->pluck('source')->sort()->values()->all())->toBe(['content_report', 'lum_flag', 'lum_wording'])
        ->and($cases->where('source', 'content_report')->first()->priority)->toBe('urgent')
        ->and($cases->pluck('summary')->implode(' '))->not->toContain('secret chat words')->not->toContain('private words');
});

it('lets HQ safety staff take, note and resolve a case, closing the source, with an audit trail', function () {
    [$staff, $secret] = staffWith2fa('support', 'support@lumora.co.za');
    signInHq($staff, $secret);
    $this->get('/hq/safety')->assertOk()->assertInertia(fn ($page) => $page->component('hq/Safety')->has('cases', 3)->where('cases.0.priority', 'urgent')->where('cases.0.learner.name', 'Thabo'));
    $case = DB::table('safety_cases')->where('source', 'lum_flag')->value('uuid');
    $this->put("/hq/safety/{$case}", ['take' => true])->assertSessionHasNoErrors();
    expect(DB::table('safety_cases')->where('uuid', $case)->value('status'))->toBe('in_review');
    $this->put("/hq/safety/{$case}", ['note' => 'Called the parent; all fine.'])->assertSessionHasNoErrors();
    $this->put("/hq/safety/{$case}", ['status' => 'resolved'])->assertSessionHasNoErrors();
    expect($this->conversation->refresh()->reviewed_at)->not->toBeNull()
        ->and(json_decode((string) DB::table('safety_cases')->where('uuid', $case)->value('notes'), true)[0]['text'])->toBe('Called the parent; all fine.')
        ->and(DB::table('activity_log')->where('event', 'safety_case_updated')->count())->toBe(3);
    $report = DB::table('safety_cases')->where('source', 'content_report')->value('uuid');
    $this->put("/hq/safety/{$report}", ['status' => 'dismissed'])->assertSessionHasNoErrors();
    expect(DB::table('content_reports')->where('id', $this->report)->value('resolution'))->toBe('kept');
    $this->put("/hq/safety/{$report}", ['status' => 'nope'])->assertSessionHasErrors('status');
});

it('shows HQ insights to admins and support, not content editors', function () {
    [$admin, $secret] = staffWith2fa('hq_admin', 'admin@lumora.co.za');
    signInHq($admin, $secret);
    DB::table('learning_days')->insert(['learner_profile_id' => $this->kid->id, 'date' => now('Africa/Johannesburg')->toDateString(), 'items' => 3, 'seconds' => 60, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('ai_usage')->insert(['purpose' => 'lum_chat', 'provider' => 'anthropic', 'model' => 'x', 'learner_profile_id' => $this->kid->id, 'input_tokens' => 10, 'output_tokens' => 10, 'cost_micro_usd' => 2_500_000, 'created_at' => now()]);
    $this->get('/hq/insights')->assertOk()->assertInertia(fn ($page) => $page->component('hq/Insights')->has('data.weeks', 12)->where('data.active.d7', 1)->where('data.ai.spent', 2.5)->where('data.ai.providers.0.provider', 'anthropic'));
    $this->post('/hq/sign-out');
    [$editor, $s2] = staffWith2fa('content_editor', 'editor@lumora.co.za');
    signInHq($editor, $s2);
    $this->get('/hq/insights')->assertForbidden();
    $this->get('/hq/safety')->assertForbidden();
});
