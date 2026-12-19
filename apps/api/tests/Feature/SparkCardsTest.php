<?php

use App\Domain\Integrations\IntegrationCategory;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Messaging\OutboundMessage;
use App\Domain\Messaging\Senders\WhatsAppCloudSender;
use App\Domain\Strengths\SparkCardGenerator;
use App\Domain\Strengths\SparkCards;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\SparkCard;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\SparkCardSeeder;
use Database\Seeders\StrengthMapSeeder;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class, SparkCardSeeder::class]);
    Date::setTestNow('2027-03-10 08:00:00'); // a Wednesday
    $this->parent = parentUser(['phone' => '+27821234567']);
    $this->g = ['Authorization' => 'Bearer '.$this->parent->createToken('phone', ['guardian'])->plainTextToken];
    $this->little = LearnerProfile::factory()->aged(5)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', 'R')->value('id'), 'first_name' => 'Zinhle', 'onboarded_at' => now()]);
    $this->base = "/api/v1/learners/{$this->little->uuid}/spark-cards";
});

it('gives the parent three cards a week from different areas, the same all week, and none after 7', function () {
    $cards = $this->getJson($this->base, $this->g)->assertOk()->json('data.cards');
    expect($cards)->toHaveCount(3)->and($cards[0]['question'])->toContain('did Zinhle')->and($cards[0]['answer'])->toBeNull();
    $areas = SparkCard::query()->whereIn('id', DB::table('spark_answers')->pluck('spark_card_id'))->pluck('area');
    expect($areas->unique()->count())->toBe(3);
    Date::setTestNow('2027-03-13 18:00:00'); // Saturday, same week
    expect(collect($this->getJson($this->base, $this->g)->json('data.cards'))->pluck('uuid')->all())->toBe(collect($cards)->pluck('uuid')->all());
    expect($this->getJson("{$this->base}?lang=zu", $this->g)->json('data.cards.0.question'))->toContain('Kuleli sonto, ingabe u-Zinhle');

    $ten = LearnerProfile::factory()->aged(10)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '5')->value('id')]);
    $this->getJson("/api/v1/learners/{$ten->uuid}/spark-cards", $this->g)->assertOk()->assertJsonPath('data.eligible', false)->assertJsonCount(0, 'data.cards');
});

it('turns “yes” into Spark Card evidence and shows it back as sparks we’ve noticed', function () {
    $card = $this->getJson($this->base, $this->g)->json('data.cards.0');
    $child = ['Authorization' => 'Bearer '.$this->parent->createToken('device', ['learner:'.$this->little->uuid])->plainTextToken];
    $this->postJson("{$this->base}/{$card['uuid']}", ['answer' => 'yes'], $child)->assertForbidden(); // the child can't answer for the parent

    $noticed = $this->postJson("{$this->base}/{$card['uuid']}", ['answer' => 'yes', 'channel' => 'web'], $this->g)->assertOk()->json('data.noticed');
    $e = DB::table('strength_evidence')->sole();
    expect($e->source)->toBe('spark_card')->and((float) $e->weight)->toBe(0.4)->and($e->note)->toStartWith('Spotted at home: ')
        ->and($noticed)->toHaveCount(1)->and($noticed[0]['times'])->toBe(1);

    $this->postJson("{$this->base}/{$card['uuid']}", ['answer' => 'no'], $this->g)->assertOk();
    expect(DB::table('strength_evidence')->count())->toBe(0); // changing the answer takes it back
    $this->postJson("{$this->base}/00000000-0000-4000-8000-000000000000", ['answer' => 'yes'], $this->g)->assertNotFound();
});

it('asks one card on Sunday with Yes / Not this week buttons, and takes the tap from the parent’s own number only', function () {
    enableMessaging();
    Date::setTestNow('2027-03-14 16:00:00'); // Sunday 18:00 SAST
    $this->artisan('notifications:weekly-summary')->assertSuccessful();
    $n = DB::table('notifications')->where('user_id', $this->parent->id)->where('type', 'spark_question')->where('channel', 'in_app')->sole();
    $buttons = json_decode($n->data, true)['buttons'];
    expect($n->body)->toContain('did Zinhle')->and($buttons)->toHaveCount(2)->and($buttons[0])->toEndWith(':yes');

    $tap = function (string $from, string $payload) {
        $body = json_encode(['entry' => [['changes' => [['value' => ['messages' => [['from' => $from, 'type' => 'button', 'button' => ['payload' => $payload, 'text' => 'Yes']]]]]]]]]);
        $this->call('POST', '/api/v1/webhooks/whatsapp', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'wa-secret')], $body)->assertOk();
    };
    $tap('27829999999', $buttons[0]); // someone else's number
    expect(DB::table('spark_answers')->whereNotNull('answer')->count())->toBe(0);
    $tap('27821234567', $buttons[0]);
    $row = DB::table('spark_answers')->whereNotNull('answer')->sole();
    expect($row->answer)->toBe('yes')->and($row->channel)->toBe('whatsapp')->and(DB::table('strength_evidence')->where('source', 'spark_card')->count())->toBe(1);
});

it('sends WhatsApp template quick-reply buttons with their payloads', function () {
    Http::swap(new Factory);
    Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);
    app(WhatsAppCloudSender::class)->send(new OutboundMessage(channel: IntegrationCategory::WhatsApp, to: '+27821234567', text: 'x', template: ['name' => 'lumora_spark', 'language' => 'en', 'params' => ['Zinhle', 'Did she draw?'], 'buttons' => ['spark:abc:yes', 'spark:abc:no']]), ['phone_number_id' => '1', 'access_token' => 't']);
    Http::assertSent(function (HttpRequest $r): bool {
        $c = $r['template']['components'];

        return $c[1] === ['type' => 'button', 'sub_type' => 'quick_reply', 'index' => '0', 'parameters' => [['type' => 'payload', 'payload' => 'spark:abc:yes']]] && $c[2]['index'] === '1';
    });
});

it('writes new cards automatically and only publishes the ones that pass both checks', function () {
    Http::swap(new Factory);
    $round = 0;
    Http::fake(['api.anthropic.com/*' => function (HttpRequest $r) use (&$round) {
        $system = (string) $r->data()['system'];
        $body = str_contains($system, 'second reviewer')
            ? ['fits_area' => true, 'age_ok' => true, 'assumes_nothing' => ++$round === 1, 'isizulu_same' => true, 'kind' => true, 'problems' => $round === 1 ? [] : ['Assumes the family has a car.']]
            : ['cards' => [
                ['icon' => '🪨', 'prompt' => ['en' => 'This week, did {name} collect stones or leaves?', 'zu' => 'Kuleli sonto, ingabe u-{name} uqoqe amatshe noma amaqabunga?'], 'noticed' => ['en' => 'Collected stones or leaves', 'zu' => 'Uqoqe amatshe noma amaqabunga']],
                ['icon' => '🚗', 'prompt' => ['en' => 'This week, did {name} wash the family car?', 'zu' => 'Kuleli sonto, ingabe u-{name} ugeze imoto yomndeni?'], 'noticed' => ['en' => 'Washed the car', 'zu' => 'Ugeze imoto']],
                ['icon' => '❌', 'prompt' => ['en' => 'No name placeholder here?', 'zu' => 'Akukho gama?'], 'noticed' => ['en' => 'x', 'zu' => 'x']],
            ]];

        return Http::response(['content' => [['type' => 'text', 'text' => json_encode($body)]], 'usage' => ['input_tokens' => 100, 'output_tokens' => 100], 'model' => 'claude-sonnet-5-5']);
    }, '*' => Http::response([], 200)]);
    Http::preventStrayRequests();
    app(IntegrationManager::class)->save('anthropic', ['api_key' => 'sk-test'], true);

    expect(app(SparkCardGenerator::class)->generate('nature', 3))->toBe(1);
    expect(SparkCard::query()->where('source', 'ai')->pluck('status', 'icon')->all())->toBe(['🪨' => 'published', '🚗' => 'rejected']); // the card without {name} never got in
});

it('lets HQ editors write and withdraw cards, always with {name}', function () {
    [$editor, $secret] = staffWith2fa('content_editor', 'editor@lumora.co.za');
    signInHq($editor, $secret);
    $this->get('/hq/strengths')->assertOk()->assertInertia(fn ($p) => $p->has('sparkCards', 18));
    $card = ['area' => 'creating', 'icon' => '🪇', 'prompt' => ['en' => 'This week, did {name} make a shaker?', 'zu' => 'Kuleli sonto, ingabe u-{name} wenze isinkenqe?'], 'noticed' => ['en' => 'Made a shaker', 'zu' => 'Wenze isinkenqe'], 'status' => 'published'];
    $this->post('/hq/strengths/spark-cards', ['prompt' => ['en' => 'Did she make a shaker?', 'zu' => 'x']] + $card)->assertSessionHasErrors('prompt.en');
    $this->post('/hq/strengths/spark-cards', $card)->assertRedirect();
    $made = SparkCard::query()->where('source', 'hq')->sole();
    $this->put("/hq/strengths/spark-cards/{$made->uuid}", ['status' => 'withdrawn'] + $card)->assertRedirect();
    expect($made->refresh()->status)->toBe('withdrawn');
    expect(app(SparkCards::class)->eligible($this->little))->toBeTrue();
});
