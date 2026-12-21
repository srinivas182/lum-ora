<?php

declare(strict_types=1);

namespace App\Domain\Careers;

use App\Domain\Careers\Video\CareerVideoStudio;
use App\Domain\Learners\AgeWorld;
use App\Domain\Simulations\CareerSimulations;
use App\Domain\Strengths\StrengthMap;
use App\Domain\Universities\UniversityData;
use App\Models\Career;
use App\Models\CareerPath;
use App\Models\LearnerProfile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Careers in Explore (Sprint 8C, spec §4.3; S8-2, S8-3).
 *
 * - Match = Σ(area weight × the learner's value in that area) ÷ Σ weights,
 *   where the value is the mean of interest and ability (whichever exist),
 *   never below zero. Only published careers.
 * - Always at least 3 suggestions whose main areas differ, then the best of
 *   the rest (up to 8). Nothing is ruled out: every career can be browsed.
 * - With no evidence yet, a "starter" set gives one career per area.
 * - Ages 1–7 get no matching at all: "People who help us" instead.
 * - Numbers (percent) only for The Studio (14–18), like the Strength Map.
 */
final class CareerMatcher
{
    public const MIN_DIVERSE = 3;

    public const MAX_MATCHES = 8;

    /** No more than this many suggestions share a main area, so the list never narrows to one kind of job. */
    public const MAX_PER_AREA = 3;

    public function __construct(private readonly StrengthMap $map, private readonly CareerVideoStudio $videos, private readonly UniversityData $universities, private readonly CareerSimulations $simulations) {}

    /** @return array{world: string, starter: bool, sharpen: bool, matches: list<array<string, mixed>>, saved: list<array<string, mixed>>, helpers: list<array<string, mixed>>} */
    public function overview(LearnerProfile $learner, string $lang): array
    {
        $world = $learner->world();
        $saved = $this->savedIds($learner);
        $out = ['world' => $world->value, 'starter' => false, 'sharpen' => false, 'matches' => [], 'saved' => [], 'helpers' => []];
        if ($world === AgeWorld::Little) {
            $out['helpers'] = $this->helpers($lang);

            return $out;
        }

        $scores = $this->map->scores($learner);
        $areas = $this->areas($lang);
        $ranked = $this->rank($scores);
        $out['starter'] = $ranked['starter'];
        $out['sharpen'] = ! $ranked['starter'] && collect($scores)->every(fn (array $s): bool => $s['confidence'] === 'low');
        $careers = Career::query()->whereIn('id', array_merge(array_keys($ranked['picked']), $saved))->get()->keyBy('id');
        foreach ($ranked['picked'] as $id => $score) {
            $c = $careers->get($id);
            if ($c !== null) {
                $out['matches'][] = $this->card($c, $lang, $areas, $saved, $ranked['starter'] ? null : $this->match($c, $score, $scores, $areas, $world));
            }
        }
        foreach ($saved as $id) {
            $c = $careers->get($id);
            if ($c !== null && $c->status === 'published') {
                $out['saved'][] = $this->card($c, $lang, $areas, $saved, null);
            }
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    public function browse(LearnerProfile $learner, string $lang, ?string $area, ?string $q): array
    {
        $areas = $this->areas($lang);
        $saved = $this->savedIds($learner);
        $query = Career::query()->where('status', 'published')->orderBy('title');
        if ($area !== null && $area !== '') {
            $query->whereIn('id', DB::table('career_areas')->where('area', $area)->where('weight', '>=', 0.7)->select('career_id'));
        }
        if ($q !== null && trim($q) !== '') {
            $term = '%'.trim($q).'%';
            $query->where(fn ($w) => $w->where('title', 'ilike', $term)->orWhereRaw("name->>'zu' ilike ?", [$term]));
        }

        return $query->limit(300)->get()->map(fn (Career $c): array => $this->card($c, $lang, $areas, $saved, null))->values()->all();
    }

    /** @return array<string, mixed> */
    public function page(LearnerProfile $learner, Career $career, string $lang): array
    {
        $areas = $this->areas($lang);
        $world = $learner->world();
        $match = null;
        if ($world !== AgeWorld::Little) {
            $scores = $this->map->scores($learner);
            $match = $this->match($career, $this->score($career->areaWeights(), $scores), $scores, $areas, $world);
        }
        $little = (array) ($career->checks['little'] ?? []);
        $card = $this->card($career, $lang, $areas, $this->savedIds($learner), $match);
        if ($world === AgeWorld::Little && is_array($little['name'] ?? null)) {
            $card['name'] = $this->pick($little['name'], $lang) ?: $card['name'];
        }

        return $card + [
            'day' => $this->pick($career->day, $lang),
            'skills' => $career->skills[$lang] ?? $career->skills['en'] ?? [],
            'little' => $this->pick($little, $lang),
            'subjects' => DB::table('career_subjects')->join('subjects', 'subjects.id', '=', 'career_subjects.subject_id')->where('career_id', $career->id)
                ->orderByRaw("case need when 'required' then 0 else 1 end")->orderBy('subjects.name')->get(['subjects.name', 'career_subjects.need'])
                ->map(fn (object $s): array => ['name' => (string) $s->name, 'need' => (string) $s->need])->values()->all(),
            'paths' => CareerPath::query()->where('career_id', $career->id)->orderBy('position')->get()
                ->map(fn (CareerPath $p): array => ['route' => $p->route, 'nqf' => $p->nqf, 'description' => $this->pick($p->description, $lang), 'duration' => $p->duration])->values()->all(),
            'areas' => collect($career->areaWeights())->sortDesc()->map(fn (float $w, string $k): array => ['key' => $k, 'name' => $areas[$k]['name'] ?? $k, 'icon' => $areas[$k]['icon'] ?? '', 'weight' => $w])->values()->all(),
            'ofo_code' => $career->ofo_code,
            'sources' => $career->sources ?? [],
            'checked_at' => $career->checked_at?->toDateString(),
            'video' => $this->videos->forPage($career, $world->value, $lang),
            // Sprint 13A: verified programmes only, for 8–18 (S13-1).
            'where_to_study' => $world === AgeWorld::Little ? [] : $this->universities->whereToStudy($career),
            // Sprint 13B: "Try a day in this job".
            'simulation' => $this->simulations->forCareer($career, $learner, $lang),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function helpers(string $lang): array
    {
        return Career::query()->where('status', 'published')->whereNotNull('helper_icon')->orderBy('title')->get()
            ->map(fn (Career $c): array => ['slug' => $c->slug, 'name' => $this->pick((array) ($c->checks['little']['name'] ?? []), $lang) ?: $c->label($lang), 'icon' => (string) $c->helper_icon,
                'little' => $this->pick((array) ($c->checks['little'] ?? []), $lang) ?: $this->pick($c->about, $lang)])->values()->all();
    }

    public function save(LearnerProfile $learner, Career $career, bool $on): void
    {
        if ($on) {
            DB::table('saved_careers')->insertOrIgnore(['learner_profile_id' => $learner->id, 'career_id' => $career->id, 'created_at' => now()]);
        } else {
            DB::table('saved_careers')->where('learner_profile_id', $learner->id)->where('career_id', $career->id)->delete();
        }
    }

    /**
     * @param  array<string, array{interest: ?float, ability: ?float, glow: int, confidence: string, notes: list<string>}>  $scores
     * @return array{starter: bool, picked: array<int, float>}
     */
    public function rank(array $scores): array
    {
        $weights = DB::table('career_areas')->join('careers', 'careers.id', '=', 'career_areas.career_id')->where('careers.status', 'published')
            ->get(['career_areas.career_id', 'career_areas.area', 'career_areas.weight', 'careers.demand', 'careers.title'])->groupBy('career_id');
        $rows = [];
        foreach ($weights as $id => $ws) {
            $w = [];
            foreach ($ws as $r) {
                $w[(string) $r->area] = (float) $r->weight;
            }
            arsort($w);
            $first = $ws->first();
            $rows[] = ['id' => (int) $id, 'score' => $this->score($w, $scores), 'main' => (string) array_key_first($w), 'high' => $first !== null && $first->demand === 'high', 'title' => $first !== null ? (string) $first->title : ''];
        }
        $starter = collect($scores)->every(fn (array $s): bool => $s['interest'] === null && $s['ability'] === null);
        usort($rows, fn (array $a, array $b): int => [$b['score'], $b['high'], $a['title']] <=> [$a['score'], $a['high'], $b['title']]);

        $picked = [];
        $mains = [];
        // One per main area first, so suggestions never collapse into one area.
        foreach ($rows as $r) {
            if (! in_array($r['main'], $mains, true)) {
                $picked[$r['id']] = $r['score'];
                $mains[] = $r['main'];
            }
            if (count($mains) >= ($starter ? 6 : self::MIN_DIVERSE)) {
                break;
            }
        }
        if (! $starter) {
            $perArea = array_count_values($mains);
            foreach ($rows as $r) {
                if (count($picked) >= self::MAX_MATCHES) {
                    break;
                }
                if (! isset($picked[$r['id']]) && ($perArea[$r['main']] ?? 0) < self::MAX_PER_AREA) {
                    $picked[$r['id']] = $r['score'];
                    $perArea[$r['main']] = ($perArea[$r['main']] ?? 0) + 1;
                }
            }
            arsort($picked);
        }

        return ['starter' => $starter, 'picked' => $picked];
    }

    /**
     * @param  array<string, float>  $weights
     * @param  array<string, array{interest: ?float, ability: ?float, glow: int, confidence: string, notes: list<string>}>  $scores
     */
    public function score(array $weights, array $scores): float
    {
        $sum = 0.0;
        $total = 0.0;
        foreach ($weights as $area => $w) {
            $total += $w;
            $sum += $w * $this->value($scores[$area] ?? null);
        }

        return $total > 0 ? round($sum / $total, 4) : 0.0;
    }

    /** @param  ?array{interest: ?float, ability: ?float, glow: int, confidence: string, notes: list<string>}  $s */
    private function value(?array $s): float
    {
        if ($s === null) {
            return 0.0;
        }
        $parts = array_values(array_filter([$s['interest'], $s['ability']], fn (?float $v): bool => $v !== null));

        return $parts === [] ? 0.0 : max(0.0, array_sum($parts) / count($parts));
    }

    /**
     * "Why this?": the areas that add most to this match, the brightest one,
     * and up to two things the learner actually did.
     *
     * @param  array<string, array{interest: ?float, ability: ?float, glow: int, confidence: string, notes: list<string>}>  $scores
     * @param  array<string, array{name: string, icon: string}>  $areas
     * @return array{level: string, percent: ?int, why: array{areas: list<array{key: string, name: string, icon: string}>, brightest: ?string, notes: list<string>}}
     */
    private function match(Career $career, float $score, array $scores, array $areas, AgeWorld $world): array
    {
        $contrib = [];
        foreach ($career->areaWeights() as $area => $w) {
            $v = $this->value($scores[$area] ?? null);
            if ($v > 0) {
                $contrib[$area] = $w * $v;
            }
        }
        arsort($contrib);
        $top = array_slice(array_keys($contrib), 0, 2);
        $brightestKey = collect($scores)->filter(fn (array $s): bool => $s['glow'] > 0)->sortByDesc(fn (array $s): float => $this->value($s))->keys()->first();
        $notes = [];
        foreach ($top as $k) {
            foreach ($scores[$k]['notes'] ?? [] as $n) {
                if (count($notes) < 2 && ! in_array($n, $notes, true)) {
                    $notes[] = $n;
                }
            }
        }

        return [
            'level' => $score >= 0.55 ? 'strong' : ($score >= 0.3 ? 'good' : 'possible'),
            'percent' => $world === AgeWorld::Future ? (int) round($score * 100) : null,
            'why' => [
                'areas' => array_map(fn (string $k): array => ['key' => $k, 'name' => $areas[$k]['name'] ?? $k, 'icon' => $areas[$k]['icon'] ?? ''], $top),
                'brightest' => $brightestKey !== null && in_array($brightestKey, $top, true) ? ($areas[(string) $brightestKey]['name'] ?? null) : null,
                'notes' => $notes,
            ],
        ];
    }

    /**
     * @param  array<string, array{name: string, icon: string}>  $areas
     * @param  list<int>  $saved
     * @param  ?array<string, mixed>  $match
     * @return array<string, mixed>
     */
    private function card(Career $c, string $lang, array $areas, array $saved, ?array $match): array
    {
        $weights = $c->areaWeights();
        arsort($weights);
        $main = (string) array_key_first($weights);

        return [
            'slug' => $c->slug, 'name' => $c->label($lang), 'about' => $this->pick($c->about, $lang),
            'icon' => $c->helper_icon ?? ($areas[$main]['icon'] ?? '✨'), 'area' => $main !== '' ? $main : null,
            'demand' => $c->demand, 'nqf' => $c->nqf_min === null ? null : ['min' => $c->nqf_min, 'max' => $c->nqf_max],
            'saved' => in_array($c->id, $saved, true), 'match' => $match,
        ];
    }

    /** @return array<string, array{name: string, icon: string}> */
    private function areas(string $lang): array
    {
        $out = [];
        foreach (DB::table('strength_areas')->orderBy('sort')->get(['key', 'name', 'icon']) as $a) {
            $name = (array) json_decode((string) $a->name, true);
            $out[(string) $a->key] = ['name' => (string) ($name[$lang] ?? $name['en'] ?? $a->key), 'icon' => (string) $a->icon];
        }

        return $out;
    }

    /** @return list<int> */
    private function savedIds(LearnerProfile $learner): array
    {
        /** @var Collection<int, int> $ids */
        $ids = DB::table('saved_careers')->where('learner_profile_id', $learner->id)->orderByDesc('created_at')->pluck('career_id')->map(fn ($v): int => (int) $v);

        return $ids->values()->all();
    }

    /** @param  ?array<string, mixed>  $v */
    private function pick(?array $v, string $lang): string
    {
        return (string) ($v[$lang] ?? $v['en'] ?? '');
    }
}
