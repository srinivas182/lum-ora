<?php

use App\Domain\Avatar\AvatarCatalogue;
use App\Domain\Avatar\AvatarService;
use App\Models\AvatarItem;
use App\Models\LearnerProfile;
use App\Models\Plan;
use Database\Seeders\AvatarItemSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Support\Facades\Schema;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    seedRoles();
    $this->seed([PlanSeeder::class, AvatarItemSeeder::class]);
    $this->parent = parentUser();
    $this->learner = LearnerProfile::factory()->create(['guardian_user_id' => $this->parent->id, 'first_name' => 'Ayanda', 'date_of_birth' => now()->subYears(10)->toDateString()]);
    $this->token = $this->parent->createToken('phone', ['guardian'])->plainTextToken;
    $this->child = $this->parent->createToken('kid', ['learner:'.$this->learner->uuid])->plainTextToken;
});

function look(array $changes = []): array
{
    return $changes + AvatarCatalogue::DEFAULT_CHOICE;
}

it('loads the shared catalogue, with all sixteen hairstyles and no prices', function () {
    expect(AvatarItem::count())->toBe(count(AvatarCatalogue::data()['items']))
        ->and(AvatarItem::where('slot', 'hair')->count())->toBe(16)
        ->and(Schema::getColumnListing('avatar_items'))->not->toContain('price_cents')->not->toContain('price');

    // Re-running the seeder (every deploy) changes nothing.
    $this->seed(AvatarItemSeeder::class);
    expect(AvatarItem::count())->toBe(count(AvatarCatalogue::data()['items']));
});

it('lets the child save a look from their own items and shows it everywhere', function () {
    $this->withToken($this->child)->getJson("/api/v1/learners/{$this->learner->uuid}/avatar")->assertOk()
        ->assertJsonPath('data.is_set', false)
        ->assertJsonPath('data.world', 'rising')
        ->assertJsonPath('data.choice.hair', 'puffs');

    $this->withToken($this->child)->putJson("/api/v1/learners/{$this->learner->uuid}/avatar", ['choice' => look(['hair' => 'locs', 'skin' => 8, 'topColour' => 'green', 'held' => 'book'])])->assertOk()
        ->assertJsonPath('data.is_set', true)
        ->assertJsonPath('data.choice.hair', 'locs');

    $this->withToken($this->token)->getJson('/api/v1/learners')->assertJsonPath('data.0.avatar.hair', 'locs')->assertJsonPath('data.0.avatar_set', true);
    expect(Activity::where('event', 'avatar_created')->count())->toBe(1);
});

it('refuses locked items, unknown items and colours, and career items before The Studio', function () {
    $url = "/api/v1/learners/{$this->learner->uuid}/avatar";
    $this->withToken($this->child)->putJson($url, ['choice' => look(['headwear' => 'crown'])])->assertUnprocessable()->assertJsonValidationErrors('choice.headwear');
    $this->withToken($this->child)->putJson($url, ['choice' => look(['hair' => 'mohawk-9000'])])->assertUnprocessable()->assertJsonValidationErrors('choice.hair');
    $this->withToken($this->child)->putJson($url, ['choice' => look(['topColour' => '#ff00ff'])])->assertJsonValidationErrors('choice.topColour');
    $this->withToken($this->child)->putJson($url, ['choice' => look(['skin' => 10])])->assertJsonValidationErrors('choice.skin');
    $partial = look();
    unset($partial['shoes']);
    $this->withToken($this->child)->putJson($url, ['choice' => $partial])->assertJsonValidationErrors('choice.shoes');

    $coat = AvatarItem::where('key', 'lab-coat')->first();
    app(AvatarService::class)->grant($this->learner, $coat, null, 'Careers week');
    $this->withToken($this->child)->putJson($url, ['choice' => look(['top' => 'lab-coat'])])->assertJsonValidationErrors('choice.top');
    $item = collect($this->withToken($this->child)->getJson($url)->json('data.items'))->firstWhere('key', 'lab-coat');
    expect($item['owned'])->toBeTrue()->and($item['wearable_now'])->toBeFalse()->and($item['hint'])->toBe('Unlocks in The Studio');
});

it('awards milestone items once, and HQ can give items with a reason', function () {
    $service = app(AvatarService::class);
    expect($service->awardMilestone($this->learner, 'challenge_completed'))->toEqualCanonicalizing(['sunnies', 'paintbrush', 'trophy'])
        ->and($service->awardMilestone($this->learner, 'challenge_completed'))->toBe([]);

    $this->withToken($this->child)->putJson("/api/v1/learners/{$this->learner->uuid}/avatar", ['choice' => look(['glasses' => 'sunnies', 'held' => 'trophy'])])->assertOk();

    [$admin, $secret] = staffWith2fa();
    signInHq($admin, $secret);
    $this->post("/hq/learners/{$this->learner->uuid}/avatar-items", ['item' => 'crown', 'reason' => 'Maths week winner'])->assertRedirect()->assertSessionHas('status');
    $this->post("/hq/learners/{$this->learner->uuid}/avatar-items", ['item' => 'tshirt', 'reason' => 'Starter items are for everyone'])->assertSessionHasErrors('item');
    expect($service->earned($this->learner->refresh()))->toContain('crown');
    expect(Activity::where('event', 'avatar_item_earned')->latest('id')->first()->properties['reason'])->toBe('Maths week winner');
});

it('keeps the same look when the learner grows into the next world, and says so once', function () {
    $this->learner->update(['date_of_birth' => now()->subYears(14)->addDays(3)->toDateString()]);
    $this->withToken($this->child)->putJson("/api/v1/learners/{$this->learner->uuid}/avatar", ['choice' => look(['hair' => 'braids', 'skin' => 7])])->assertOk()
        ->assertJsonPath('data.world', 'rising')->assertJsonPath('data.grew_up', null);

    $this->travel(4)->days();
    $res = $this->withToken($this->child)->getJson("/api/v1/learners/{$this->learner->uuid}/avatar")->assertOk();
    expect($res->json('data.world'))->toBe('future')
        ->and($res->json('data.grew_up'))->toBe(['from' => 'rising', 'to' => 'future'])
        ->and($res->json('data.choice.hair'))->toBe('braids')
        ->and($res->json('data.choice.skin'))->toBe(7);

    $this->withToken($this->child)->postJson("/api/v1/learners/{$this->learner->uuid}/avatar/seen")->assertJsonPath('data.grew_up', null);
});

it('lets a teen with their own login change their avatar, but not other families or HQ', function () {
    $other = parentUser(['phone' => '+27829990000']);
    $this->actingAs($other)->getJson("/api/v1/learners/{$this->learner->uuid}/avatar", ['Referer' => config('app.url')])->assertForbidden();

    [$support, $secret] = staffWith2fa('support', 'help@lumora.co.za');
    $supportToken = $support->createToken('x', ['*'])->plainTextToken;
    $this->withToken($supportToken)->putJson("/api/v1/learners/{$this->learner->uuid}/avatar", ['choice' => look()])->assertForbidden();
});

it('never lets billing touch avatar items', function () {
    $billing = collect(glob(app_path('Domain/Billing/*.php')) ?: [])->merge(glob(app_path('Domain/Billing/*/*.php')) ?: [])
        ->merge(glob(app_path('Http/Controllers/Api/V1/Billing/*.php')) ?: []);
    expect($billing)->not->toBeEmpty();
    foreach ($billing as $file) {
        expect(file_get_contents($file))->not->toMatch('/Avatar(Item|Service|Catalogue)|avatar_items/', basename($file));
    }
    foreach (Plan::all() as $plan) {
        expect(collect(array_keys($plan->entitlements))->filter(fn ($k) => str_contains($k, 'avatar')))->toBeEmpty();
    }
});
