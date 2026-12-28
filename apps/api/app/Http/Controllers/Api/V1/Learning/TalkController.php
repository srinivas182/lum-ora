<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Learners\LearnerSession;
use App\Domain\Talks\CareerTalks;
use App\Http\Controllers\Controller;
use App\Models\CareerTalk;
use App\Models\LearnerProfile;
use App\Models\TalkRegistration;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Career Talks for learners and parents (Sprint 22A): list, register, join (watch only), questions, recordings. */
final class TalkController extends Controller
{
    public function __construct(private readonly CareerTalks $talks) {}

    public function index(LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);

        return response()->json(['data' => $this->talks->forLearner($learner)]);
    }

    public function register(Request $request, LearnerProfile $learner, CareerTalk $talk): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $user = $this->user($request);
        $reg = $this->talks->register($learner, $talk, $user, LearnerSession::isLearner($user, $learner));

        return response()->json(['data' => $this->talks->view($talk, $reg)]);
    }

    public function unregister(LearnerProfile $learner, CareerTalk $talk): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $this->talks->unregister($learner, $talk);

        return response()->json(['data' => $this->talks->view($talk, TalkRegistration::query()->where('career_talk_id', $talk->id)->where('learner_profile_id', $learner->id)->first())]);
    }

    public function join(LearnerProfile $learner, CareerTalk $talk): JsonResponse
    {
        Gate::authorize('view', $learner);
        abort_unless($this->talks->eligible($learner, $talk), 404);

        return response()->json(['data' => $this->talks->joinLearner($learner, $talk) + ['questions' => $this->talks->questions($talk, 'viewer', $learner->id)]]);
    }

    public function questions(LearnerProfile $learner, CareerTalk $talk): JsonResponse
    {
        Gate::authorize('view', $learner);
        abort_unless($this->talks->eligible($learner, $talk), 404);

        return response()->json(['data' => $this->talks->questions($talk, 'viewer', $learner->id)]);
    }

    public function ask(Request $request, LearnerProfile $learner, CareerTalk $talk): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $data = $request->validate(['text' => ['required', 'string', 'max:300']]);
        $this->talks->ask($learner, $talk, $data['text']);

        return response()->json(['data' => $this->talks->questions($talk, 'viewer', $learner->id)], 201);
    }

    public function recording(LearnerProfile $learner, CareerTalk $talk): JsonResponse
    {
        Gate::authorize('view', $learner);
        abort_unless($this->talks->eligible($learner, $talk), 404);
        $url = $this->talks->recordingUrl($talk) ?? throw ValidationException::withMessages(['talk' => 'The recording isn’t ready yet.']);

        return response()->json(['data' => ['url' => $url]]);
    }

    private function user(Request $request): User
    {
        $u = $request->user();
        abort_unless($u instanceof User, 401);

        return $u;
    }
}
