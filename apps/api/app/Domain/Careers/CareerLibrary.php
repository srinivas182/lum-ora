<?php

declare(strict_types=1);

namespace App\Domain\Careers;

use App\Models\Career;
use App\Models\CareerPath;
use App\Models\Subject;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Builds the career library (Sprint 8B, S8-1).
 *
 * - `import()` reads the DHET National List of Occupations in High Demand
 *   2024 (`database/data/oihd_2024.txt`, OFO 2021 codes) plus a short list of
 *   well-known careers that are not on it (so creative and people careers are
 *   not under-represented), and creates draft careers with starting links
 *   from `CareerRules`. Running it again never overwrites text that has been
 *   written or edited; it only adds new careers and fills empty links.
 * - `balance()` counts published careers per area, NQF band and route, so HQ
 *   can see when the library leans one way.
 */
final class CareerLibrary
{
    public const OIHD_SOURCE = ['label' => 'DHET National List of Occupations in High Demand 2024 (Gazette 50510)', 'url' => 'https://www.gov.za/sites/default/files/gcis_document/202404/50510gen2414.pdf'];

    /** Careers shown to ages 1–7 as "People who help us": OFO code => icon. */
    public const HELPERS = [
        '221101' => '🩺', '222104' => '💉', '234101' => '🍎', '671101' => '💡', '642601' => '🔧', '343401' => '🍲',
        '225101' => '🐶', '131101' => '🚜', '681201' => '🍞', '641201' => '🧱', '532203' => '🏠', '641502' => '🪚',
    ];

    /**
     * Careers not on the 2024 high-demand list. No OFO code is stored for these
     * until one is checked; demand stays empty.
     *
     * @var array<string, array{0: array<string, float>, 1: array<string, string>, 2: string, 3: int, 4: string, 5?: string}>
     */
    public const EXTRAS = [
        'Firefighter' => [['people' => 0.9, 'making' => 0.6], ['LIFE_SCI' => 'helpful'], 'short_course', 4, 'Fire-fighting training with a municipal fire service', '🚒'],
        'Police Officer' => [['people' => 0.9, 'leading' => 0.6], ['EN_HL' => 'helpful'], 'short_course', 5, 'Basic police training with SAPS', '👮'],
        'Social Worker' => [['people' => 1.0, 'leading' => 0.4], ['LIFE_SCI' => 'helpful', 'EN_HL' => 'helpful'], 'university', 8, 'Bachelor of Social Work at a university'],
        'Occupational Therapist' => [['people' => 1.0, 'creating' => 0.4, 'nature' => 0.5], ['LIFE_SCI' => 'required', 'MATH' => 'helpful'], 'university', 8, 'Bachelor of Occupational Therapy at a university'],
        'Dentist' => [['people' => 0.9, 'nature' => 0.7, 'making' => 0.5], ['MATH' => 'required', 'PHYS_SCI' => 'required', 'LIFE_SCI' => 'required'], 'university', 8, 'Bachelor of Dental Surgery at a university'],
        'Librarian' => [['people' => 0.8, 'thinking' => 0.6], ['EN_HL' => 'helpful'], 'university', 7, 'A degree in information science'],
        'Journalist' => [['creating' => 0.9, 'people' => 0.7], ['EN_HL' => 'required', 'HISTORY' => 'helpful'], 'university', 7, 'A degree or diploma in journalism or media'],
        'Musician' => [['creating' => 1.0, 'people' => 0.5], ['MUSIC' => 'helpful'], 'university', 7, 'A music degree or diploma, or years of practice and performing'],
        'Actor' => [['creating' => 1.0, 'people' => 0.7], ['DRAMATIC_ARTS' => 'helpful'], 'university', 7, 'A drama degree or diploma, or community theatre'],
        'Graphic Designer' => [['creating' => 1.0, 'thinking' => 0.4], ['VISUAL_ARTS' => 'helpful', 'DESIGN' => 'helpful'], 'uot', 6, 'A diploma in graphic design'],
        'Animator' => [['creating' => 1.0, 'making' => 0.6], ['VISUAL_ARTS' => 'helpful', 'IT' => 'helpful'], 'uot', 6, 'A diploma or degree in animation'],
        'Photographer' => [['creating' => 1.0, 'making' => 0.4], ['VISUAL_ARTS' => 'helpful'], 'short_course', 5, 'A photography course and a portfolio'],
        'Sports Coach' => [['people' => 0.9, 'leading' => 0.7], ['SPORT_SCI' => 'helpful', 'LO' => 'helpful'], 'short_course', 5, 'Coaching courses with a sports federation'],
        'Tour Guide' => [['people' => 0.9, 'nature' => 0.5], ['TOURISM' => 'helpful', 'GEOGRAPHY' => 'helpful'], 'short_course', 4, 'A registered tourist-guide course'],
        'Airline Pilot' => [['making' => 0.8, 'thinking' => 0.8, 'leading' => 0.5], ['MATH' => 'required', 'PHYS_SCI' => 'required'], 'short_course', 6, 'A commercial pilot licence at a flight school'],
        'Entrepreneur' => [['leading' => 1.0, 'creating' => 0.6], ['BUSINESS' => 'helpful', 'ECONOMICS' => 'helpful'], 'short_course', 4, 'Start small; business courses at a TVET college help'],
        'Game Ranger' => [['nature' => 1.0, 'leading' => 0.5], ['LIFE_SCI' => 'helpful', 'GEOGRAPHY' => 'helpful'], 'short_course', 5, 'A field-guide course (FGASA) and a nature conservation diploma'],
        'Lawyer' => [['thinking' => 0.9, 'people' => 0.7, 'leading' => 0.6], ['EN_HL' => 'required', 'HISTORY' => 'helpful'], 'university', 8, 'An LLB degree at a university, then articles'],
    ];

    /** @return array{created: int, total: int} */
    public function import(?string $file = null): array
    {
        $file ??= database_path('data/oihd_2024.txt');
        $subjects = Subject::query()->pluck('id', 'code');
        $created = 0;

        foreach ((array) file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim((string) $line);
            if ($line === '' || str_starts_with($line, '#') || ! str_contains($line, '|')) {
                continue;
            }
            [$code, $title] = array_map('trim', explode('|', $line, 2));
            $title = rtrim($title, '*');
            $career = Career::query()->firstOrNew(['ofo_code' => $code]);
            if (! $career->exists) {
                $paths = CareerRules::paths($code, $title);
                $career->fill([
                    'slug' => $this->slug($title), 'title' => $title, 'name' => ['en' => $title], 'demand' => 'high', 'status' => 'draft', 'source_type' => 'seed',
                    'sources' => [self::OIHD_SOURCE], 'helper_icon' => self::HELPERS[$code] ?? null,
                    'nqf_min' => min(array_column($paths, 1)), 'nqf_max' => max(array_column($paths, 1)),
                    'strengths' => array_keys(CareerRules::areas($code)),
                ])->save();
                $created++;
            }
            $this->link($career, CareerRules::areas($code), CareerRules::subjects($code), CareerRules::paths($code, $title), $subjects->all());
        }

        foreach (self::EXTRAS as $title => $x) {
            $career = Career::query()->firstOrNew(['slug' => Str::slug($title)]);
            if (! $career->exists) {
                $career->fill([
                    'title' => $title, 'name' => ['en' => $title], 'status' => 'draft', 'source_type' => 'seed', 'demand' => null,
                    'sources' => [['label' => 'Lumora career list', 'url' => '']], 'helper_icon' => $x[5] ?? null,
                    'nqf_min' => $x[3], 'nqf_max' => $x[3], 'strengths' => array_keys($x[0]),
                ])->save();
                $created++;
            }
            $this->link($career, $x[0], $x[1], [[$x[2], $x[3], $x[4], null]], $subjects->all());
        }

        return ['created' => $created, 'total' => Career::query()->count()];
    }

    /**
     * Fills links only where none exist yet, so HQ edits and the writer's
     * refinements survive a re-import.
     *
     * @param  array<string, float>  $areas
     * @param  array<string, string>  $subjects
     * @param  list<array{0: string, 1: int, 2: string, 3: ?string}>  $paths
     * @param  array<string, int>  $subjectIds
     */
    public function link(Career $career, array $areas, array $subjects, array $paths, array $subjectIds): void
    {
        if (! DB::table('career_areas')->where('career_id', $career->id)->exists()) {
            foreach ($areas as $area => $w) {
                DB::table('career_areas')->insert(['career_id' => $career->id, 'area' => $area, 'weight' => $w]);
            }
        }
        if (! DB::table('career_subjects')->where('career_id', $career->id)->exists()) {
            foreach ($subjects as $code => $need) {
                if (isset($subjectIds[$code])) {
                    DB::table('career_subjects')->insert(['career_id' => $career->id, 'subject_id' => $subjectIds[$code], 'need' => $need]);
                }
            }
        }
        if (! CareerPath::query()->where('career_id', $career->id)->exists()) {
            foreach ($paths as $i => $p) {
                CareerPath::create(['career_id' => $career->id, 'route' => $p[0], 'nqf' => $p[1], 'description' => ['en' => $p[2]], 'duration' => $p[3] ?? null, 'position' => $i + 1]);
            }
        }
    }

    /**
     * Published careers per area, NQF band and route (spec §4.2 balance check).
     *
     * @return array{areas: array<string, int>, nqf: list<array{0: string, 1: int}>, routes: array<string, int>, published: int, total: int}
     */
    public function balance(): array
    {
        $published = Career::query()->where('status', 'published')->pluck('id');
        $areas = [];
        foreach (DB::table('career_areas')->whereIn('career_id', $published)->where('weight', '>=', 0.7)->select('area', DB::raw('count(*) as n'))->groupBy('area')->get() as $r) {
            $areas[(string) $r->area] = (int) $r->n;
        }
        $routes = [];
        foreach (DB::table('career_paths')->whereIn('career_id', $published)->select('route', DB::raw('count(distinct career_id) as n'))->groupBy('route')->get() as $r) {
            $routes[(string) $r->route] = (int) $r->n;
        }
        $nqf = ['1–4' => 0, '5–6' => 0, '7' => 0, '8+' => 0];
        foreach (Career::query()->whereIn('id', $published)->pluck('nqf_min') as $n) {
            $n = (int) $n;
            $nqf[$n <= 4 ? '1–4' : ($n <= 6 ? '5–6' : ($n === 7 ? '7' : '8+'))]++;
        }

        // A list of pairs keeps the order (a JS object would move the numeric key "7" first).
        $bands = [];
        foreach ($nqf as $band => $n) {
            $bands[] = [(string) $band, $n];
        }

        return ['areas' => $areas, 'nqf' => $bands, 'routes' => $routes, 'published' => $published->count(), 'total' => Career::query()->count()];
    }

    private function slug(string $title): string
    {
        $base = Str::slug($title);
        $slug = $base;
        for ($i = 2; Career::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
