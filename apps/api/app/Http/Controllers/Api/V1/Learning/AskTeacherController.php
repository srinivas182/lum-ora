<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Learners\AgeWorld;
use App\Domain\Learners\LearnerSession;
use App\Domain\Lessons\LessonBooking;
use App\Domain\Lessons\LessonMoney;
use App\Domain\Lessons\LessonRoom;
use App\Domain\Lessons\LumHandoff;
use App\Domain\Teachers\TeacherOnboarding;
use App\Domain\Wallet\FamilyWallet;
use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Models\LearnerProfile;
use App\Models\Lesson;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Ask a Teacher for learners and their parents (Sprint 17A): search, a
 * teacher's profile and free times, booking, the lessons list and cancelling.
 * Learners aged 8 and older; under 13 bookings wait for the parent.
 */
final class AskTeacherController extends Controller
{
    public function __construct(private readonly LessonBooking $booking, private readonly FamilyWallet $wallet) {}

    public function index(Request $request, LearnerProfile $learner): JsonResponse
    {
        $this->allowed($learner);
        $f = $request->validate(['subject' => ['nullable', 'string', 'exists:subjects,code'], 'language' => ['nullable', Rule::in(TeacherOnboarding::LANGUAGES)], 'max_rate' => ['nullable', 'integer', 'min:0'], 'q' => ['nullable', 'string', 'max:60'], 'any_grade' => ['nullable', 'boolean']]);
        $f['any_grade'] = $request->boolean('any_grade');

        return response()->json(['data' => ['teachers' => $this->booking->search($learner, $f), 'lessons' => $this->booking->forLearner($learner), 'wallet_cents' => $learner->guardian !== null ? $this->wallet->balance($learner->guardian) : 0,
            'needs_parent' => $learner->age() < LessonBooking::APPROVAL_AGE]]);
    }

    public function show(LearnerProfile $learner, TeacherProfile $teacher): JsonResponse
    {
        $this->allowed($learner);
        abort_unless($teacher->status === 'approved' && $teacher->kind === 'teacher', 404);

        return response()->json(['data' => $this->booking->card($teacher) + ['slots' => ['30' => $this->booking->slots($teacher, 30), '60' => $this->booking->slots($teacher, 60)]]]);
    }

    public function book(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $this->allowed($learner);
        $data = $request->validate(['teacher_id' => ['required', 'integer'], 'subject' => ['required', 'string'], 'starts_at' => ['required', 'date'], 'minutes' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:500'], 'lum_summary' => ['nullable', 'string', 'max:1500']]);
        $teacher = TeacherProfile::query()->where('kind', 'teacher')->findOrFail($data['teacher_id']);
        $lesson = $this->booking->book($learner, $this->user($request), LearnerSession::isLearner($request->user(), $learner), $teacher, $data['subject'], $data['starts_at'], (int) $data['minutes'], $data['note'] ?? null, $data['lum_summary'] ?? null);

        return response()->json(['data' => $this->booking->view($lesson)], 201);
    }

    public function cancel(Request $request, LearnerProfile $learner, Lesson $lesson): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        abort_unless($lesson->learner_profile_id === $learner->id, 404);
        $this->booking->cancel($lesson, $this->user($request), 'learner', $request->validate(['reason' => ['nullable', 'string', 'max:300']])['reason'] ?? null);

        return response()->json(['data' => $this->booking->view($lesson->refresh())]);
    }

    /** Sprint 17B: question a finished lesson within 48 hours. */
    public function dispute(Request $request, LearnerProfile $learner, Lesson $lesson, LessonMoney $money): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        abort_unless($lesson->learner_profile_id === $learner->id, 404);
        $money->dispute($lesson, $this->user($request), (string) $request->validate(['reason' => ['required', 'string', 'min:10', 'max:1000']])['reason']);

        return response()->json(['data' => $this->booking->view($lesson->refresh())]);
    }

    /** Sprint 17C: join the live room. Only the learner, in their own session, joins as the learner. */
    public function join(Request $request, LearnerProfile $learner, Lesson $lesson, LessonRoom $room): JsonResponse
    {
        $this->allowed($learner);
        abort_unless($lesson->learner_profile_id === $learner->id, 404);
        abort_unless(LearnerSession::isLearner($request->user(), $learner), 403, 'The learner joins the lesson from their own Lumora.');

        return response()->json(['data' => $room->join($lesson, 'learner', $learner->first_name)]);
    }

    /** Sprint 17C: a short-lived link to watch the lesson recording (learner and parent). */
    public function recording(LearnerProfile $learner, Lesson $lesson, LessonRoom $room): JsonResponse
    {
        Gate::authorize('view', $learner);
        abort_unless($lesson->learner_profile_id === $learner->id, 404);
        $url = $room->recordingUrl($lesson);
        abort_if($url === null, 404, 'There is no recording for this lesson yet.');
        activity('lessons')->causedBy(request()->user())->performedOn($lesson)->event('recording_viewed')->log('Lesson recording viewed');

        return response()->json(['data' => ['url' => $url]]);
    }

    /** Sprint 17C: Lum AI drafts what the learner is stuck on; the learner edits it before booking. */
    public function handoff(LearnerProfile $learner, AiConversation $conversation, LumHandoff $handoff): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $this->allowed($learner);
        abort_unless($conversation->learner_profile_id === $learner->id, 404);

        return response()->json(['data' => $handoff->draft($learner, $conversation)]);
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
