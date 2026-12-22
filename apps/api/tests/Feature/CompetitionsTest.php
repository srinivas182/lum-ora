<?php

use App\Domain\Competitions\Competitions;
use App\Models\Competition;
use App\Models\CompetitionEntry;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;
use Illuminate\Support\Facades\DB;

function competitionData(array $over = []): array
{
    return $over + [
        'title' => ['en' => 'Water-wise poster'], 'brief' => ['en' => 'Make a poster that helps your street save water.'], 'prize' => ['en' => 'A tablet and a certificate'],
        'rules' => ['en' => 'Your own work. One entry each.'], 'engine' => 'design', 'artboard' => 'poster', 'age_from' => 8, 'age_to' => 18, 'grades' => [],
        'opens_at' => now()->subDay()->toIso8601String(), 'closes_at' => now()->addDays(10)->toIso8601String(), 'judging_closes_at' => now()->addDays(20)->toIso8601String(),
        'rubric' => [['key' => 'idea', 'label' => ['en' => 'Idea'], 'weight' => 2], ['key' => 'clarity', 'label' => ['en' => 'Easy to read'], 'weight' => 1]], 'status' => 'live',
    ];
}

function posterDesign(): array
{
    return ['background' => '#ffffff', 'elements' => [['id' => 't', 'type' => 'text', 'x' => 40, 'y' => 40, 'w' => 500, 'h' => 80, 'text' => 'Save water', 'size' => 48, 'fill' => '#1b1b1b', 'weight' => 'bold']]];
}

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class]);
    $this->parent = parentUser();
    $this->teen = LearnerProfile::factory()->aged(15)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '10')->value('id'), 'onboarded_at' => now()]);
    $this->kid = LearnerProfile::factory()->aged(10)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '5')->value('id'), 'onboarded_at' => now()]);
    $this->little = LearnerProfile::factory()->aged(5)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', 'R')->value('id'), 'onboarded_at' => now()]);
    $tok = fn (LearnerProfile $l): array => ['Authorization' => 'Bearer '.$this->parent->createToken('k', ['learner:'.$l->uuid])->plainTextToken];
    $this->teenH = $tok($this->teen);
    $this->kidH = $tok($this->kid);
    $this->littleH = $tok($this->little);
    $this->parentH = ['Authorization' => 'Bearer '.$this->parent->createToken('p', ['guardian'])->plainTextToken];
    $this->comp = app(Competitions::class)->save(null, competitionData(), User::factory()->create());
});

function workOn(LearnerProfile $l, array $h, Competition $c, array $design): void
{
    $base = "/api/v1/learners/{$l->uuid}";
    $a = test()->postJson("{$base}/challenges/{$c->challenge->uuid}/attempts", [], $h)->assertCreated()->json('data.uuid');
    test()->putJson("{$base}/challenge-attempts/{$a}", ['design' => $design], $h)->assertOk();
}

it('lists open competitions to eligible learners and hides them from the Little world', function () {
    $list = $this->getJson("/api/v1/learners/{$this->teen->uuid}/competitions", $this->teenH)->assertOk()->json('data');
    expect($list)->toHaveCount(1)->and($list[0]['state'])->toBe('open')->and($list[0]['eligible'])->toBeTrue()->and($list[0]['rubric'])->toHaveCount(2);
    $this->getJson("/api/v1/learners/{$this->little->uuid}/competitions", $this->littleH)->assertNotFound();
    $this->postJson("/api/v1/learners/{$this->little->uuid}/challenges/{$this->comp->challenge->uuid}/attempts", [], $this->littleH)->assertNotFound();
    // The hidden canvas never shows up among the skills.
    expect(collect($this->getJson("/api/v1/learners/{$this->teen->uuid}/skills", $this->teenH)->assertOk()->json('data.skills'))->pluck('key'))->not->toContain('competitions');
});

it('takes a teen entry straight away and needs the parent under 13', function () {
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/competitions/{$this->comp->uuid}/enter", [], $this->teenH)->assertUnprocessable()->assertJsonValidationErrors('entry');
    workOn($this->teen, $this->teenH, $this->comp, posterDesign());
    $r = $this->postJson("/api/v1/learners/{$this->teen->uuid}/competitions/{$this->comp->uuid}/enter", [], $this->teenH)->assertOk()->json('data');
    expect($r['entry']['status'])->toBe('submitted');
    expect(CompetitionEntry::query()->where('learner_profile_id', $this->teen->id)->value('code'))->toMatch('/^E-\d{4}$/');

    workOn($this->kid, $this->kidH, $this->comp, posterDesign());
    $r = $this->postJson("/api/v1/learners/{$this->kid->uuid}/competitions/{$this->comp->uuid}/enter", [], $this->kidH)->assertOk()->json('data');
    expect($r['entry']['status'])->toBe('awaiting_parent');
    $approval = DB::table('approvals')->where('kind', 'competition')->sole();
    $this->postJson("/api/v1/approvals/{$approval->uuid}", ['decision' => 'approve'], $this->parentH)->assertOk();
    expect(CompetitionEntry::query()->where('learner_profile_id', $this->kid->id)->value('status'))->toBe('submitted');

    // A pale design fails the competition's own checks.
    $c2 = app(Competitions::class)->save(null, competitionData(['title' => ['en' => 'Second']]), User::factory()->create());
    $pale = posterDesign();
    $pale['elements'][0]['fill'] = '#f4f4f4';
    workOn($this->teen, $this->teenH, $c2, $pale);
    $this->postJson("/api/v1/learners/{$this->teen->uuid}/competitions/{$c2->uuid}/enter", [], $this->teenH)->assertUnprocessable();

    $this->postJson("/api/v1/learners/{$this->teen->uuid}/competitions/{$this->comp->uuid}/withdraw", [], $this->teenH)->assertOk()->assertJsonPath('data.entry.status', 'withdrawn');
});

it('assigns two judges per entry, honours conflicts, scores and publishes results', function () {
    foreach ([$this->teen, $this->kid] as $l) {
        workOn($l, $l->is($this->teen) ? $this->teenH : $this->kidH, $this->comp, posterDesign());
        app(Competitions::class)->submit($l, $this->comp, $this->parent, false);
    }
    $svc = app(Competitions::class);
    $hq = User::factory()->create();
    $j1 = $svc->addJudge($this->comp, 'judge1@example.co.za', 'Judge One', $hq);
    $j2 = $svc->addJudge($this->comp, 'judge2@example.co.za', 'Judge Two', $hq);
    $j3 = $svc->addJudge($this->comp, 'judge3@example.co.za', 'Judge Three', $hq);
    expect($j1->hasRole('judge'))->toBeTrue();
    $per = collect([$j1, $j2, $j3])->map(fn (User $j) => $svc->assigned($this->comp, $j)->count());
    expect($per->sum())->toBe(4);

    // Judging only opens after the closing date.
    $entry = $svc->assigned($this->comp, $j1)->first() ?? $svc->assigned($this->comp, $j2)->first();
    $this->travel(11)->days();
    app('auth')->forgetGuards();
    $this->actingAs($j1, 'web')->get('/judge')->assertOk()->assertInertia(fn ($p) => $p->component('judge/Index')->has('competitions', 1));
    $page = $this->actingAs($j1, 'web')->get('/judge')->viewData('page');
    expect(json_encode($page['props']['competitions']))->not->toContain($this->teen->first_name);

    foreach (CompetitionEntry::query()->where('status', 'submitted')->get() as $e) {
        $judges = collect([$j1, $j2, $j3])->filter(fn (User $j) => $svc->assigned($this->comp, $j)->contains('id', $e->id))->values();
        expect($judges)->toHaveCount(2);
        // The first judge knows this entrant: the next judge in the rotation takes it.
        $this->actingAs($judges[0], 'web')->put("/judge/entries/{$e->uuid}", ['conflict' => true])->assertRedirect();
        $after = collect([$j1, $j2, $j3])->filter(fn (User $j) => $svc->assigned($this->comp, $j)->contains('id', $e->id))->values();
        expect($after)->toHaveCount(2)->and($after->pluck('id'))->not->toContain($judges[0]->id);
        $this->actingAs($after[0], 'web')->put("/judge/entries/{$e->uuid}", ['scores' => ['idea' => 5, 'clarity' => 5]])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($after[1], 'web')->put("/judge/entries/{$e->uuid}", ['scores' => ['idea' => 1, 'clarity' => 1], 'comment' => 'Hard to read'])->assertSessionHasNoErrors();
        $this->actingAs($after[1], 'web')->put("/judge/entries/{$e->uuid}", ['scores' => ['idea' => 9]])->assertSessionHasErrors();
        // A judge not assigned to the entry can't score it.
        $other = collect([$j1, $j2, $j3])->first(fn (User $j) => ! $after->contains('id', $j->id));
        $this->actingAs($other, 'web')->put("/judge/entries/{$e->uuid}", ['scores' => ['idea' => 3, 'clarity' => 3]])->assertNotFound();
    }
    $results = $svc->results($this->comp);
    expect($results[0]['score'])->toBe(60.0)->and($results[0]['judges'])->toBe(2)->and($results[0]['spread'])->toBeTrue();

    [$admin, $secret] = staffWith2fa('hq_admin', 'admin@lumora.co.za');
    app('auth')->forgetGuards();
    $this->flushSession();
    signInHq($admin, $secret);
    $this->get('/hq/competitions')->assertOk()->assertInertia(fn ($p) => $p->component('hq/Competitions')->has('competitions', 1)->has('competitions.0.results', 2)->has('competitions.0.judges', 3));
    $teenEntry = CompetitionEntry::query()->where('learner_profile_id', $this->teen->id)->sole();
    $this->post("/hq/competitions/{$this->comp->uuid}/publish", ['awards' => [$teenEntry->uuid => 'winner']])->assertRedirect()->assertSessionHasNoErrors();
    expect($this->comp->refresh()->status)->toBe('published');
    expect(DB::table('notifications')->where('type', 'competition')->count())->toBeGreaterThan(0);

    app('auth')->forgetGuards();
    $this->flushSession();
    $list = $this->getJson("/api/v1/learners/{$this->teen->uuid}/competitions", $this->teenH)->assertOk()->json('data');
    expect($list[0]['state'])->toBe('results')->and($list[0]['entry']['award'])->toBe('winner')
        ->and($list[0]['results'])->toBe([['award' => 'winner', 'first_name' => $this->teen->first_name, 'grade' => '10']]);
});

it('lets HQ create a competition and add a judge, but not staff as judges', function () {
    [$admin, $secret] = staffWith2fa('hq_admin', 'admin@lumora.co.za');
    app('auth')->forgetGuards();
    signInHq($admin, $secret);
    $this->post('/hq/competitions', competitionData(['engine' => 'code', 'title' => ['en' => 'Code a times table']]))->assertRedirect()->assertSessionHasNoErrors();
    $c = Competition::query()->where('title->en', 'Code a times table')->sole();
    expect($c->challenge->engine)->toBe('code')->and($c->title['zu'])->toBe('Code a times table');
    $this->post("/hq/competitions/{$c->uuid}/judges", ['email' => 'teacher@school.co.za', 'name' => 'Ms Dlamini'])->assertRedirect()->assertSessionHasNoErrors();
    $this->post("/hq/competitions/{$c->uuid}/judges", ['email' => 'admin@lumora.co.za', 'name' => 'Admin'])->assertSessionHasErrors('email');
    $this->post("/hq/competitions/{$c->uuid}/publish", [])->assertSessionHasErrors('publish');
});
