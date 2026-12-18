<?php

declare(strict_types=1);

namespace App\Domain\Curriculum;

use App\Models\LearnerProfile;
use App\Models\Topic;
use Illuminate\Support\Facades\DB;

/**
 * What a learner may open (S3-1): topics in their own grade and subjects, or
 * an earlier grade's topic that their plan added as catch-up (Sprint 3D).
 */
final class CurriculumAccess
{
    public function __construct(private readonly LearnerSubjects $subjects) {}

    public function canRead(LearnerProfile $learner, Topic $topic): bool
    {
        if ($topic->grade_id === $learner->grade_id && $this->subjects->current($learner)->contains('id', $topic->subject_id)) {
            return true;
        }

        return DB::getSchemaBuilder()->hasTable('plan_items')
            && DB::table('plan_items')->join('learner_plans', 'learner_plans.id', '=', 'plan_items.learner_plan_id')
                ->where('learner_plans.learner_profile_id', $learner->id)->where('learner_plans.status', 'active')
                ->where('plan_items.topic_id', $topic->id)->exists();
    }
}
