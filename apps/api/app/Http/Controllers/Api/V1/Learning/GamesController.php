<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Games\EarlyGames;
use App\Domain\Learners\LearnerSession;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Early learning games (Sprint 11A): levels and recorded rounds, for the learner's own session. */
final class GamesController extends Controller
{
    public function index(LearnerProfile $learner, EarlyGames $games): JsonResponse
    {
        Gate::authorize('view', $learner);

        return response()->json(['data' => ['games' => $games->levels($learner), 'world' => $learner->world()->value]]);
    }

    public function play(Request $request, LearnerProfile $learner, string $game, EarlyGames $games): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        abort_unless(LearnerSession::isLearner($request->user(), $learner), 403, 'Games are played in the child’s own session.');
        $data = $request->validate([
            'level' => ['required', 'integer', 'min:1', 'max:5'],
            'correct' => ['required', 'integer', 'min:0', 'max:10'],
            'total' => ['required', 'integer', 'min:1', 'max:10'],
            'seconds' => ['required', 'integer', 'min:0', 'max:3600'],
            'language' => ['sometimes', Rule::in(['en', 'zu'])],
        ]);

        return response()->json(['data' => $games->play($learner, $game, (int) $data['level'], (int) $data['correct'], (int) $data['total'], (int) $data['seconds'], (string) ($data['language'] ?? 'en'))], 201);
    }
}
