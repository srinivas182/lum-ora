<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Learners\LearnerSession;
use App\Domain\Lessons\LessonBooking;
use App\Domain\Lessons\Mentoring;
use App\Domain\Teachers\TeacherOnboarding;
use App\Domain\Wallet\FamilyWallet;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Mentors for learners aged 13–18 and their parents (Sprint 20B): discovery
 * from the Strength Map, a mentor's free times, booking and session history.
 * Cancel, join, recordings, disputes and ratings use the lesson endpoints.
 */
final class MentorController extends Controller
{
    public function __construct(private readonly Mentoring $mentoring, private readonly LessonBooking $booking, private readonly FamilyWallet $wallet) {}

    public function index(Request $request, LearnerProfile $learner): JsonResponse
    {
        $this->allowed($learner);
        $f = $request->validate(['area' => ['nullable', 'string', 'exists:strength_areas,key'], 'career' => ['nullable', 'string', 'max:120'], 'language' => ['nullable', Rule::in(TeacherOnboarding::LANGUAGES)], 'free' => ['nullable', 'boolean'], 'lang' => ['nullable', 'in:en,zu']]);
        $f['free'] = $request->boolean('free');
        $lang = (string) ($f['lang'] ?? ($learner->home_language === 'zu' ? 'zu' : 'en'));
        $sessions = $this->booking->forLearner($learner);
        $only = fn (array $list): array => array_values(array_filter($list, fn (array $l): bool => $l['kind'] === 'mentoring'));

        return response()->json(['data' => $this->mentoring->discover($learner, $f, $lang) + [
            'sessions' => ['upcoming' => $only($sessions['upcoming']), 'past' => $only($sessions['past'])],
            'wallet_cents' => $learner->guardian !== null ? $this->wallet->balance($learner->guardian) : 0,
            'per_week' => Mentoring::PER_WEEK,
        ]]);
    }

    public function show(LearnerProfile $learner, TeacherProfile $mentor): JsonResponse
    {
        $this->allowed($learner);
        abort_unless($mentor->kind === 'mentor' && $mentor->status === 'approved', 404);

        return response()->json(['data' => $this->mentoring->card($mentor) + ['slots' => ['30' => $this->booking->slots($mentor, 30), '60' => $this->booking->slots($mentor, 60)]]]);
    }

    public function book(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $this->allowed($learner);
        $data = $request->validate(['mentor_id' => ['required', 'integer'], 'focus' => ['required', 'string', 'min:3', 'max:120'], 'starts_at' => ['required', 'date'], 'minutes' => ['required', 'integer'], 'note' => ['nullable', 'string', 'max:500']]);
        $mentor = TeacherProfile::query()->findOrFail($data['mentor_id']);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $lesson = $this->mentoring->book($learner, $user, LearnerSession::isLearner($user, $learner), $mentor, $data['focus'], $data['starts_at'], (int) $data['minutes'], $data['note'] ?? null);

        return response()->json(['data' => $this->booking->view($lesson)], 201);
    }

    private function allowed(LearnerProfile $learner): void
    {
        Gate::authorize('view', $learner);
        abort_unless($this->mentoring->allowed($learner), 404);
    }
}
