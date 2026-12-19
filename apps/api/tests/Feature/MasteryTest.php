<?php

use App\Domain\Curriculum\CurriculumBuilder;
use App\Domain\Curriculum\LearnerSubjects;
use App\Domain\Mastery\MasteryService;
use App\Domain\Plan\PlanGenerator;
use App\Models\ContentItem;
use App\Models\ContentVersion;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Plan;
use App\Models\Subject;
use App\Models\Subscription;
use App\Models\Topic;
use Database\Seeders\AvatarItemSeeder;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

function masteryBank(Topic $topic): void
{
    foreach (range(1, 5) as $d) {
        foreach (range(1, 8) as $n) {
            $item = ContentItem::create(['topic_id' => $topic->id, 'type' => 'practice_item', 'difficulty' => $d, 'language' => 'en', 'status' => 'published', 'source' => 'ai', 'skills' => ['sums']]);
            $v = ContentVersion::create(['content_item_id' => $item->id, 'number' => 1, 'created_at' => now(), 'body' => ['stem' => "{$n} plus {$d} ({$topic->id}-{$d}-{$n})", 'interaction' => 'numeric', 'answer' => (string) ($n + $d), 'solution' => ['Add.'], 'skills' => ['sums']]]);
            $item->update(['current_version_id' => $v->id, 'published_version_id' => $v->id]);
        }
    }
}

function correct(array $q): array
{
    return ['value' => ContentItem::where('uuid', $q['uuid'])->first()->publishedVersion->body['answer']];
}

beforeEach(function () {
    seedRoles();
    enableMessaging();
    $this->seed([CurriculumSeeder::class, PlanSeeder::class, AvatarItemSeeder::class]);
    Date::setTestNow('2027-02-01 08:00:00'); // a Monday, Term 1
    $b = app(CurriculumBuilder::class);
    $b->save(Grade::where('code', '6')->first(), Subject::where('code', 'MATH')->first(), $b->draftFromCsv("term,title\n1,Whole numbers\n2,Fractions\n3,Time\n4,Data"), 'csv', null, null);
    $this->topic = Topic::active()->where('title', 'Whole numbers')->first();
    masteryBank($this->topic);
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(11)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => $this->topic->grade_id]);
    app(LearnerSubjects::class)->choose($this->kid, ['EN_HL', 'ZU_FAL'], $this->parent, true);
    app(PlanGenerator::class)->generate($this->kid, 'onboarding');
    $this->h = ['Authorization' => 'Bearer '.$this->parent->createToken('device', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
    $this->mastery = app(MasteryService::class);
    $this->session = function (bool $right = true, int $max = 10) {
        $s = $this->postJson("{$this->base}/topics/{$this->topic->uuid}/coach", [], $this->h)->assertCreated()->json('data');
        $q = $s['question'];
        for ($i = 0; $i < $max && $q; $i++) {
            $q = $this->postJson("{$this->base}/coach/{$s['uuid']}/answers", ['item' => $q['uuid'], 'response' => $right ? correct($q) : ['value' => '0']], $this->h)->json('data.question');
        }
        $this->postJson("{$this->base}/coach/{$s['uuid']}/finish", [], $this->h);
    };
    $this->test = function (string $kind, bool $right = true) {
        $a = $this->postJson("{$this->base}/topics/{$this->topic->uuid}/assessments", ['kind' => $kind], $this->h)->assertCreated()->json('data');
        $q = $a['question'];
        while ($q) {
            $q = $this->postJson("{$this->base}/assessments/{$a['uuid']}/responses", ['item' => $q['uuid'], 'response' => $right ? correct($q) : ['value' => '0']], $this->h)->json('data.question');
        }

        return $this->postJson("{$this->base}/assessments/{$a['uuid']}/finish", [], $this->h)->json('data');
    };
});

afterEach(fn () => Date::setTestNow());

it('moves from practising to confident only after strong practice on two days', function () {
    ($this->session)(true);
    expect($this->mastery->level($this->kid, $this->topic))->toBe('practising');
    expect(DB::table('learner_badges')->count())->toBe(1); // First steps

    Date::setTestNow('2027-02-02 08:00:00');
    ($this->session)(true);
    expect($this->mastery->level($this->kid, $this->topic))->toBe('confident')
        ->and(DB::table('mastery_events')->where('to', 'confident')->value('reason'))->toContain('practised on 2 days');
});

it('masters a topic from the test, ticks the plan and awards the badge and avatar item', function () {
    Subscription::create(['learner_profile_id' => $this->kid->id, 'plan_id' => Plan::where('key', 'premium')->value('id'), 'source' => 'web', 'gateway' => 'payfast', 'status' => 'active', 'current_period_end' => now()->addMonth()]);
    $result = ($this->test)('test', true);
    expect($result['score'])->toEqual(100)->and($this->mastery->level($this->kid, $this->topic))->toBe('mastered');

    $data = $this->getJson("{$this->base}/mastery", $this->h)->assertOk()->json('data');
    expect(collect($data['topics'])->firstWhere('uuid', $this->topic->uuid)['level'])->toBe('mastered')
        ->and(collect($data['badges'])->firstWhere('key', 'first_mastered')['new'])->toBeTrue()
        ->and($data)->not->toHaveKey('history');
    expect(DB::table('learner_avatar_items')->where('learner_profile_id', $this->kid->id)->where('source', 'milestone')->exists())->toBeTrue();

    $plan = $this->getJson("{$this->base}/plan", $this->h)->json('data');
    $item = collect(collect($plan['subjects'])->firstWhere('code', 'MATH')['items'])->firstWhere('topic', $this->topic->uuid);
    expect($item['status'])->toBe('done')->and($item['mastery'])->toBe('mastered');

    $this->postJson("{$this->base}/badges/seen", [], $this->h)->assertOk();
    expect(collect($this->getJson("{$this->base}/mastery", $this->h)->json('data.badges'))->where('new', true))->toBeEmpty();
});

it('reaches mastered by a spaced check a week after confident, and asks for a review later', function () {
    ($this->test)('check', true);
    expect($this->mastery->level($this->kid, $this->topic))->toBe('confident');
    Date::setTestNow('2027-02-05 08:00:00');
    ($this->test)('check', true);
    expect($this->mastery->level($this->kid, $this->topic))->toBe('confident');
    Date::setTestNow('2027-02-09 09:00:00');
    ($this->test)('check', true);
    expect($this->mastery->level($this->kid, $this->topic))->toBe('mastered');

    Date::setTestNow('2027-04-20 09:00:00');
    expect($this->mastery->flagReviews())->toBe(1);
    $this->getJson("{$this->base}/mastery", $this->h)->assertJsonPath('data.topics.0.review_due', true);

    // A weak review steps back to confident (never further), gently.
    ($this->test)('check', false);
    expect($this->mastery->level($this->kid, $this->topic))->toBe('confident')
        ->and(DB::table('topic_mastery')->value('review_due'))->toBeFalse();
});

it('limits Standard to five coaching sessions a week, counted from Monday in Johannesburg', function () {
    foreach (range(1, 5) as $i) {
        ($this->session)(true, 2);
    }
    $this->postJson("{$this->base}/topics/{$this->topic->uuid}/coach", [], $this->h)->assertUnprocessable()->assertJsonValidationErrors(['limit' => 'Great work! More on Monday.']);
    $this->getJson("{$this->base}/mastery", $this->h)->assertJsonPath('data.week', ['used' => 5, 'limit' => 5]);

    Date::setTestNow('2027-02-07 21:59:00'); // Sunday 23:59 in Johannesburg
    $this->postJson("{$this->base}/topics/{$this->topic->uuid}/coach", [], $this->h)->assertUnprocessable();
    Date::setTestNow('2027-02-07 22:01:00'); // Monday 00:01 in Johannesburg
    $this->postJson("{$this->base}/topics/{$this->topic->uuid}/coach", [], $this->h)->assertCreated();
});

it('shows the parent the history behind each level', function () {
    ($this->test)('check', true);
    $guardian = ['Authorization' => 'Bearer '.$this->parent->createToken('phone', ['guardian'])->plainTextToken];
    $this->getJson("{$this->base}/mastery", $guardian)->assertOk()->assertJsonPath('data.history.0.to', 'confident')->assertJsonPath('data.history.0.title', 'Whole numbers');
});
