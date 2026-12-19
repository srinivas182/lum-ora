<?php

declare(strict_types=1);

namespace App\Domain\Onboarding;

use App\Domain\Curriculum\LearnerSubjects;
use App\Domain\Placement\PlacementEngine;
use App\Domain\Plan\PlanGenerator;
use App\Models\DiscoveryActivity;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Subject;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Stepped onboarding for every age (spec §5.1), the same on web and app.
 *
 * Steps: grade → languages → subjects (Grades 10–12) → avatar → goals →
 * placement (not for ages 1–3) → done. Progress is saved per step so it can
 * be resumed on any device. A parent can do the first steps and hand over.
 */
final class OnboardingService
{
    public const REQUIRED = ['grade', 'languages', 'subjects'];

    public function __construct(private readonly LearnerSubjects $subjects, private readonly PlacementEngine $placement, private readonly PlanGenerator $plans) {}

    /** Ages 1–3 (before school): the parent answers, no placement. */
    public function isEarly(LearnerProfile $learner): bool
    {
        $grade = $learner->grade_id !== null ? Grade::query()->find($learner->grade_id) : null;

        return $grade !== null ? str_starts_with($grade->code, 'EY') : $learner->age() < 4;
    }

    /** @return list<string> */
    public function steps(LearnerProfile $learner): array
    {
        $grade = $learner->grade_id !== null ? Grade::query()->find($learner->grade_id) : null;
        $steps = ['grade', 'languages'];
        if ($grade !== null && $this->subjects->options($grade) !== [] && isset($this->subjects->options($grade)['elective'])) {
            $steps[] = 'subjects';
        }
        $steps[] = 'avatar';
        $steps[] = 'goals';
        if ($this->starterActivity($learner) !== null) {
            $steps[] = 'discover'; // Sprint 8A: a short discovery step starts the Strength Map
        }
        if (! $this->isEarly($learner)) {
            $steps[] = 'placement';
        }

        return $steps;
    }

    /** @return array<string, mixed> */
    public function state(LearnerProfile $learner, bool $byParent): array
    {
        $grade = $learner->grade_id !== null ? Grade::query()->find($learner->grade_id) : null;
        $options = $grade !== null ? $this->subjects->options($grade) : [];
        $early = $this->isEarly($learner);
        $world = $learner->world()->value;
        $set = Goals::setFor($world, $early);
        $saved = $learner->onboarding ?? [];
        $row = fn (Subject $s): array => ['code' => $s->code, 'name' => $s->name, 'language' => $s->language, 'about' => SubjectGuide::about($s->code)];

        return [
            'mode' => $early ? 'parent' : 'child',
            'by_parent' => $byParent,
            'world' => $world,
            'age' => $learner->age(),
            'steps' => $this->steps($learner),
            'done' => array_values((array) ($saved['done'] ?? [])),
            'onboarded' => $learner->onboarded_at !== null,
            'discover' => ($a = $this->starterActivity($learner)) === null ? null : ['activity' => $a->uuid, 'title' => $a->text('title', $learner->home_language === 'zu' ? 'zu' : 'en')],
            'grade' => $grade?->only(['code', 'name']),
            'typical_grade' => $this->typicalGrade($learner)?->only(['code', 'name']),
            'grades' => Grade::query()->orderBy('sort')->get(['code', 'name', 'typical_age'])->map(fn (Grade $g): array => $g->only(['code', 'name', 'typical_age'])),
            'languages' => [
                'all' => collect(CurriculumSeeder::LANGUAGES)->map(fn (string $n, string $c): array => ['code' => $c, 'name' => $n])->values(),
                'home' => $learner->home_language,
                'additional' => $saved['additional_language'] ?? null,
                'needs_additional' => isset($options['additional_language']),
                'school_subjects' => $grade !== null && ! $early,
            ],
            'subjects' => [
                'maths' => ($options['maths'] ?? collect())->sortBy(fn (Subject $s): int|false => array_search($s->code, ['MATH', 'MATH_LIT', 'TECH_MATH'], true))->map($row)->values(),
                'electives' => ($options['elective'] ?? collect())->map($row)->values(),
                'electives_count' => LearnerSubjects::ELECTIVES,
                'chosen' => $this->subjects->current($learner)->pluck('code'),
            ],
            'goals' => [
                'set' => $set,
                'max' => Goals::SETS[$set]['max'],
                'options' => collect(Goals::SETS[$set]['options'])->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])->values(),
                'chosen' => DB::table('learner_goals')->where('learner_profile_id', $learner->id)->pluck('goal_key'),
                'aim' => DB::table('learner_goals')->where('learner_profile_id', $learner->id)->where('goal_key', 'aim')->value('text'),
            ],
            'placement' => $early || $grade === null ? [] : $this->placement->overview($learner),
        ];
    }

    /**
     * Saves one step.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(LearnerProfile $learner, string $step, array $data, User $by, bool $byParent): void
    {
        abort_unless(in_array($step, ['grade', 'languages', 'subjects', 'avatar', 'goals', 'discover', 'placement'], true), 404);

        match ($step) {
            'grade' => $this->saveGrade($learner, $data, $byParent),
            'languages' => $this->saveLanguages($learner, $data, $by, $byParent),
            'subjects' => $this->saveSubjects($learner, $data, $by, $byParent),
            'goals' => $this->saveGoals($learner, $data),
            default => null, // avatar is saved by the avatar API; placement by the placement API (or deferred)
        };

        $state = $learner->refresh()->onboarding ?? [];
        $done = array_values(array_unique([...(array) ($state['done'] ?? []), $step]));
        if ($step === 'grade') {
            // A new grade means choosing languages and subjects again.
            $done = array_values(array_diff($done, ['languages', 'subjects', 'placement']));
        }
        if ($step === 'placement' && ($data['deferred'] ?? false)) {
            $state['placement_deferred'] = true;
        }
        $learner->update(['onboarding' => ['done' => $done] + $state]);
    }

    /** Sprint 8A: the starter discovery activity for the learner's world (built-in first, never puzzles). */
    public function starterActivity(LearnerProfile $learner): ?DiscoveryActivity
    {
        return DiscoveryActivity::query()->where('world', $learner->world()->value)->where('status', 'published')->where('kind', '!=', 'ability')
            ->orderByRaw("case source when 'builtin' then 0 else 1 end")->orderBy('id')->first();
    }

    /** Finishes onboarding once the required steps are done. */
    public function finish(LearnerProfile $learner, User $by): void
    {
        $done = (array) (($learner->onboarding ?? [])['done'] ?? []);
        $missing = array_values(array_intersect(self::REQUIRED, array_diff($this->steps($learner), $done)));
        if ($missing !== []) {
            throw ValidationException::withMessages(['steps' => 'Finish these first: '.implode(', ', $missing).'.']);
        }
        if ($learner->onboarded_at === null) {
            $learner->update(['onboarded_at' => now()]);
            $this->plans->generate($learner, 'onboarding');
            activity('learning')->performedOn($learner)->causedBy($by)->event('onboarded')->log('Onboarding finished');
        }
    }

    public function typicalGrade(LearnerProfile $learner): ?Grade
    {
        return Grade::query()->orderByRaw('ABS(typical_age - ?)', [$learner->age()])->orderBy('sort')->first();
    }

    /** @param  array<string, mixed>  $data */
    private function saveGrade(LearnerProfile $learner, array $data, bool $byParent): void
    {
        validator($data, ['grade_code' => ['required', 'exists:grades,code'], 'confirm' => ['sometimes', 'boolean']])->validate();
        $grade = Grade::query()->where('code', $data['grade_code'])->firstOrFail();
        $gap = abs($grade->typical_age - $learner->age());
        // Grade sanity check (§5.1): more than a year from the usual grade needs a parent's yes. Never blocks a parent.
        if ($gap > 1 && ! (($data['confirm'] ?? false) && $byParent)) {
            throw ValidationException::withMessages(['grade_code' => $byParent
                ? "{$grade->name} is usually for {$grade->typical_age}-year-olds. Is that right?"
                : "{$grade->name} is usually for {$grade->typical_age}-year-olds. Ask a grown-up to check this step."]);
        }
        $learner->update(['grade_id' => $grade->id]);
    }

    /** @param  array<string, mixed>  $data */
    private function saveLanguages(LearnerProfile $learner, array $data, User $by, bool $byParent): void
    {
        $codes = array_keys(CurriculumSeeder::LANGUAGES);
        validator($data, [
            'home' => ['required', Rule::in($codes)],
            'additional' => ['nullable', Rule::in($codes), 'different:home'],
        ], ['additional.different' => 'Choose a different language from the home language.'])->validate();

        $learner->update(['home_language' => $data['home'], 'onboarding' => ['additional_language' => $data['additional'] ?? null] + ($learner->onboarding ?? [])]);
        $grade = $learner->grade_id !== null ? Grade::query()->find($learner->grade_id) : null;
        if ($grade === null || $this->isEarly($learner)) {
            return;
        }
        $options = $this->subjects->options($grade);
        if (isset($options['additional_language']) && empty($data['additional'])) {
            throw ValidationException::withMessages(['additional' => 'Choose a First Additional Language.']);
        }
        // Grades 10–12 finish their choice on the subjects step.
        if (! isset($options['elective'])) {
            $this->subjects->choose($learner, $this->languageCodes($data), $by, $byParent);
        }
    }

    /** @param  array<string, mixed>  $data */
    private function saveSubjects(LearnerProfile $learner, array $data, User $by, bool $byParent): void
    {
        validator($data, ['maths' => ['required', 'string'], 'electives' => ['required', 'array'], 'electives.*' => ['string']])->validate();
        $state = $learner->onboarding ?? [];
        if (! in_array('languages', (array) ($state['done'] ?? []), true)) {
            throw ValidationException::withMessages(['languages' => 'Choose your languages first.']);
        }
        $codes = [...$this->languageCodes(['home' => $learner->home_language, 'additional' => $state['additional_language'] ?? null]), $data['maths'], ...array_values((array) $data['electives'])];
        $this->subjects->choose($learner, array_map('strval', $codes), $by, $byParent);
    }

    /** @param  array<string, mixed>  $data */
    private function saveGoals(LearnerProfile $learner, array $data): void
    {
        $set = Goals::setFor($learner->world()->value, $this->isEarly($learner));
        $max = Goals::SETS[$set]['max'];
        validator($data, [
            'goals' => ['present', 'array', "max:{$max}"],
            'goals.*' => ['string', Rule::in(array_keys(Goals::SETS[$set]['options']))],
            'aim' => ['nullable', 'string', 'max:200'],
        ], ['goals.max' => "Pick up to {$max}."])->validate();

        DB::transaction(function () use ($learner, $data, $set): void {
            DB::table('learner_goals')->where('learner_profile_id', $learner->id)->delete();
            $rows = array_map(fn (string $k): array => ['learner_profile_id' => $learner->id, 'goal_key' => $k, 'text' => null, 'created_at' => now(), 'updated_at' => now()], array_values(array_unique($data['goals'])));
            // "What I'm aiming for after school" (ages 14–18, optional).
            if ($set === 'future' && ! empty($data['aim'])) {
                $rows[] = ['learner_profile_id' => $learner->id, 'goal_key' => 'aim', 'text' => trim((string) $data['aim']), 'created_at' => now(), 'updated_at' => now()];
            }
            DB::table('learner_goals')->insert($rows);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>
     */
    private function languageCodes(array $data): array
    {
        $codes = [];
        if (! empty($data['home'])) {
            $codes[] = strtoupper((string) $data['home']).'_HL';
        }
        if (! empty($data['additional'])) {
            $codes[] = strtoupper((string) $data['additional']).'_FAL';
        }

        return $codes;
    }
}
