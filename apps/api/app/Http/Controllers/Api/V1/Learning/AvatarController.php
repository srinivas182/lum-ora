<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Avatar\AvatarService;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** The learner's avatar: their choice, every item with how to earn it, and "grew up" news. */
final class AvatarController extends Controller
{
    public function __construct(private readonly AvatarService $avatars) {}

    public function show(LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);

        return response()->json(['data' => $this->present($learner)]);
    }

    public function update(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $request->validate(['choice' => ['required', 'array']]);
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, mixed> $choice */
        $choice = $request->input('choice');

        $this->avatars->save($learner, $choice, $user);

        return response()->json(['data' => $this->present($learner->refresh())]);
    }

    /** The learner has seen "Your avatar grew up too". */
    public function seen(LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $this->avatars->seen($learner);

        return response()->json(['data' => $this->present($learner->refresh())]);
    }

    /** @return array<string, mixed> */
    private function present(LearnerProfile $learner): array
    {
        return [
            'choice' => $this->avatars->choice($learner),
            'is_set' => $learner->avatar !== null,
            'world' => $learner->world()->value,
            'grew_up' => $this->avatars->grewUp($learner),
            'items' => $this->avatars->catalogueFor($learner),
        ];
    }
}
