<?php

use App\Domain\Integrations\IntegrationManager;
use App\Domain\Safety\SafetyQueue;
use App\Models\Career;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\SimulationRun;
use Database\Seeders\AvatarItemSeeder;
use Database\Seeders\CareerLibrarySeeder;
use Database\Seeders\CareerSimulationSeeder;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class, CareerLibrarySeeder::class, AvatarItemSeeder::class, CareerSimulationSeeder::class]);
    Career::query()->where('slug', 'civil-engineer')->update(['status' => 'published']);
    (new CareerSimulationSeeder)->run(); // links the career now that it exists
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(15)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '10')->value('id'), 'onboarded_at' => now()]);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('kid', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->guardian = ['Authorization' => 'Bearer '.$this->parent->createToken('app', ['guardian'])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
    $this->key = 'civil-engineer-footbridge';
});

function fakeCharacter(string $reply, array &$systems = []): void
{
    Http::swap(new Factory);
    Http::fake(['api.anthropic.com/*' => function (HttpRequest $r) use ($reply, &$systems) {
        $systems[] = (string) $r->data()['system'];

        return Http::response(['content' => [['type' => 'text', 'text' => $reply]], 'usage' => ['input_tokens' => 50, 'output_tokens' => 30], 'model' => 'claude-haiku-5-5']);
    }, '*' => Http::response([], 200)]);
    app(IntegrationManager::class)->save('anthropic', ['api_key' => 'sk-test'], true);
}

it('shows the simulation on the career page and keeps personas on the server', function () {
    $page = $this->getJson("{$this->base}/careers/civil-engineer", $this->child)->assertOk()->json('data.simulation');
    expect($page['key'])->toBe($this->key)->and($page['finished'])->toBeFalse();

    $sim = $this->getJson("{$this->base}/simulations/{$this->key}", $this->child)->assertOk()->json('data');
    expect($sim['scenes'])->toHaveCount(7)->and($sim['can_play'])->toBeTrue()
        ->and($sim['avatar']['top'])->toBe('hi-vis')->and($sim['avatar']['headwear'])->toBe('hard-hat')
        ->and(json_encode($sim))->not->toContain('persona')->not->toContain('scripted')->not->toContain('"goal"')->not->toContain('"best"');
    expect($sim['scenes'][2]['character']['name'])->toBe('Bra Sipho')->and($sim['scenes'][1]['options'])->toHaveCount(3);

    // A parent can look, but only the learner plays.
    expect($this->getJson("{$this->base}/simulations/{$this->key}", $this->guardian)->json('data.can_play'))->toBeFalse();
    $this->postJson("{$this->base}/simulations/{$this->key}/runs", [], $this->guardian)->assertForbidden();
});

it('is not offered to 1–7 year olds', function () {
    $little = LearnerProfile::factory()->aged(6)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', 'R')->value('id'), 'onboarded_at' => now()]);
    $h = ['Authorization' => 'Bearer '.$this->parent->createToken('kid2', ['learner:'.$little->uuid])->plainTextToken];
    expect($this->getJson("/api/v1/learners/{$little->uuid}/simulations", $h)->assertOk()->json('data.simulations'))->toBe([]);
    $this->getJson("/api/v1/learners/{$little->uuid}/simulations/{$this->key}", $h)->assertNotFound();
});

it('plays a day: decisions with feedback, AI role-play to the goal, and the outfit earned at the end', function () {
    $systems = [];
    fakeCharacter('Eish, okay. Soft ground is a real risk. We move the pour and build the formwork today. Good call, engineer! [GOAL]', $systems);
    $run = $this->postJson("{$this->base}/simulations/{$this->key}/runs", [], $this->child)->assertCreated()->json('data');
    // Starting again resumes the same run.
    expect($this->postJson("{$this->base}/simulations/{$this->key}/runs", [], $this->child)->json('data.uuid'))->toBe($run['uuid']);
    $r = "{$this->base}/simulation-runs/{$run['uuid']}";

    $c = $this->postJson("{$r}/choices", ['scene' => 1, 'option' => 1], $this->child)->assertOk()->json('data');
    expect($c['best'])->toBeTrue()->and($c['feedback'])->toContain('careful engineer');
    $this->postJson("{$r}/choices", ['scene' => 0, 'option' => 0], $this->child)->assertUnprocessable();

    $say = $this->postJson("{$r}/say", ['scene' => 2, 'text' => 'The ground is soft after the rain, so the foundation could sink. Let’s pour on Thursday and build the formwork today.', 'input' => 'voice'], $this->child)->assertOk()->json('data');
    expect($say['goal_met'])->toBeTrue()->and($say['done'])->toBeTrue()->and($say['reply'])->not->toContain('[GOAL]');
    expect($systems[0])->toContain('Bra Sipho')->toContain('aged 15')->toContain('Never ask for personal details');
    // A finished conversation takes no more turns.
    $this->postJson("{$r}/say", ['scene' => 2, 'text' => 'Hello again'], $this->child)->assertUnprocessable();

    $this->putJson("{$r}/scene", ['scene' => 5], $this->child)->assertOk()->assertJsonPath('data.scene', 5);
    $done = $this->postJson("{$r}/finish", ['reflection' => 'Talking to Bra Sipho, because I had to explain my reasons.'], $this->child)->assertOk()->json('data');
    expect(collect($done['earned'])->pluck('key')->sort()->values()->all())->toBe(['hard-hat', 'hi-vis']);
    expect(DB::table('learner_avatar_items')->join('avatar_items', 'avatar_items.id', '=', 'avatar_item_id')->where('learner_profile_id', $this->kid->id)->pluck('avatar_items.key')->all())->toContain('hard-hat', 'hi-vis');
    expect($this->postJson("{$r}/finish", [], $this->child)->json('data.earned'))->toBe([]);
    expect($this->getJson("{$this->base}/careers/civil-engineer", $this->child)->json('data.simulation.finished'))->toBeTrue();
    // A new run can be started after finishing.
    expect($this->postJson("{$this->base}/simulations/{$this->key}/runs", [], $this->child)->json('data.uuid'))->not->toBe($run['uuid']);
});

it('uses the scripted lines when no AI provider is set up, and ends after the turn limit', function () {
    $run = $this->postJson("{$this->base}/simulations/{$this->key}/runs", [], $this->child)->json('data.uuid');
    $r = "{$this->base}/simulation-runs/{$run}";
    $replies = [];
    foreach (range(1, 3) as $i) {
        $replies[] = $this->postJson("{$r}/say", ['scene' => 4, 'text' => "We will put up a fence ({$i})."], $this->child)->assertOk()->json('data');
    }
    expect($replies[0]['reply'])->toContain('stream is high')->and($replies[0]['done'])->toBeFalse()
        ->and($replies[2]['goal_met'])->toBeTrue()->and($replies[2]['done'])->toBeTrue();
});

it('answers at-risk messages with care, blocks unkind ones, and sends both to HQ Safety', function () {
    fakeCharacter('Should not be used.');
    $run = $this->postJson("{$this->base}/simulations/{$this->key}/runs", [], $this->child)->json('data.uuid');
    $r = "{$this->base}/simulation-runs/{$run}";
    $care = $this->postJson("{$r}/say", ['scene' => 2, 'text' => 'I want to kill myself'], $this->child)->assertOk()->json('data');
    expect($care['helplines'])->toBeTrue()->and($care['reply'])->not->toBe('Should not be used.');
    expect(DB::table('activity_log')->where('log_name', 'safeguarding')->where('event', 'lum_at_risk')->exists())->toBeTrue();
    expect(SimulationRun::query()->where('uuid', $run)->value('flagged'))->toBeTrue();
    expect(app(SafetyQueue::class)->sync())->toBeGreaterThanOrEqual(1);
    expect(DB::table('safety_cases')->where('source', 'sim_flag')->value('priority'))->toBe('urgent');

    $blocked = $this->postJson("{$r}/say", ['scene' => 4, 'text' => 'shit bridge'], $this->child)->assertOk()->json('data');
    expect($blocked['blocked'])->toBeTrue()->and($blocked['reply'])->toContain('kind');
    // The blocked words are never stored.
    expect(json_encode(SimulationRun::query()->where('uuid', $run)->value('turns')))->not->toContain('shit');

    $this->postJson("{$r}/finish", ['reflection' => 'I want to kill myself'], $this->child)->assertUnprocessable();
});

it('lets HQ read the scripts and unpublish a simulation', function () {
    [$editor, $secret] = staffWith2fa('content_editor', 'editor@lumora.co.za');
    signInHq($editor, $secret);
    $this->get('/hq/simulations')->assertOk()->assertInertia(fn ($p) => $p->component('hq/Simulations')->where('simulations.0.key', $this->key)->where('simulations.0.scenes.2.goal', fn ($g) => str_contains($g, 'soft wet ground')));
    $this->put("/hq/simulations/{$this->key}", ['status' => 'draft'])->assertRedirect();
    app('auth')->forgetGuards();
    $this->flushSession();
    $this->getJson("{$this->base}/simulations/{$this->key}", $this->child)->assertNotFound();
    expect($this->getJson("{$this->base}/careers/civil-engineer", $this->child)->json('data.simulation'))->toBeNull();
});
