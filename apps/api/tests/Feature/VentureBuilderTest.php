<?php

use App\Domain\Consent\ConsentLedger;
use App\Domain\Consent\ConsentPurpose;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Workbench\SkillBuilder;
use App\Models\AiMessage;
use App\Models\Challenge;
use App\Models\ChallengeAttempt;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Plan;
use App\Models\PortfolioItem;
use App\Models\Subscription;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\EntrepreneurshipSkillSeeder;
use Database\Seeders\PlanSeeder;
use Database\Seeders\StrengthMapSeeder;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class, PlanSeeder::class, EntrepreneurshipSkillSeeder::class]);
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(12)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '7')->value('id'), 'onboarded_at' => now()]);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('kid', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
    $this->plan = fn (array $price, string $pitch = '') => ['idea' => ['name' => 'Vetkoek Van', 'problem' => 'Many learners come to school hungry', 'solution' => 'Sell warm vetkoek at the gate'],
        'customer' => ['who' => 'Learners at my school', 'where' => 'The gate', 'notes' => []], 'price' => $price, 'pitch' => $pitch];
});

it('seeds Entrepreneurship with 9 venture challenges whose reference plans pass', function () {
    expect(Challenge::query()->where('engine', 'venture')->where('status', 'published')->count())->toBe(9);
    $skills = collect($this->getJson("{$this->base}/skills", $this->child)->assertOk()->json('data.skills') ?? $this->getJson("{$this->base}/skills", $this->child)->json('data'));
    expect($skills->firstWhere('key', 'entrepreneurship')['total'] ?? null)->toBe(9);
});

it('checks the price on the server as on the device and rewards the first pass', function () {
    $c = Challenge::query()->where('title->en', 'Cost it out')->sole();
    // Earlier challenges must be passed first; mark the first three as passed.
    foreach (Challenge::query()->where('engine', 'venture')->where('position', '<=', 3)->whereHas('level', fn ($q) => $q->where('number', 1))->get() as $earlier) {
        ChallengeAttempt::create(['challenge_id' => $earlier->id, 'learner_profile_id' => $this->kid->id, 'version' => $earlier->version, 'design' => [], 'passed_at' => now()]);
    }
    $show = $this->getJson("{$this->base}/challenges/{$c->uuid}", $this->child)->assertOk()->json('data');
    expect($show['engine'])->toBe('venture')->and($show)->not->toHaveKey('solution')->and($show['scene']['sections'])->toBe(['idea', 'price'])
        ->and($show['start']['price'])->toBe(['cost' => null, 'price' => null, 'fixed' => null, 'units' => null])->and($show['coach']['reason'])->toBe('consent');

    $a = $this->postJson("{$this->base}/challenges/{$c->uuid}/attempts", [], $this->child)->assertCreated()->json('data.uuid');
    $r = $this->postJson("{$this->base}/challenge-attempts/{$a}/test", ['design' => ($this->plan)(['cost' => 4, 'price' => 3, 'fixed' => null, 'units' => null])], $this->child)->assertOk()->json('data');
    expect($r['passed'])->toBeFalse()->and($r['result']['checks'][0]['message'])->toBe('venture.check.price.loss')->and($r['result']['stats']['profit_cents'])->toBe(-100);

    $r = $this->postJson("{$this->base}/challenge-attempts/{$a}/test", ['design' => ($this->plan)(['cost' => '4', 'price' => 7.5, 'fixed' => null, 'units' => null])], $this->child)->assertOk()->json('data');
    expect($r['passed'])->toBeTrue()->and($r['first_pass'])->toBeTrue()->and($r['result']['stats']['margin'])->toBe(46);
    expect(PortfolioItem::query()->where('learner_profile_id', $this->kid->id)->where('ref', $c->uuid)->value('snapshot')['design']['price']['price'])->toBe(7.5);
});

it('refuses contact details anywhere in the plan', function () {
    $c = Challenge::query()->where('title->en', 'Spot a problem')->sole();
    $a = $this->postJson("{$this->base}/challenges/{$c->uuid}/attempts", [], $this->child)->assertCreated()->json('data.uuid');
    $this->putJson("{$this->base}/challenge-attempts/{$a}", ['design' => ($this->plan)(['cost' => null, 'price' => null, 'fixed' => null, 'units' => null], 'Call me on 082 555 1234 to order')], $this->child)
        ->assertUnprocessable()->assertJsonValidationErrors('design');
    $this->putJson("{$this->base}/challenge-attempts/{$a}", ['design' => ($this->plan)(['cost' => null, 'price' => null, 'fixed' => null, 'units' => null], 'A fresh vetkoek every morning')], $this->child)->assertOk();
});

it('gives Lum feedback within the plan’s daily messages, without deciding the pass', function () {
    app(ConsentLedger::class)->record($this->kid, $this->parent, ConsentPurpose::AiTutor, true);
    $c = Challenge::query()->where('title->en', 'Spot a problem')->sole();
    $a = $this->postJson("{$this->base}/challenges/{$c->uuid}/attempts", [], $this->child)->assertCreated()->json('data.uuid');
    $body = ['section' => 'idea', 'design' => ($this->plan)(['cost' => null, 'price' => null, 'fixed' => null, 'units' => null])];

    // Standard: no Lum messages.
    $r = $this->postJson("{$this->base}/challenge-attempts/{$a}/venture-feedback", $body, $this->child)->assertOk()->json('data');
    expect($r['available'])->toBeFalse()->and($r['reason'])->toBe('plan');

    Subscription::create(['learner_profile_id' => $this->kid->id, 'plan_id' => Plan::where('key', 'premium')->value('id'), 'source' => 'web', 'gateway' => 'payfast', 'status' => 'active', 'current_period_end' => now()->addMonth()]);
    app(IntegrationManager::class)->save('anthropic', ['api_key' => 'sk-test'], true);
    $sent = null;
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake(['api.anthropic.com/*' => function (HttpRequest $req) use (&$sent) {
        $sent = $req->data();

        return Http::response(['content' => [['type' => 'text', 'text' => 'Great problem to solve! Who is hungriest: Grade 1s or matrics? What could you sell for under R10?']], 'usage' => ['input_tokens' => 300, 'output_tokens' => 40], 'model' => 'claude-haiku-5-5']);
    }]);
    $r = $this->postJson("{$this->base}/challenge-attempts/{$a}/venture-feedback", $body, $this->child)->assertOk()->json('data');
    expect($r['available'])->toBeTrue()->and($r['feedback'])->toContain('Great problem')->and($r['remaining'])->toBe(29);
    expect((string) $sent['system'])->toContain('Never write the plan')->and(json_encode($sent['messages']))->toContain('Vetkoek Van');
    expect(AiMessage::query()->where('learner_profile_id', $this->kid->id)->where('role', 'lumi')->count())->toBe(1);
    // Feedback never passes the challenge.
    expect(ChallengeAttempt::query()->where('challenge_id', $c->id)->whereNotNull('passed_at')->exists())->toBeFalse();
});

it('lets HQ build a venture challenge only with a reference plan that passes', function () {
    $level = Challenge::query()->where('title->en', 'Cost it out')->sole()->level;
    $hq = $this->parent;
    $input = ['engine' => 'venture', 'title' => ['en' => 'Car wash', 'zu' => 'Ukuwasha izimoto'], 'brief' => ['en' => 'Price a car wash.', 'zu' => 'Beka intengo yokuwasha imoto.'], 'minutes' => 10, 'status' => 'published',
        'scene' => ['sections' => ['price', 'idea']], 'tests' => [['key' => 'price', 'margin' => 50]], 'steps' => [['text' => ['en' => 'Set a price.', 'zu' => 'Beka intengo.']]],
        'solution' => ['price' => ['cost' => 10, 'price' => 15]]];
    expect(fn () => app(SkillBuilder::class)->save($level, null, $input, $hq))->toThrow(ValidationException::class);
    $input['solution']['price']['price'] = 30;
    $saved = app(SkillBuilder::class)->save($level, null, $input, $hq);
    expect($saved['result']['passed'])->toBeTrue()->and($saved['challenge']->scene)->toBe(['sections' => ['idea', 'price']])->and($saved['challenge']->engine)->toBe('venture');
    $input['tests'][] = ['key' => 'pitch', 'min' => 10, 'max' => 50];
    expect(fn () => app(SkillBuilder::class)->save($level, null, $input, $hq))->toThrow(ValidationException::class, 'pitch step');
});
