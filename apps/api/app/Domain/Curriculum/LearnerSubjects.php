<?php

declare(strict_types=1);

namespace App\Domain\Curriculum;

use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The subjects a learner takes in their grade (Sprint 3, S3-1 and S3-2).
 *
 * - Fixed subjects come with the grade.
 * - Everyone picks one Home Language, and from Grade 1 one First Additional
 *   Language in a different language.
 * - Grades 10–12 also pick Mathematics, Mathematical Literacy or Technical
 *   Mathematics, and three electives. Changing them later needs the parent.
 */
final class LearnerSubjects
{
    public const ELECTIVES = 3;

    /**
     * The grade's subjects grouped by how they are chosen.
     *
     * @return array<string, Collection<int, Subject>>
     */
    public function options(Grade $grade): array
    {
        return $grade->subjects()->where('is_active', true)->orderBy('sort')->orderBy('name')->get()
            ->groupBy(fn (Subject $s): string => (string) $s->pivot?->getAttribute('selection'))
            ->all();
    }

    /** @return Collection<int, Subject> the learner's subjects in their current grade */
    public function current(LearnerProfile $learner): Collection
    {
        if ($learner->grade_id === null) {
            return new Collection;
        }
        $chosen = Subject::query()->whereIn('id', DB::table('learner_subjects')->where('learner_profile_id', $learner->id)->where('grade_id', $learner->grade_id)->select('subject_id'))->orderBy('sort')->orderBy('name')->get();
        if ($chosen->isNotEmpty()) {
            return $chosen;
        }

        // Not chosen yet: the fixed subjects only.
        return Grade::query()->findOrFail($learner->grade_id)->subjects()->wherePivot('selection', 'fixed')->where('is_active', true)->orderBy('sort')->orderBy('name')->get();
    }

    public function hasChosen(LearnerProfile $learner): bool
    {
        return $learner->grade_id !== null && DB::table('learner_subjects')->where('learner_profile_id', $learner->id)->where('grade_id', $learner->grade_id)->exists();
    }

    /**
     * Saves the learner's choice for their current grade.
     *
     * @param  list<string>  $codes  subject codes (choosable ones; fixed subjects are added automatically)
     * @return Collection<int, Subject>
     */
    public function choose(LearnerProfile $learner, array $codes, User $by, bool $byParent): Collection
    {
        $grade = $learner->grade_id !== null ? Grade::query()->findOrFail($learner->grade_id) : throw ValidationException::withMessages(['grade' => 'Choose a grade first.']);
        $options = $this->options($grade);
        $pick = fn (string $selection): Collection => ($options[$selection] ?? new Collection)->filter(fn (Subject $s): bool => in_array($s->code, $codes, true))->values();

        $errors = [];
        $hl = $pick('home_language');
        $fal = $pick('additional_language');
        $maths = $pick('maths');
        $electives = $pick('elective');

        if (isset($options['home_language']) && $hl->count() !== 1) {
            $errors['home_language'] = 'Choose one Home Language.';
        }
        if (isset($options['additional_language'])) {
            if ($fal->count() !== 1) {
                $errors['additional_language'] = 'Choose one First Additional Language.';
            } elseif ($hl->first()?->language === $fal->first()?->language) {
                $errors['additional_language'] = 'The First Additional Language must be a different language from the Home Language.';
            }
        }
        if (isset($options['maths']) && $maths->count() !== 1) {
            $errors['maths'] = 'Choose Mathematics, Mathematical Literacy or Technical Mathematics.';
        }
        if (isset($options['elective']) && $electives->count() !== self::ELECTIVES) {
            $errors['electives'] = 'Choose three electives.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $isFet = isset($options['elective']);
        if ($isFet && ! $byParent && $this->hasChosen($learner)) {
            throw ValidationException::withMessages(['electives' => 'Ask a parent to change your subjects.']);
        }

        $subjects = ($options['fixed'] ?? new Collection)->concat($hl)->concat($fal)->concat($maths)->concat($electives)->values();
        DB::transaction(function () use ($learner, $grade, $subjects, $by, $byParent): void {
            DB::table('learner_subjects')->where('learner_profile_id', $learner->id)->where('grade_id', $grade->id)->delete();
            DB::table('learner_subjects')->insert($subjects->map(fn (Subject $s): array => [
                'learner_profile_id' => $learner->id,
                'subject_id' => $s->id,
                'grade_id' => $grade->id,
                'approved_by_user_id' => $byParent ? $by->id : null,
                'chosen_at' => now(),
            ])->all());
        });

        activity('learning')->performedOn($learner)->causedBy($by)->withProperties(['grade' => $grade->code, 'subjects' => $subjects->pluck('code')->all()])
            ->event('subjects_chosen')->log('Subjects chosen');

        return $this->current($learner);
    }
}
