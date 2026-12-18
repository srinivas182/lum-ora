<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Access\Role;
use App\Models\LearnerProfile;
use App\Models\User;

/**
 * Who may see and manage a learner profile.
 *
 * - The guardian manages their own children, but only with a "guardian"
 *   token or a portal session — never from a child session on a shared device.
 * - A child session ("learner:{uuid}") may only view that one child.
 * - A teen with their own login may view their own profile.
 * - HQ admins and support may view (every support lookup is audited).
 */
final class LearnerProfilePolicy
{
    public function view(User $user, LearnerProfile $learner): bool
    {
        if ($learner->guardian_user_id === $user->id) {
            return $user->canUseAbility('guardian') || $user->canUseAbility('learner:'.$learner->uuid);
        }

        if ($learner->user_id !== null && $learner->user_id === $user->id) {
            return true;
        }

        return $user->hasAnyRole([Role::HqAdmin->value, Role::Support->value]);
    }

    /**
     * Personal things the learner may change themselves (their avatar): the
     * parent, the child's own session on the family device, or a teen with
     * their own login. Not HQ.
     */
    public function personalise(User $user, LearnerProfile $learner): bool
    {
        if ($learner->guardian_user_id === $user->id) {
            return $user->canUseAbility('guardian') || $user->canUseAbility('learner:'.$learner->uuid);
        }

        return $learner->user_id !== null && $learner->user_id === $user->id;
    }

    public function manage(User $user, LearnerProfile $learner): bool
    {
        return $learner->guardian_user_id === $user->id
            && $user->hasRole(Role::Parent->value)
            && $user->canUseAbility('guardian');
    }
}
