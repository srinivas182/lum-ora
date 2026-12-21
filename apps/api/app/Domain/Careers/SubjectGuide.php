<?php

declare(strict_types=1);

namespace App\Domain\Careers;

use App\Models\Career;
use App\Models\LearnerProfile;
use App\Models\Subject;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The Grade 9 subject-choice guide (Sprint 14B, S14-4).
 *
 * A learner builds up to three FET combinations (a Mathematics choice plus
 * three electives) and sees which careers each keeps open: their saved
 * careers and Strength Map matches first, and any they add. Guidance, not a
 * decision: the wording sends them to their family and school.
 */
final class SubjectGuide
{
    public const MATHS = ['MATH', 'MATH_LIT', 'TECH_MATH'];

    public const ELECTIVES = [
        'PHYS_SCI', 'LIFE_SCI', 'ACCOUNTING', 'BUSINESS', 'ECONOMICS', 'GEOGRAPHY', 'HISTORY', 'CAT', 'IT', 'EGD', 'TOURISM', 'AGRI_SCI', 'AGRI_MGMT', 'AGRI_TECH',
        'CONSUMER', 'HOSPITALITY', 'VISUAL_ARTS', 'DRAMATIC_ARTS', 'MUSIC', 'DANCE', 'DESIGN', 'TECH_SCI', 'CIVIL_TECH', 'ELEC_TECH', 'MECH_TECH', 'RELIGION',
        'SPORT_SCI', 'MARINE_SCI', 'MARITIME_ECON', 'NAUTICAL_SCI',
    ];

    public function __construct(private readonly CareerMatcher $matcher) {}

    /** @return array<string, mixed> */
    public function options(LearnerProfile $learner, string $lang): array
    {
        $names = Subject::query()->whereIn('code', array_merge(self::MATHS, self::ELECTIVES))->pluck('name', 'code');
        $overview = $this->matcher->overview($learner, $lang);
        $careers = collect($overview['saved'])->map(fn (array $c): array => $c + ['why' => 'saved'])
            ->concat(collect($overview['matches'])->map(fn (array $c): array => $c + ['why' => 'match']))
            ->unique('slug')->take(8)->map(fn (array $c): array => ['slug' => $c['slug'], 'name' => $c['name'], 'icon' => $c['icon'] ?? '', 'why' => $c['why']])->values()->all();

        return [
            'maths' => array_values(array_filter(array_map(fn (string $c): ?array => isset($names[$c]) ? ['code' => $c, 'name' => (string) $names[$c]] : null, self::MATHS))),
            'electives' => collect(self::ELECTIVES)->filter(fn (string $c): bool => isset($names[$c]))->map(fn (string $c): array => ['code' => $c, 'name' => (string) $names[$c]])->sortBy('name')->values()->all(),
            'careers' => $careers,
        ];
    }

    /**
     * @param  list<array{maths: string, electives: list<string>}>  $combos
     * @param  list<string>  $careerSlugs
     * @return list<array<string, mixed>>
     */
    public function compare(array $combos, array $careerSlugs, string $lang): array
    {
        $careers = Career::query()->whereIn('slug', $careerSlugs)->where('status', 'published')->get()->sortBy(fn (Career $c): int => (int) array_search($c->slug, $careerSlugs, true))->values();
        if ($careers->isEmpty()) {
            throw ValidationException::withMessages(['careers' => 'Choose at least one career to compare.']);
        }
        $needs = DB::table('career_subjects')->join('subjects', 'subjects.id', '=', 'career_subjects.subject_id')->whereIn('career_id', $careers->pluck('id'))
            ->get(['career_id', 'subjects.code', 'subjects.name', 'need'])->groupBy('career_id');

        $out = [];
        foreach ($combos as $combo) {
            $have = array_merge([$combo['maths']], $combo['electives']);
            $rows = [];
            foreach ($careers as $c) {
                $missing = [];
                $partly = [];
                $helpful = [];
                foreach ($needs[$c->id] ?? [] as $n) {
                    $code = (string) $n->code;
                    $isLanguage = str_ends_with($code, '_HL') || str_ends_with($code, '_FAL');
                    $met = $isLanguage || in_array($code, $have, true);
                    if ($n->need === 'required') {
                        if ($met) {
                            continue;
                        }
                        if ($code === 'MATH' && $combo['maths'] === 'TECH_MATH') {
                            $partly[] = (string) $n->name;
                        } else {
                            $missing[] = (string) $n->name;
                        }
                    } elseif ($met && ! $isLanguage) {
                        $helpful[] = (string) $n->name;
                    }
                }
                $rows[] = ['slug' => $c->slug, 'name' => $c->label($lang), 'status' => $missing !== [] ? 'closed' : ($partly !== [] ? 'partly' : 'open'), 'missing' => $missing, 'partly' => $partly, 'helpful' => $helpful];
            }
            $warnings = [];
            if ($combo['maths'] === 'MATH_LIT') {
                $warnings[] = 'maths_lit';
            }
            if ($combo['maths'] === 'TECH_MATH') {
                $warnings[] = 'tech_maths';
            }
            if ($combo['maths'] !== 'MATH_LIT' && ! in_array('PHYS_SCI', $combo['electives'], true) && ! in_array('TECH_SCI', $combo['electives'], true)) {
                $warnings[] = 'no_science';
            }
            $out[] = ['maths' => $combo['maths'], 'electives' => $combo['electives'], 'careers' => $rows, 'open' => count(array_filter($rows, fn (array $r): bool => $r['status'] === 'open')), 'warnings' => $warnings];
        }

        return $out;
    }
}
