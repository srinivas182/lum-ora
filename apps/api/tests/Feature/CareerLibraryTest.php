<?php

use App\Domain\Careers\CareerLibrary;
use App\Domain\Careers\CareerWriter;
use App\Domain\Integrations\IntegrationManager;
use App\Models\Career;
use App\Models\CareerPath;
use Database\Seeders\CareerLibrarySeeder;
use Database\Seeders\CurriculumSeeder;
use Database\Seeders\StrengthMapSeeder;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    seedRoles();
    $this->seed([CurriculumSeeder::class, StrengthMapSeeder::class, CareerLibrarySeeder::class]);
});

function fakeCareerAi(bool $factsCorrect = true): void
{
    Http::swap(new Factory);
    Http::fake(['api.anthropic.com/*' => function (HttpRequest $r) use ($factsCorrect) {
        $system = (string) $r->data()['system'];
        $body = str_contains($system, 'fact-check')
            ? ['matches_occupation' => true, 'facts_correct' => $factsCorrect, 'routes_realistic_sa' => true, 'nqf_correct' => true, 'gender_neutral' => true, 'no_salary_promises' => true, 'isizulu_same' => true, 'age_ok' => true, 'problems' => $factsCorrect ? [] : ['Electricians do not need a degree.']]
            : [
                'name' => ['en' => 'Electrician', 'zu' => 'Usogesi'],
                'about' => ['en' => 'Electricians install and repair the wiring that brings power to homes and businesses.', 'zu' => 'Osogesi bafaka futhi balungise izintambo eziletha ugesi emakhaya nasemabhizinisini.'],
                'day' => ['en' => 'An electrician might wire a new house in the morning and find a fault at a shop in the afternoon, always working safely.', 'zu' => 'Usogesi angase afake izintambo endlini entsha ekuseni bese ethola iphutha esitolo ntambama, ephepha njalo.'],
                'skills' => ['en' => ['Working safely', 'Reading plans', 'Solving problems'], 'zu' => ['Ukusebenza ngokuphepha', 'Ukufunda amapulani', 'Ukuxazulula izinkinga']],
                'little' => ['en' => 'Electricians help bring light to our homes.', 'zu' => 'Osogesi basisiza ukuthi kube nokukhanya emakhaya ethu.', 'name' => ['en' => 'Electrician', 'zu' => 'Usogesi']],
                'paths' => [
                    ['route' => 'tvet', 'nqf' => 4, 'description' => ['en' => 'N1–N3 Electrical at a TVET college', 'zu' => 'I-N1–N3 kagesi ekolishi le-TVET'], 'duration' => '1–2 years'],
                    ['route' => 'apprenticeship', 'nqf' => 4, 'description' => ['en' => 'An apprenticeship ending in a trade test', 'zu' => 'Ukufunda umsebenzi okuphela ngokuhlolwa'], 'duration' => '3 years'],
                    ['route' => 'spaceship', 'nqf' => 99, 'description' => ['en' => 'x', 'zu' => 'x'], 'duration' => null],
                ],
            ];

        return Http::response(['content' => [['type' => 'text', 'text' => json_encode($body)]], 'usage' => ['input_tokens' => 100, 'output_tokens' => 100], 'model' => 'claude-sonnet-5-5']);
    }, '*' => Http::response([], 200)]);
    Http::preventStrayRequests();
    app(IntegrationManager::class)->save('anthropic', ['api_key' => 'sk-test'], true);
}

it('builds draft careers from the 2024 high-demand list with OFO codes, links and sources, and never duplicates', function () {
    $electrician = Career::query()->where('ofo_code', '671101')->sole();
    expect($electrician->title)->toBe('Electrician') // the gazette's asterisk is dropped
        ->and($electrician->status)->toBe('draft')->and($electrician->demand)->toBe('high')
        ->and($electrician->helper_icon)->toBe('💡')
        ->and($electrician->sources[0]['label'])->toContain('2024')
        ->and($electrician->areaWeights())->toHaveKey('making');
    expect(CareerPath::query()->where('career_id', $electrician->id)->pluck('route')->all())->toContain('apprenticeship');
    expect(DB::table('career_subjects')->join('subjects', 'subjects.id', '=', 'subject_id')->where('career_id', $electrician->id)->pluck('code')->all())->toContain('ELEC_TECH');

    $doctor = Career::query()->where('ofo_code', '221101')->sole();
    expect(DB::table('career_subjects')->join('subjects', 'subjects.id', '=', 'subject_id')->where('career_id', $doctor->id)->where('need', 'required')->pluck('code')->sort()->values()->all())->toBe(['LIFE_SCI', 'MATH', 'PHYS_SCI'])
        ->and($doctor->nqf_min)->toBe(8);

    $total = Career::query()->count();
    expect($total)->toBeGreaterThan(150);
    expect(Career::query()->whereNull('ofo_code')->where('slug', 'musician')->exists())->toBeTrue(); // creative careers not on the list
    expect(app(CareerLibrary::class)->import()['created'])->toBe(0);
    expect(Career::query()->count())->toBe($total);

    // Every area has careers that are strong in it.
    foreach (DB::table('strength_areas')->pluck('key') as $area) {
        expect(DB::table('career_areas')->where('area', $area)->where('weight', '>=', 0.7)->count())->toBeGreaterThan(5);
    }
});

it('writes, moderates and fact-checks a career with a second model, keeping only valid routes', function () {
    fakeCareerAi();
    $career = Career::query()->where('ofo_code', '671101')->sole();
    expect(app(CareerWriter::class)->write($career))->toBeTrue();
    $career->refresh();
    expect($career->status)->toBe('published')->and($career->source_type)->toBe('ai')
        ->and($career->name['zu'])->toBe('Usogesi')->and($career->skills['zu'])->toHaveCount(3)
        ->and($career->checked_at?->toDateString())->toBe(now()->toDateString())
        ->and($career->checks['review']['pass'])->toBeTrue()
        ->and($career->checks['little']['en'])->toContain('light')->and($career->checks['little']['name']['zu'])->toBe('Usogesi');
    expect(CareerPath::query()->where('career_id', $career->id)->pluck('route')->all())->toBe(['tvet', 'apprenticeship']); // the made-up route was dropped
    expect([$career->nqf_min, $career->nqf_max])->toBe([4, 4]);
    expect(app(CareerLibrary::class)->balance()['published'])->toBe(1);
});

it('keeps a career as a draft when the fact-check fails, and gives up after three tries', function () {
    fakeCareerAi(factsCorrect: false);
    $writer = app(CareerWriter::class);
    $career = Career::query()->where('ofo_code', '671101')->sole();
    expect($writer->write($career))->toBeFalse();
    $career->refresh();
    expect($career->status)->toBe('draft')->and($career->about)->toBeNull()
        ->and($career->checks['review']['problems'])->toBe(['Electricians do not need a degree.'])->and($career->checks['attempts'])->toBe(1);

    $career->forceFill(['checks' => ['attempts' => 3]])->save();
    Career::query()->whereKeyNot($career->id)->update(['status' => 'withdrawn']);
    expect($writer->topUp(5))->toBe(['published' => 0, 'failed' => 0]);
});

it('re-checks published careers after the re-check period, but leaves HQ-edited ones alone', function () {
    fakeCareerAi();
    $writer = app(CareerWriter::class);
    $a = Career::query()->where('ofo_code', '671101')->sole();
    $b = Career::query()->where('ofo_code', '642601')->sole();
    $writer->write($a);
    $writer->write($b);
    Career::query()->whereIn('id', [$a->id, $b->id])->update(['checked_at' => now()->subMonths(13)->toDateString()]);
    $b->forceFill(['source_type' => 'hq'])->save();

    expect($writer->recheck(10))->toBe(['published' => 1, 'failed' => 0]);
    expect($a->refresh()->checked_at?->toDateString())->toBe(now()->toDateString());
    expect($b->refresh()->checked_at?->toDateString())->toBe(now()->subMonths(13)->toDateString());
});

it('lets HQ filter, edit, withdraw and write careers; viewers can only look', function () {
    [$editor, $secret] = staffWith2fa('content_editor', 'editor@lumora.co.za');
    signInHq($editor, $secret);
    $this->get('/hq/careers?helpers=1&career=electrician')->assertOk()->assertInertia(fn ($p) => $p->component('hq/Careers')
        ->has('careers', count(CareerLibrary::HELPERS) + 2) // plus firefighter and police officer
        ->where('selected.ofo_code', '671101')->where('balance.published', 0)->where('ai', false));

    $career = Career::query()->where('slug', 'electrician')->sole();
    $mathId = DB::table('subjects')->where('code', 'MATH')->value('id');
    $payload = [
        'name' => ['en' => 'Electrician', 'zu' => 'Usogesi'], 'about' => ['en' => 'Installs and fixes wiring.', 'zu' => 'Ufaka futhi alungise izintambo.'],
        'day' => ['en' => 'Wires houses and finds faults.', 'zu' => 'Ufaka izintambo ezindlini.'], 'skills' => ['en' => ['Safety', 'Plans'], 'zu' => ['Ukuphepha', 'Amapulani']],
        'helper_icon' => '💡', 'areas' => ['making' => 1, 'thinking' => 0.4], 'subjects' => [$mathId => 'helpful'],
        'paths' => [['route' => 'apprenticeship', 'nqf' => 4, 'description' => ['en' => 'Apprenticeship and trade test', 'zu' => 'Ukufunda umsebenzi'], 'duration' => '3 years']],
        'sources' => [['label' => 'DHET 2024', 'url' => 'https://www.gov.za/x']],
    ];
    $this->put('/hq/careers/electrician', ['areas' => ['magic' => 1]] + $payload)->assertStatus(422);
    $this->put('/hq/careers/electrician', ['sources' => [['label' => 'x', 'url' => 'http://insecure.example']]] + $payload)->assertSessionHasErrors('sources.0.url');
    $this->put('/hq/careers/electrician', $payload)->assertRedirect();
    $career->refresh();
    expect($career->status)->toBe('published')->and($career->source_type)->toBe('hq')->and($career->areaWeights())->toEqual(['making' => 1.0, 'thinking' => 0.4])
        ->and(CareerPath::query()->where('career_id', $career->id)->count())->toBe(1);

    $this->post('/hq/careers/electrician/status', ['status' => 'withdrawn'])->assertRedirect();
    expect($career->refresh()->status)->toBe('withdrawn');
    $this->post('/hq/careers/plumber/status', ['status' => 'published'])->assertStatus(422); // not written yet
    $this->post('/hq/careers/plumber/write')->assertStatus(422); // no AI connected
});
