<?php

declare(strict_types=1);

namespace App\Domain\Universities;

use App\Models\Institution;
use App\Models\LearnerProfile;
use App\Models\Programme;
use App\Models\Subject;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "My APS" (Sprint 14A, S14-1 to S14-3): the learner's marks, their APS at
 * every university (now and aiming for), and verified programmes grouped
 * into meets, close and not yet, each with what is missing.
 */
final class MyAps
{
    public function __construct(private readonly UniversityData $universities) {}

    /** @return list<array{code: string, name: string}> subjects a learner can add marks for (NSC subjects) */
    public function subjectChoices(): array
    {
        return Subject::query()->where('code', 'not like', 'ELDA_%')->whereNotIn('code', ['EMS', 'NAT_SCI', 'SOC_SCI', 'TECH', 'CREATIVE_ARTS', 'LIFE_SKILLS', 'NST'])->get(['code', 'name'])
            ->sortBy('name')->values()->map(fn (Subject $s): array => ['code' => $s->code, 'name' => $s->name])->all();
    }

    /**
     * @param  list<array{subject: string, current?: int|null, target?: int|null}>  $rows
     */
    public function saveMarks(LearnerProfile $learner, array $rows): void
    {
        if (count($rows) > 10) {
            throw ValidationException::withMessages(['marks' => 'Enter up to 10 subjects.']);
        }
        $ids = Subject::query()->whereIn('code', array_column($rows, 'subject'))->pluck('id', 'code');
        DB::transaction(function () use ($learner, $rows, $ids): void {
            DB::table('learner_marks')->where('learner_profile_id', $learner->id)->delete();
            foreach ($rows as $r) {
                if (! isset($ids[$r['subject']]) || (($r['current'] ?? null) === null && ($r['target'] ?? null) === null)) {
                    continue;
                }
                DB::table('learner_marks')->insertOrIgnore(['learner_profile_id' => $learner->id, 'subject_id' => $ids[$r['subject']], 'current' => $r['current'] ?? null, 'target' => $r['target'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        activity('learning')->performedOn($learner)->withProperties(['subjects' => count($rows)])->event('marks_saved')->log('APS marks saved');
    }

    /**
     * The learner's marks, or the subjects they take when none are saved yet.
     *
     * @return list<array{subject: string, name: string, current: int|null, target: int|null, level: int|null, target_level: int|null}>
     */
    private function marks(LearnerProfile $learner): array
    {
        $out = [];
        foreach (DB::table('learner_marks')->join('subjects', 'subjects.id', '=', 'learner_marks.subject_id')->where('learner_profile_id', $learner->id)->get(['subjects.code', 'subjects.name', 'current', 'target']) as $r) {
            $current = is_numeric($r->current) ? (int) $r->current : null;
            $target = is_numeric($r->target) ? (int) $r->target : null;
            $out[] = ['subject' => (string) $r->code, 'name' => (string) $r->name, 'current' => $current, 'target' => $target,
                'level' => $current === null ? null : Aps::level($current), 'target_level' => $target === null ? null : Aps::level($target)];
        }
        if ($out === []) {
            foreach (DB::table('learner_subjects')->join('subjects', 'subjects.id', '=', 'learner_subjects.subject_id')->where('learner_profile_id', $learner->id)->where('learner_subjects.grade_id', $learner->grade_id)->get(['subjects.code', 'subjects.name']) as $s) {
                $out[] = ['subject' => (string) $s->code, 'name' => (string) $s->name, 'current' => null, 'target' => null, 'level' => null, 'target_level' => null];
            }
        }
        usort($out, fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $out;
    }

    /** @return array<string, mixed> */
    public function report(LearnerProfile $learner): array
    {
        $marks = $this->marks($learner);
        $now = [];
        $aim = [];
        foreach ($marks as $m) {
            if ($m['current'] !== null) {
                $now[$m['subject']] = $m['current'];
            }
            $best = $m['target'] ?? $m['current'];
            if ($best !== null) {
                $aim[$m['subject']] = $best;
            }
        }
        $hasTarget = collect($marks)->contains(fn (array $m): bool => $m['target'] !== null);

        $institutions = Institution::query()->where('active', true)->get()->sortBy('name')->values();
        $scores = [];
        $unis = [];
        foreach ($institutions as $i) {
            $rules = $i->aps_rules ?? UniversityData::DEFAULT_APS_RULES;
            $scores[$i->id] = ['now' => Aps::score($now, $rules), 'aim' => Aps::score($aim, $rules)];
            $unis[] = ['slug' => $i->slug, 'name' => $i->name, 'short_name' => $i->short_name, 'province' => $i->province, 'scale' => $rules['scale'] ?? 'levels', 'subjects' => (int) ($rules['subjects'] ?? 6),
                'life_orientation' => $rules['life_orientation'] ?? 'exclude', 'notes' => $rules['notes'] ?? null, 'rules_checked' => $i->aps_rules_verified_at?->toDateString(),
                'aps' => $now === [] ? null : $scores[$i->id]['now']['aps'], 'aps_target' => $hasTarget ? $scores[$i->id]['aim']['aps'] : null, 'complete' => $scores[$i->id]['now']['complete']];
        }

        $programmes = [];
        if ($now !== [] || $aim !== []) {
            foreach (Programme::query()->with(['institution', 'requiredSubjects'])->where('status', 'published')->whereNotNull('verified_at')->limit(2000)->get() as $p) {
                if (! isset($scores[$p->institution_id])) {
                    continue;
                }
                $view = $this->universities->view($p);
                $view['now'] = Aps::check($now, $scores[$p->institution_id]['now']['aps'], $p->min_aps, $p->aps_maths_lit, $view['requirements']) + ['aps' => $scores[$p->institution_id]['now']['aps']];
                $view['target'] = $hasTarget ? Aps::check($aim, $scores[$p->institution_id]['aim']['aps'], $p->min_aps, $p->aps_maths_lit, $view['requirements']) + ['aps' => $scores[$p->institution_id]['aim']['aps']] : null;
                $programmes[] = $view;
            }
        }
        $rank = ['meets' => 0, 'close' => 1, 'not_yet' => 2];
        usort($programmes, fn (array $a, array $b): int => [$rank[$a['now']['status']], $a['institution']['name'], $a['name']] <=> [$rank[$b['now']['status']], $b['institution']['name'], $b['name']]);

        return ['marks' => $marks, 'has_target' => $hasTarget, 'universities' => $unis, 'programmes' => $programmes, 'subjects' => $this->subjectChoices()];
    }
}
