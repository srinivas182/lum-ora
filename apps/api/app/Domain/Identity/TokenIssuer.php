<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Domain\Access\Role;
use App\Models\LearnerProfile;
use App\Models\User;

/**
 * Issues Sanctum tokens for the learner app.
 *
 * Abilities:
 * - "guardian": a parent's full scope.
 * - "learner:{uuid}": one child's world, opened on a parent's device.
 * - "learner-self": a teen's own login.
 *
 * Tokens unused for 30 days are pruned (see routes/console.php).
 */
final class TokenIssuer
{
    public const UNUSED_DAYS = 30;

    public function forAccount(User $user, string $deviceName): string
    {
        $abilities = match (true) {
            $user->hasRole(Role::Parent->value) => ['guardian'],
            $user->hasRole(Role::Learner->value) => ['learner-self'],
            $user->hasRole(Role::Teacher->value) => ['teacher'], // Sprint 16B
            $user->hasRole(Role::Mentor->value) => ['teacher'], // Sprint 20A: mentors use the same portal API
            default => ['guardian'],
        };

        return $user->createToken($this->deviceName($deviceName), $abilities)->plainTextToken;
    }

    public function forChildSession(User $guardian, LearnerProfile $learner, string $deviceName): string
    {
        return $guardian->createToken($this->deviceName($deviceName).' · '.$learner->first_name, ['learner:'.$learner->uuid])->plainTextToken;
    }

    private function deviceName(string $name): string
    {
        $name = trim(strip_tags($name));

        return mb_substr($name !== '' ? $name : 'Lumora app', 0, 80);
    }
}
