<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Family;

use App\Domain\Learners\TeenLoginService;
use App\Http\Controllers\Controller;
use App\Http\Resources\LearnerResource;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;

/** A parent gives (or removes) their 13+ child's own login. */
final class OwnLoginController extends Controller
{
    public function __construct(private readonly TeenLoginService $teens) {}

    public function store(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);
        $data = $request->validate(['destination' => ['required', 'string', 'max:191']]);

        $challenge = $this->teens->start($learner, $this->user($request), $data['destination'], $request->ip());

        return response()->json([
            'challenge_id' => $challenge->id,
            'channel' => $challenge->channel->value,
            'destination_masked' => $challenge->destination_masked,
            'code_length' => 6,
        ], 201);
    }

    public function confirm(Request $request, LearnerProfile $learner): LearnerResource
    {
        Gate::authorize('manage', $learner);
        $data = $request->validate([
            'challenge_id' => ['required', 'uuid'],
            'code' => ['required', 'string', 'max:12'],
            'password' => ['nullable', 'string', Password::defaults()],
        ]);

        $this->teens->confirm($learner, $this->user($request), $data['challenge_id'], $data['code'], $data['password'] ?? null);

        return new LearnerResource($learner->refresh()->load('grade'));
    }

    public function destroy(Request $request, LearnerProfile $learner): LearnerResource
    {
        Gate::authorize('manage', $learner);
        $this->teens->revoke($learner, $this->user($request));

        return new LearnerResource($learner->refresh()->load('grade'));
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
