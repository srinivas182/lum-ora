<?php

use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiRequest;
use App\Domain\Ai\AiRoutes;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Platform\PlatformSettings;
use App\Models\AiConversation;
use App\Models\LearnerProfile;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Anthropic answers with its model name, or fails when told to; OpenAI always answers. */
function fakeProviders(bool $anthropicFails = false): void
{
    Http::swap(new Factory);
    Http::preventStrayRequests();
    Http::fake([
        'api.anthropic.com/*' => function (HttpRequest $r) use ($anthropicFails) {
            return $anthropicFails ? Http::response(['error' => 'down'], 500)
                : Http::response(['content' => [['type' => 'text', 'text' => 'from '.$r['model']]], 'usage' => ['input_tokens' => 100, 'output_tokens' => 50], 'model' => $r['model']]);
        },
        'api.openai.com/*' => fn (HttpRequest $r) => Http::response(['choices' => [['message' => ['content' => 'from '.$r['model']]]], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 50], 'model' => $r['model']]),
        '*' => Http::response(['messageId' => 'x'], 201),
    ]);
}

beforeEach(function () {
    seedRoles();
    $m = app(IntegrationManager::class);
    $m->save('anthropic', ['api_key' => 'sk-a'], true);
    $m->save('openai', ['api_key' => 'sk-o'], true);
    app(AiRoutes::class)->save(['tutor' => ['primary_provider' => 'anthropic', 'primary_model' => 'claude-sonnet-5-5', 'fallback_provider' => 'openai', 'fallback_model' => 'gpt-6.1-terra']], null);
    $this->ai = app(AiGateway::class);
});

it('uses the HQ route and falls back when the primary fails', function () {
    fakeProviders();
    expect($this->ai->complete(AiRequest::single('tutor', 's', 'hi'))->text)->toBe('from claude-sonnet-5-5');
    fakeProviders(anthropicFails: true);
    $r = $this->ai->complete(AiRequest::single('tutor', 's', 'hi'));
    expect($r->provider)->toBe('openai')->and($r->model)->toBe('gpt-6.1-terra');
});

it('moves only Lum AI to the cheaper fallback once the budget is used, and alerts admins once per level', function () {
    enableMessaging();
    fakeProviders();
    [$admin] = staffWith2fa();
    app(PlatformSettings::class)->set('ai_monthly_budget_usd', 1, null);
    DB::table('ai_usage')->insert(['purpose' => 'content_explanation', 'provider' => 'anthropic', 'model' => 'x', 'input_tokens' => 1, 'output_tokens' => 1, 'cost_micro_usd' => 850_000, 'created_at' => now()]);

    $this->ai->complete(AiRequest::single('content_explanation', 's', 'x')); // pushes past 80%: one alert
    $this->ai->complete(AiRequest::single('content_explanation', 's', 'x'));
    expect(DB::table('activity_log')->where('event', 'budget_80')->count())->toBe(1);

    DB::table('ai_usage')->insert(['purpose' => 'tutor', 'provider' => 'anthropic', 'model' => 'x', 'input_tokens' => 1, 'output_tokens' => 1, 'cost_micro_usd' => 200_000, 'created_at' => now()]);
    expect(app(AiRoutes::class)->overBudget())->toBeTrue();
    expect($this->ai->complete(AiRequest::single('tutor', 's', 'hi'))->model)->toBe('gpt-6.1-terra');   // cheaper, never off
    expect($this->ai->complete(AiRequest::single('content_x', 's', 'hi'))->provider)->toBe('anthropic'); // routing for content unchanged
    expect(DB::table('activity_log')->where('event', 'budget_100')->count())->toBe(1);
    Http::assertSent(fn (HttpRequest $r) => str_contains($r->body(), 'AI budget'));
});

it('shows HQ the routes, spend and care queue; support sees only the queue', function () {
    fakeProviders();
    $kid = LearnerProfile::factory()->aged(10)->create(['guardian_user_id' => parentUser()->id]);
    $c = AiConversation::create(['learner_profile_id' => $kid->id, 'flagged' => true, 'last_message_at' => now()]);
    DB::table('ai_usage')->insert(['purpose' => 'tutor', 'provider' => 'anthropic', 'model' => 'claude-sonnet-5-5', 'learner_profile_id' => $kid->id, 'input_tokens' => 1, 'output_tokens' => 1, 'cost_micro_usd' => 1_500_000, 'created_at' => now()]);

    [$admin, $secret] = staffWith2fa();
    signInHq($admin, $secret);
    $this->get('/hq/ai')->assertOk()->assertInertia(fn ($p) => $p->component('hq/Ai')->where('canManage', true)
        ->where('spend.by_plan.0.plan', 'No plan')->where('spend.by_purpose.0.usd', 1.5)->has('flagged', 1)->where('ratings.down', 0));

    $this->put('/hq/ai/routes', ['routes' => ['content' => ['primary_provider' => 'openai', 'primary_model' => 'gpt-6.1-sol']]])->assertSessionHasNoErrors();
    expect(app(AiRoutes::class)->all()['content']['primary_model'])->toBe('gpt-6.1-sol');
    $this->put('/hq/ai/routes', ['routes' => ['content' => ['primary_provider' => 'skynet']]])->assertSessionHasErrors('routes.content.primary_provider');
    $this->post('/hq/sign-out');

    [$support, $s2] = staffWith2fa('support', 'support@lumora.co.za');
    signInHq($support, $s2);
    $this->get('/hq/ai')->assertOk()->assertInertia(fn ($p) => $p->where('canManage', false)->where('spend', null)->has('flagged', 1));
    $this->put('/hq/ai/routes', ['routes' => []])->assertForbidden();
    $this->post("/hq/ai/flagged/{$c->uuid}/reviewed")->assertRedirect();
    expect($c->fresh()->reviewed_at)->not->toBeNull();
    $this->post('/hq/sign-out');

    [$editor, $s3] = staffWith2fa('content_editor', 'editor@lumora.co.za');
    signInHq($editor, $s3);
    $this->get('/hq/ai')->assertForbidden();
});

it('limits Lum AI to 10 messages a minute per learner', function () {
    $parent = parentUser();
    $kid = LearnerProfile::factory()->aged(10)->create(['guardian_user_id' => $parent->id]);
    $h = ['Authorization' => 'Bearer '.$parent->createToken('device', ['learner:'.$kid->uuid])->plainTextToken];
    foreach (range(1, 10) as $i) {
        $this->postJson("/api/v1/learners/{$kid->uuid}/lum/messages", ['text' => 'hi'], $h)->assertStatus(423); // no consent: refused kindly
    }
    $this->postJson("/api/v1/learners/{$kid->uuid}/lum/messages", ['text' => 'hi'], $h)->assertStatus(429);
});
