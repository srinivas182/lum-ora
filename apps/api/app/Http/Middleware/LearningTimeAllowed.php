<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Family\LearningTime;
use App\Models\LearnerProfile;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stops new learning (coaching, checks, tests, Lum AI) once a child's bedtime
 * or daily limit is reached (Sprint 6D). A parent's own session is not
 * limited; reading progress and settings never is.
 */
final class LearningTimeAllowed
{
    public function __construct(private readonly LearningTime $time) {}

    public function handle(Request $request, Closure $next): Response
    {
        $learner = $request->route('learner');
        $user = $request->user();
        // A parent's own session (not a child learning on this browser or a child's app session).
        $parentSession = $user !== null && $learner instanceof LearnerProfile && $learner->guardian_user_id === $user->id && $user->canUseAbility('guardian') && User::webChildMode() === null;
        if ($learner instanceof LearnerProfile && ! $parentSession) {
            $status = $this->time->status($learner);
            if ($status['resting']) {
                return response()->json(['message' => $status['message'], 'reason' => 'rest', 'rest' => $status], 423);
            }
        }

        return $next($request);
    }
}
