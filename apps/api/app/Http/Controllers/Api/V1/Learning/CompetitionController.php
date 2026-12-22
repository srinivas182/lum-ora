<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Competitions\Competitions;
use App\Domain\Learners\AgeWorld;
use App\Domain\Learners\LearnerSession;
use App\Http\Controllers\Controller;
use App\Models\Competition;
use App\Models\CompetitionEntry;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Competitions for learners and parents (Sprint 19C): what is open, enter, withdraw, results. */
final class CompetitionController extends Controller
{
    public function __construct(private readonly Competitions $competitions) {}

    public function index(Request $request, LearnerProfile $learner): JsonResponse
    {
        $this->allowed($learner);

        return response()->json(['data' => $this->competitions->forLearner($learner, $this->lang($request, $learner))]);
    }

    public function enter(Request $request, LearnerProfile $learner, Competition $competition): JsonResponse
    {
        $this->allowed($learner);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $entry = $this->competitions->submit($learner, $competition, $user, LearnerSession::isLearner($user, $learner));

        return response()->json(['data' => $this->competitions->view($competition, $this->lang($request, $learner), $learner, $entry)]);
    }

    public function withdraw(Request $request, LearnerProfile $learner, Competition $competition): JsonResponse
    {
        $this->allowed($learner);
        $this->competitions->withdraw($learner, $competition);
        $entry = CompetitionEntry::query()->where('competition_id', $competition->id)->where('learner_profile_id', $learner->id)->first();

        return response()->json(['data' => $this->competitions->view($competition, $this->lang($request, $learner), $learner, $entry)]);
    }

    private function allowed(LearnerProfile $learner): void
    {
        Gate::authorize('view', $learner);
        abort_if($learner->world() === AgeWorld::Little, 404);
    }

    private function lang(Request $request, LearnerProfile $learner): string
    {
        return in_array($request->query('lang'), ['en', 'zu'], true) ? (string) $request->query('lang') : ($learner->home_language === 'zu' ? 'zu' : 'en');
    }
}
