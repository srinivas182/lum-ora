<?php

declare(strict_types=1);

namespace App\Domain\Learners;

use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * "Is the learner themselves doing this?" — a teen on their own login, or a
 * child's session (app token or website child mode), never the parent's own
 * scope. Used for the learner's own choices: saving careers (8C) and building
 * in the Workbench (9A).
 */
final class LearnerSession
{
    public static function isLearner(?User $user, LearnerProfile $learner): bool
    {
        if ($user === null || ! Gate::forUser($user)->allows('personalise', $learner)) {
            return false;
        }

        return $learner->user_id === $user->id || ($user->canUseAbility('learner:'.$learner->uuid) && ! $user->canUseAbility('guardian'));
    }
}
