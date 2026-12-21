<?php

use App\Domain\Bursaries\Bursaries;
use App\Models\Bursary;
use App\Models\Career;
use App\Models\Grade;
use App\Models\LearnerProfile;
use Database\Seeders\CareerLibrarySeeder;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class]);
    [$this->editor, $this->secret] = staffWith2fa('content_editor', 'editor@lumora.co.za');
    $this->parent = parentUser();
    $this->kid = LearnerProfile::factory()->aged(16)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '11')->value('id'), 'onboarded_at' => now()]);
    $this->child = ['Authorization' => 'Bearer '.$this->parent->createToken('kid', ['learner:'.$this->kid->uuid])->plainTextToken];
    $this->base = "/api/v1/learners/{$this->kid->uuid}";
    $this->svc = app(Bursaries::class);
    $this->make = function (array $over = [], bool $verify = true): Bursary {
        $b = $this->svc->save(null, $over + ['name' => 'Engineering Bursary', 'provider' => 'Acme Mining', 'description' => 'Full cost of study.', 'requirements' => 'Maths 60%', 'fields' => ['engineering'],
            'provinces' => [], 'levels' => ['university'], 'covers' => ['tuition', 'accommodation'], 'opens_on' => null, 'closes_on' => now()->addDays(40)->toDateString(), 'rolling' => false,
            'url' => 'https://acme.example/apply', 'source_url' => null, 'notes' => null], $this->editor);
        if ($verify) {
            $this->svc->verify($b, $this->editor);
        }

        return $b->refresh();
    };
});

it('maps careers to study fields by OFO code', function () {
    expect(Bursaries::fieldForOfo('214201'))->toBe('engineering')->and(Bursaries::fieldForOfo('222103'))->toBe('health')->and(Bursaries::fieldForOfo('251203'))->toBe('it')
        ->and(Bursaries::fieldForOfo('216101'))->toBe('built_environment')->and(Bursaries::fieldForOfo('216601'))->toBe('arts')->and(Bursaries::fieldForOfo(null))->toBeNull();
});

it('shows only verified, open bursaries, with filters and career matches first', function () {
    $this->seed([StrengthMapSeeder::class, CareerLibrarySeeder::class]);
    ($this->make)();
    ($this->make)(['name' => 'Nursing Bursary', 'provider' => 'Gauteng Health', 'fields' => ['health'], 'provinces' => ['GP'], 'closes_on' => now()->addDays(10)->toDateString()]);
    ($this->make)(['name' => 'Teaching Bursary', 'provider' => 'Funza Lushaka', 'fields' => ['education'], 'rolling' => true, 'closes_on' => null, 'levels' => ['any']]);
    ($this->make)(['name' => 'Draft one'], false);
    $closed = ($this->make)(['name' => 'Closed one']);
    $closed->forceFill(['closes_on' => now()->subDays(2)])->save();

    $all = $this->getJson("{$this->base}/bursaries", $this->child)->assertOk()->json('data');
    expect(collect($all['bursaries'])->pluck('name')->all())->toBe(['Nursing Bursary', 'Engineering Bursary', 'Teaching Bursary']);
    expect($this->getJson("{$this->base}/bursaries?field=health&province=GP", $this->child)->json('data.bursaries.0.name'))->toBe('Nursing Bursary');
    expect($this->getJson("{$this->base}/bursaries?province=WC", $this->child)->json('data.bursaries'))->toHaveCount(2); // national ones only
    expect($this->getJson("{$this->base}/bursaries?deadline=2w", $this->child)->json('data.bursaries'))->toHaveCount(1);
    expect($this->getJson("{$this->base}/bursaries?deadline=rolling", $this->child)->json('data.bursaries.0.name'))->toBe('Teaching Bursary');
    expect($this->getJson("{$this->base}/bursaries?q=acme", $this->child)->json('data.bursaries'))->toHaveCount(1);
    expect($this->getJson("{$this->base}/bursaries?level=tvet", $this->child)->json('data.bursaries.0.name'))->toBe('Teaching Bursary');

    // Saving an engineering career puts engineering bursaries first.
    Career::query()->where('slug', 'civil-engineer')->update(['status' => 'published']);
    $this->postJson("{$this->base}/careers/civil-engineer/save", [], $this->child)->assertOk();
    $mine = $this->getJson("{$this->base}/bursaries", $this->child)->json('data');
    expect($mine['career_fields'])->toContain('engineering')->and($mine['bursaries'][0])->toMatchArray(['name' => 'Engineering Bursary', 'for_you' => true]);
});

it('saves bursaries and sends each reminder once: opens, 14 days, 3 days', function () {
    Carbon::setTestNow('2027-03-01 08:00:00');
    $b1 = ($this->make)(['name' => 'One', 'closes_on' => '2027-03-14']);
    $b2 = ($this->make)(['name' => 'Two', 'opens_on' => '2027-03-05', 'closes_on' => '2027-05-30']);
    $b3 = ($this->make)(['name' => 'Three', 'closes_on' => '2027-06-30']);
    foreach ([$b1, $b2, $b3] as $b) {
        $this->postJson("{$this->base}/bursaries/{$b->slug}/save", [], $this->child)->assertOk();
    }
    expect($this->getJson("{$this->base}/bursaries?saved=1", $this->child)->json('data.bursaries'))->toHaveCount(3);

    expect($this->svc->sendReminders())->toBe(1); // One: 13 days left
    expect($this->svc->sendReminders())->toBe(0); // once only
    Carbon::setTestNow('2027-03-05 08:00:00');
    expect($this->svc->sendReminders())->toBe(1); // Two opens
    Carbon::setTestNow('2027-03-11 08:00:00');
    expect($this->svc->sendReminders())->toBe(1); // One: 3 days left
    $n = DB::table('notifications')->where('learner_profile_id', $this->kid->id)->where('type', 'bursary_deadline')->where('channel', 'in_app')->orderBy('id')->pluck('title')->all();
    expect($n)->toBe(['2 weeks left: One', 'Applications are open: Two', '3 days left: One']);

    // Unsaving stops reminders; drafts can't be saved.
    $this->deleteJson("{$this->base}/bursaries/{$b3->slug}/save", [], $this->child)->assertOk();
    $draft = ($this->make)(['name' => 'Draft'], false);
    $this->postJson("{$this->base}/bursaries/{$draft->slug}/save", [], $this->child)->assertNotFound();
    Carbon::setTestNow();
});

it('lets HQ add, verify, re-check on change and import bursaries', function () {
    signInHq($this->editor, $this->secret);
    $this->get('/hq/bursaries')->assertOk()->assertInertia(fn ($p) => $p->component('hq/Bursaries'));
    $payload = ['name' => 'Data Science Bursary', 'provider' => 'Big Bank', 'description' => null, 'requirements' => null, 'fields' => ['it', 'science'], 'provinces' => ['GP', 'WC'], 'levels' => ['university'],
        'covers' => ['tuition'], 'opens_on' => null, 'closes_on' => now()->addMonth()->toDateString(), 'rolling' => false, 'url' => 'https://bank.example', 'source_url' => null, 'notes' => null];
    $this->post('/hq/bursaries', $payload)->assertRedirect();
    $b = Bursary::query()->where('name', 'Data Science Bursary')->sole();
    expect($b->status)->toBe('draft')->and($b->slug)->toStartWith('big-bank-data-science-bursary');
    $this->put("/hq/bursaries/{$b->id}/verify", ['action' => 'verify'])->assertRedirect();
    expect($b->refresh()->verified_by_user_id)->toBe($this->editor->id);
    $this->put("/hq/bursaries/{$b->id}", ['closes_on' => now()->addMonths(2)->toDateString()] + $payload)->assertRedirect();
    expect($b->refresh()->status)->toBe('draft');
    $this->post('/hq/bursaries', ['rolling' => false, 'closes_on' => null] + $payload)->assertSessionHasErrors('closes_on');

    $csv = "name,provider,description,fields,provinces,levels,covers,opens_on,closes_on,url,source_url,requirements\n"
        ."Agri Bursary,Farm Co,,agriculture,LP|MP,university|tvet,tuition|stipend,,2027-08-31,https://farm.example,,\n"
        ."Open Bursary,Trust,,commerce,,any,,,,https://trust.example,,\n"
        ."Bad,Nowhere,,cooking,,,,,,https://x.example,,\n";
    $this->post('/hq/bursaries/import', ['file' => UploadedFile::fake()->createWithContent('b.csv', $csv)])->assertSessionHas('status', fn ($s) => str_contains($s, '2 new') && str_contains($s, 'Line 4'));
    expect(Bursary::query()->where('name', 'Open Bursary')->value('rolling'))->toBeTrue()->and(Bursary::query()->where('name', 'Agri Bursary')->sole()->provinces)->toBe(['LP', 'MP']);
});

it('is for learners 13 and older, and content staff only in HQ', function () {
    $young = LearnerProfile::factory()->aged(11)->create(['guardian_user_id' => $this->parent->id, 'grade_id' => Grade::where('code', '5')->value('id'), 'onboarded_at' => now()]);
    $h = ['Authorization' => 'Bearer '.$this->parent->createToken('y', ['learner:'.$young->uuid])->plainTextToken];
    $this->getJson("/api/v1/learners/{$young->uuid}/bursaries", $h)->assertNotFound();
    [$support, $s] = staffWith2fa('support', 'support@lumora.co.za');
    signInHq($support, $s);
    $this->get('/hq/bursaries')->assertForbidden();
});
