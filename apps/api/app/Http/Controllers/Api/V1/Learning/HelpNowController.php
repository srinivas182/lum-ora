<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Learners\AgeWorld;
use App\Domain\Learners\LearnerSession;
use App\Domain\Lessons\HelpNow;
use App\Domain\Lessons\LessonBooking;
use App\Domain\Lessons\LessonReviews;
use App\Domain\Wallet\FamilyWallet;
use App\Http\Controllers\Controller;
use App\Models\HelpRequest;
use App\Models\LearnerProfile;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Help Now and reviews for learners and parents (Sprint 18A): ask an on-duty
 * teacher, wait up to 3 minutes, then join the room; rate a finished session.
 */
final class HelpNowController extends Controller
{
    public function __construct(private readonly HelpNow $help, private readonly LessonBooking $booking) {}

    public function show(LearnerProfile $learner, FamilyWallet $wallet): JsonResponse
    {
        $this->allowed($learner);
        $this->help->sweep();
        $open = HelpRequest::query()->where('learner_profile_id', $learner->id)->whereIn('status', ['open', 'matched'])->where('created_at', '>', now()->subHour())->latest('id')->first();

        return response()->json(['data' => ['allowed' => $this->help->allowed($learner), 'needs_parent_switch' => $learner->age() < LessonBooking::APPROVAL_AGE, 'price_cents' => $this->help->priceCents(),
            'minutes' => HelpNow::MINUTES, 'teachers_on_duty' => $this->help->available($learner), 'subjects' => $this->help->subjectsNow($learner), 'wallet_cents' => $learner->guardian !== null ? $wallet->balance($learner->guardian) : 0,
            'request' => $open !== null ? $this->help->view($open) : null]]);
    }

    public function ask(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $this->allowed($learner);
        $data = $request->validate(['subject' => ['required', 'string', 'exists:subjects,code'], 'question' => ['required', 'string', 'min:5', 'max:1000'], 'lum_summary' => ['nullable', 'string', 'max:1500']]);
        $req = $this->help->ask($learner, $this->user($request), $data['subject'], $data['question'], $data['lum_summary'] ?? null);

        return response()->json(['data' => $this->help->view($req)], 201);
    }

    public function poll(LearnerProfile $learner, HelpRequest $helpRequest): JsonResponse
    {
        $this->allowed($learner);
        abort_unless($helpRequest->learner_profile_id === $learner->id, 404);
        $this->help->sweep();

        return response()->json(['data' => $this->help->view($helpRequest->refresh())]);
    }

    public function cancel(LearnerProfile $learner, HelpRequest $helpRequest): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        abort_unless($helpRequest->learner_profile_id === $learner->id, 404);
        $this->help->cancel($helpRequest);

        return response()->json(['data' => $this->help->view($helpRequest->refresh())]);
    }

    /** The parent's switch for under-13s (grown-ups only, never the child's own session). */
    public function setting(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('manage', $learner);
        abort_if(LearnerSession::isLearner($request->user(), $learner), 403);
        $learner->forceFill(['help_now_allowed' => $request->validate(['allowed' => ['required', 'boolean']])['allowed']])->save();

        return response()->json(['data' => ['help_now_allowed' => $learner->help_now_allowed]]);
    }

    public function review(Request $request, LearnerProfile $learner, Lesson $lesson, LessonReviews $reviews): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        abort_unless($lesson->learner_profile_id === $learner->id, 404);
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:500']]);
        $reviews->submit($lesson, $learner, $this->user($request), LessonReviews::asLearner($request->user(), $learner), (int) $data['rating'], $data['comment'] ?? null);

        return response()->json(['data' => $this->booking->view($lesson->refresh())]);
    }

    private function allowed(LearnerProfile $learner): void
    {
        Gate::authorize('view', $learner);
        abort_if($learner->world() === AgeWorld::Little, 404);
    }

    private function user(Request $request): User
    {
        $u = $request->user();
        abort_unless($u instanceof User, 401);

        return $u;
    }
}
