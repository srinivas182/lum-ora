<?php

use App\Domain\Curriculum\CurriculumBuilder;
use App\Domain\Curriculum\LearnerSubjects;
use App\Domain\Plan\PlanGenerator;
use App\Models\CoachSession;
use App\Models\ContentItem;
use App\Models\ContentVersion;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Subject;
use App\Models\Topic;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/** Publishes numeric questions "what is 5 + d?" for each difficulty, tagged with a skill. */
function bank(Topic $topic, int $perLevel = 4): void
{
    foreach (range(1, 5) as $d) {
        foreach (range(1, $perLevel) as $n) {
            $item = ContentItem::create(['topic_id' => $topic->id, 'type' => 'practice_item', 'difficulty' => $d, 'language' => 'en', 'status' => 'published', 'source' => 'ai']);
            $v = ContentVersion::create(['content_item_id' => $item->id, 'number' => 1, 'created_at' => now(), 'body' => [
                'stem' => "Level {$d} question {$n}: what is 5 + {$d}?", 'interaction' => 'numeric', 'answer' => (string) (5 + $d), 'check_expression' => "5+{$d}",
                'solution' => ["5 + {$d} = ".(5 + $d)], 'skills' => [$d <= 2 ? 'adding small numbers' : 'adding bigger numbers'],
                'misconceptions' => ['numeric' => 'Count on from the bigger number.'],
            ]]);
            $item->update(['current_version_id' => $v->id, 'published_version_id' => $v->id]);
        }
    }
}

/** The right answer to a question shown to the learner (read from the server's copy). */
function rightAnswer(array $q): array
{
    $body = ContentItem::where('uuid', $q['uuid'])->first()->publishedVersion->body;

    return ['value' => $body['answer']];
}

beforeEach(function () {
    seedRoles();
    enableMessaging();
    $this->seed(CurriculumSeeder::class);
    $b = app(CurriculumBuilder::class);
    $rows = ['term,title,weeks'];
    foreach ([1, 2, 3, 4] as $t) {
        $rows[] = "{$t},Adding {$t},10";
    }
    $b->save(Grade::where('code', '4')->first(), Subject::where('code', 'MATH')->first(), $b->draftFromCsv(implode("\n", $rows)), 'csv', null, null);
    $this->topic = Topic::active()->where('title', 'Adding 1')->first();
    bank($this->topic);
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(10)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => $this->topic->grade_id]);
    app(LearnerSubjects::class)->choose($this->kid, ['EN_HL', 'ZU_FAL'], $this->parent, true);
    $this->h = ['Authorization' => 'Bearer '.$this->parent->createToken('device', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
});

it('climbs after two right answers, drops after two wrong, and offers help', function () {
    $s = $this->postJson("{$this->base}/topics/{$this->topic->uuid}/coach", [], $this->h)->assertCreated()->json('data');
    $q = $s['question'];
    expect($q)->not->toHaveKeys(['answer', 'solution', 'check_expression', 'misconceptions'])->and($q['progress'])->toBe(['answered' => 0, 'length' => 10]);
    $level = fn () => CoachSession::where('uuid', $s['uuid'])->first()->state['difficulty'];
    expect($level())->toBe(2);

    $send = fn (array $q, array $response) => $this->postJson("{$this->base}/coach/{$s['uuid']}/answers", ['item' => $q['uuid'], 'response' => $response, 'ms' => 3000], $this->h)->assertOk()->json('data');

    $r = $send($q, rightAnswer($q));
    expect($r['correct'])->toBeTrue()->and($r['feedback'])->toBeNull()->and($level())->toBe(2);
    $r = $send($r['question'], rightAnswer($r['question']));
    expect($level())->toBe(3);

    $r = $send($r['question'], ['value' => '999']);
    expect($r['correct'])->toBeFalse()->and($r['feedback']['message'])->toBe('Count on from the bigger number.')
        ->and($r['feedback']['solution'][0])->toStartWith('5 + ')->and($r['offer_help'])->toBeFalse()->and($level())->toBe(3);
    $r = $send($r['question'], ['value' => '999']);
    expect($r['offer_help'])->toBeTrue()->and($level())->toBe(2);
});

it('ends with strengths and things to work on, and resumes on another device', function () {
    $s = $this->postJson("{$this->base}/topics/{$this->topic->uuid}/coach", [], $this->h)->json('data');
    $q = $s['question'];
    // Resume on another device: the same session and the same question.
    $other = ['Authorization' => 'Bearer '.$this->parent->createToken('tablet', ['learner:'.$this->kid->uuid])->plainTextToken];
    $again = $this->postJson("{$this->base}/topics/{$this->topic->uuid}/coach", [], $other)->assertCreated()->json('data');
    expect($again['uuid'])->toBe($s['uuid'])->and($again['question']['uuid'])->toBe($q['uuid']);

    $r = null;
    for ($i = 0; $i < 10; $i++) {
        $body = ContentItem::where('uuid', $q['uuid'])->first()->publishedVersion->body;
        $small = str_contains($body['skills'][0], 'small');
        // Right on small numbers, wrong on bigger ones.
        $r = $this->postJson("{$this->base}/coach/{$s['uuid']}/answers", ['item' => $q['uuid'], 'response' => $small ? rightAnswer($q) : ['value' => '0']], $this->h)->json('data');
        if ($r['done']) {
            break;
        }
        $q = $r['question'];
    }
    expect($r['done'])->toBeTrue()->and($r['summary']['answered'])->toBe(10)
        ->and($r['summary']['work_on'])->toContain('adding bigger numbers')
        ->and($r['summary']['tips'])->toContain('Count on from the bigger number.');
});

it('never repeats a question within three sessions and stops early on request', function () {
    $seen = [];
    foreach (range(1, 3) as $n) {
        $s = $this->postJson("{$this->base}/topics/{$this->topic->uuid}/coach", [], $this->h)->json('data');
        $q = $s['question'];
        for ($i = 0; $i < 4; $i++) {
            expect($seen)->not->toContain($q['uuid']);
            $seen[] = $q['uuid'];
            $q = $this->postJson("{$this->base}/coach/{$s['uuid']}/answers", ['item' => $q['uuid'], 'response' => rightAnswer($q)], $this->h)->json('data.question');
        }
        $this->postJson("{$this->base}/coach/{$s['uuid']}/finish", [], $this->h)->assertOk()->assertJsonPath('data.summary.answered', 4);
    }
});

it('refuses topics the learner cannot open and says when practice is not ready', function () {
    $other = Topic::active()->where('title', 'Adding 2')->first();
    $this->postJson("{$this->base}/topics/{$other->uuid}/coach", [], $this->h)->assertUnprocessable()->assertJsonValidationErrors(['topic' => 'still being written']);
    $g7 = Grade::where('code', '7')->first();
    $b = app(CurriculumBuilder::class);
    $b->save($g7, Subject::where('code', 'MATH')->first(), $b->draftFromCsv("term,title\n1,A7\n2,B7\n3,C7\n4,D7"), 'csv', null, null);
    $this->postJson("{$this->base}/topics/".Topic::active()->where('title', 'A7')->value('uuid').'/coach', [], $this->h)->assertNotFound();
});

it('builds an offline pack from the plan and re-marks synced answers on the server', function () {
    Date::setTestNow('2027-02-10 09:00'); // Term 1, where the questions are
    app(PlanGenerator::class)->generate($this->kid, 'onboarding');
    $pack = $this->getJson("{$this->base}/coach/offline-pack", $this->h)->assertOk()->json('data');
    expect($pack['topics'])->toHaveCount(1)->and($pack['topics'][0]['questions'])->toHaveCount(20)->and($pack['length'])->toBe(10);

    $qs = $pack['topics'][0]['questions'];
    $answers = [
        // The app thought this was right; the server marks it.
        ['item' => $qs[0]['uuid'], 'version' => $qs[0]['version'], 'response' => ['value' => $qs[0]['body']['answer']], 'ms' => 2000, 'answered_at' => now()->subMinutes(5)->toIso8601String()],
        ['item' => $qs[1]['uuid'], 'version' => $qs[1]['version'], 'response' => ['value' => 'nope'], 'ms' => 2000, 'answered_at' => now()->subMinutes(4)->toIso8601String()],
    ];
    $payload = ['sessions' => [['client_id' => 'abc-1', 'topic' => $pack['topics'][0]['uuid'], 'explanation_seen' => true, 'answers' => $answers]]];
    $res = $this->postJson("{$this->base}/coach/offline-sync", $payload, $this->h)->assertOk()->json('data.0');
    expect($res['summary']['answered'])->toBe(2);
    $this->postJson("{$this->base}/coach/offline-sync", $payload, $this->h)->assertOk(); // retry is not counted twice
    expect(CoachSession::where('source', 'offline')->count())->toBe(1)
        ->and(DB::table('assessment_responses')->where('correct', true)->count())->toBe(1);
});
