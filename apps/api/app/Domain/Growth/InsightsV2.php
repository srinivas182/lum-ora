<?php

declare(strict_types=1);

namespace App\Domain\Growth;

use App\Models\Campaign;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Insights v2 (Sprint 24B, S24-7): funnel, weekly cohorts, breakdowns,
 * paid children (family plans included), family plans and referrals over a
 * date range. Counts only; exports show groups below 5 as "fewer than 5".
 */
final class InsightsV2
{
    public const RANGES = ['7' => 7, '30' => 30, '90' => 90];

    /** @return array{0: Carbon, 1: Carbon} */
    public static function range(?string $preset, ?string $from = null, ?string $to = null): array
    {
        $zone = 'Africa/Johannesburg';
        if ($preset === 'custom' && $from !== null && $to !== null && strtotime($from) !== false && strtotime($to) !== false) {
            $a = Carbon::parse($from, $zone)->startOfDay();
            $b = Carbon::parse($to, $zone)->endOfDay();
            if ($a->lte($b) && $a->diffInDays($b) <= 400) {
                return [$a->utc(), $b->utc()];
            }
        }
        $days = self::RANGES[(string) $preset] ?? 30;

        return [Carbon::now($zone)->subDays($days - 1)->startOfDay()->utc(), Carbon::now($zone)->endOfDay()->utc()];
    }

    /** @return array<string, mixed> */
    public function report(Carbon $from, Carbon $to): array
    {
        $parents = DB::table('users')->join('model_has_roles', 'model_has_roles.model_id', '=', 'users.id')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'parent')->where('model_has_roles.model_type', 'App\\Models\\User')->whereBetween('users.created_at', [$from, $to])->pluck('users.id')->map(fn ($v): int => (int) $v)->all();

        return [
            'from' => $from->copy()->setTimezone('Africa/Johannesburg')->toDateString(),
            'to' => $to->copy()->setTimezone('Africa/Johannesburg')->toDateString(),
            'funnel' => Referrals::funnel($parents),
            'cohorts' => $this->cohorts(),
            'breakdowns' => $this->breakdowns($from, $to),
            'paid' => $this->paidChildren(),
            'family' => $this->familyPlans(),
            'referrals' => $this->referrals($from, $to),
        ];
    }

    /**
     * The share of each weekly cohort of new learners still active in weeks 1–8 after joining.
     *
     * @return list<array{week: string, size: int, weeks: list<float|null>}>
     */
    public function cohorts(): array
    {
        $start = Carbon::now('Africa/Johannesburg')->startOfWeek()->subWeeks(7)->utc();
        $sizes = DB::table('learner_profiles')->where('created_at', '>=', $start)->whereNull('deleted_at')
            ->selectRaw("to_char(date_trunc('week', created_at), 'YYYY-MM-DD') as w, count(*) as n")->groupBy('w')->pluck('n', 'w');
        $active = DB::table('learner_profiles as lp')->join('learning_days as ld', 'ld.learner_profile_id', '=', 'lp.id')
            ->where('lp.created_at', '>=', $start)->whereNull('lp.deleted_at')->whereRaw('ld.date >= lp.created_at::date')
            ->selectRaw("to_char(date_trunc('week', lp.created_at), 'YYYY-MM-DD') as w, floor((ld.date - lp.created_at::date) / 7) + 1 as k, count(distinct lp.id) as n")
            ->groupBy('w', 'k')->get();
        $out = [];
        for ($i = 0; $i < 8; $i++) {
            $week = $start->copy()->addWeeks($i)->setTimezone('Africa/Johannesburg')->startOfWeek()->toDateString();
            $size = (int) ($sizes[$week] ?? 0);
            $elapsed = (int) floor(Carbon::parse($week)->diffInDays(now()) / 7) + 1;
            $weeks = [];
            for ($k = 1; $k <= 8; $k++) {
                $n = (int) ($active->first(fn ($r): bool => $r->w === $week && (int) $r->k === $k)->n ?? 0);
                $weeks[] = $k > $elapsed || $size === 0 ? null : round($n / $size, 3);
            }
            $out[] = ['week' => $week, 'size' => $size, 'weeks' => $weeks];
        }

        return $out;
    }

    /**
     * Learners active in the range by age world, province, grade band and voice language.
     *
     * @return array<string, list<array{label: string, learners: int}>>
     */
    public function breakdowns(Carbon $from, Carbon $to): array
    {
        $active = DB::table('learning_days')->whereBetween('date', [$from->copy()->setTimezone('Africa/Johannesburg')->toDateString(), $to->copy()->setTimezone('Africa/Johannesburg')->toDateString()])->select('learner_profile_id')->distinct();
        $base = fn () => DB::table('learner_profiles as lp')->whereIn('lp.id', $active)->whereNull('lp.deleted_at');
        $rows = fn ($q): array => $q->get()->map(fn ($r): array => ['label' => (string) $r->label, 'learners' => (int) $r->n])->sortByDesc('learners')->values()->all();

        return [
            'world' => $rows($base()->selectRaw("case when date_part('year', age(lp.date_of_birth)) < 8 then 'Little Builders (1–7)' when date_part('year', age(lp.date_of_birth)) < 14 then 'Rising Builders (8–13)' else 'Future Builders (14–18)' end as label, count(*) as n")->groupBy('label')),
            'province' => $rows($base()->selectRaw("coalesce(nullif(lp.province, ''), 'Not given') as label, count(*) as n")->groupBy('label')),
            'grade' => $rows($base()->leftJoin('grades as g', 'g.id', '=', 'lp.grade_id')->selectRaw("case when g.code is null then 'No grade (pre-school)' when g.code in ('R','1','2','3') then 'Foundation (R–3)' when g.code in ('4','5','6') then 'Intermediate (4–6)' when g.code in ('7','8','9') then 'Senior (7–9)' else 'FET (10–12)' end as label, count(*) as n")->groupBy('label')),
            'voice' => $rows($base()->selectRaw("coalesce(lp.voice_language, 'screen language') as label, count(*) as n")->groupBy('label')),
        ];
    }

    /**
     * Children on a paid plan now, counted per child: their own plans plus family-plan members.
     *
     * @return array{children: int, own: int, family: int, plans: list<array{name: string, children: int}>}
     */
    public function paidChildren(): array
    {
        $live = fn ($q) => $q->whereIn('s.status', ['active', 'past_due', 'cancelled'])->where('s.source', '!=', 'hq_grant')->where(fn ($w) => $w->whereNull('s.current_period_end')->orWhere('s.current_period_end', '>', now()));
        $own = $live(DB::table('subscriptions as s')->join('plans as p', 'p.id', '=', 's.plan_id')->where('p.is_free', false)->whereNull('s.family_seats'))->select('s.learner_profile_id as l', 'p.name');
        $fam = $live(DB::table('subscriptions as s')->join('plans as p', 'p.id', '=', 's.plan_id')->join('family_plan_members as m', 'm.subscription_id', '=', 's.id')->whereNull('m.removed_at')->whereNotNull('s.family_seats'))->select('m.learner_profile_id as l', 'p.name');
        $all = $own->get()->map(fn ($r) => ['l' => (int) $r->l, 'name' => (string) $r->name, 'family' => false])
            ->concat($fam->get()->map(fn ($r) => ['l' => (int) $r->l, 'name' => (string) $r->name, 'family' => true]));
        $byChild = $all->groupBy('l');

        return [
            'children' => $byChild->count(),
            'own' => $all->where('family', false)->pluck('l')->unique()->count(),
            'family' => $all->where('family', true)->pluck('l')->unique()->count(),
            'plans' => $all->groupBy('name')->map(fn ($rows, string $name): array => ['name' => $name, 'children' => $rows->pluck('l')->unique()->count()])->values()->all(),
        ];
    }

    /** @return array{plans: int, two: int, three: int, children: int} */
    public function familyPlans(): array
    {
        $live = DB::table('subscriptions')->whereNotNull('family_seats')->whereIn('status', ['active', 'past_due', 'cancelled'])->where(fn ($w) => $w->whereNull('current_period_end')->orWhere('current_period_end', '>', now()));

        return [
            'plans' => (clone $live)->count(), 'two' => (clone $live)->where('family_seats', 2)->count(), 'three' => (clone $live)->where('family_seats', 3)->count(),
            'children' => DB::table('family_plan_members')->whereNull('removed_at')->whereIn('subscription_id', (clone $live)->select('id'))->count(),
        ];
    }

    /** @return array{joined: int, rewarded: int, void: int, campaigns: list<array<string, mixed>>, referrers: list<array{name: string, families: int, rewarded: int}>} */
    public function referrals(Carbon $from, Carbon $to): array
    {
        $q = DB::table('referrals')->whereBetween('created_at', [$from, $to]);

        return [
            'joined' => (clone $q)->count(),
            'rewarded' => (clone $q)->where('status', 'rewarded')->count(),
            'void' => (clone $q)->where('status', 'void')->count(),
            'campaigns' => Campaign::query()->orderByDesc('id')->limit(50)->get()->map(fn (Campaign $c): array => [
                'code' => $c->code, 'name' => $c->name, 'source' => $c->source,
            ] + Referrals::funnel(DB::table('referrals')->where('campaign_id', $c->id)->pluck('referred_user_id')->map(fn ($v): int => (int) $v)->all()))->all(),
            // Top referrers by count only: a first name and an initial, never contact details.
            'referrers' => DB::table('referrals as r')->join('users as u', 'u.id', '=', 'r.referrer_user_id')->whereBetween('r.created_at', [$from, $to])->where('r.status', '!=', 'void')
                ->groupBy('u.id', 'u.name')->selectRaw('u.name, count(*) as families, sum(case when r.status = \'rewarded\' then 1 else 0 end) as rewarded')->orderByDesc('families')->limit(10)->get()
                ->map(function ($r): array {
                    $parts = preg_split('/\s+/', trim((string) $r->name)) ?: [''];

                    return ['name' => $parts[0].(isset($parts[1]) ? ' '.mb_substr($parts[1], 0, 1).'.' : ''), 'families' => (int) $r->families, 'rewarded' => (int) $r->rewarded];
                })->all(),
        ];
    }

    /**
     * One table as CSV, with any count below 5 shown as "fewer than 5" (S24-7).
     *
     * @param  array<string, mixed>  $report
     */
    public function csv(array $report, string $table): string
    {
        $few = fn (mixed $v): string => is_int($v) && $v > 0 && $v < 5 ? 'fewer than 5' : (string) $v;
        $safe = fn (string $v): string => in_array(mb_substr($v, 0, 1), ['=', '+', '-', '@'], true) ? "'".$v : $v;
        $cell = fn (mixed $v): string => '"'.str_replace('"', '""', $safe($few($v))).'"';
        $rows = match ($table) {
            'funnel' => [['step', 'families'], ...array_map(fn ($k, $v) => [$k, $v], array_keys($report['funnel']), $report['funnel'])],
            'cohorts' => [['cohort week', 'learners', 'week 1', 'week 2', 'week 3', 'week 4', 'week 5', 'week 6', 'week 7', 'week 8'],
                ...array_map(fn ($c) => [$c['week'], $c['size'], ...array_map(fn ($p) => $p === null ? '' : round($p * 100).'%', $c['weeks'])], $report['cohorts'])],
            'world', 'province', 'grade', 'voice' => [['group', 'active learners'], ...array_map(fn ($r) => [$r['label'], $r['learners']], $report['breakdowns'][$table])],
            'campaigns' => [['code', 'name', 'source', 'sign-ups', 'child added', 'onboarded', 'active week 1', 'paid'],
                ...array_map(fn ($c) => [$c['code'], $c['name'], $c['source'], $c['signups'], $c['child'], $c['onboarded'], $c['active_week1'], $c['paid']], $report['referrals']['campaigns'])],
            'referrers' => [['referrer', 'families', 'rewarded'], ...array_map(fn ($r) => [$r['name'], $r['families'], $r['rewarded']], $report['referrals']['referrers'])],
            default => abort(404),
        };

        return implode("\n", array_map(fn (array $r): string => implode(',', array_map($cell, $r)), $rows))."\n";
    }
}
