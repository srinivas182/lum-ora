<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\Role;
use App\Domain\Lessons\HelpNow;
use App\Domain\Lessons\LessonBooking;
use App\Domain\Lessons\LessonMoney;
use App\Domain\Lessons\LessonReviews;
use App\Domain\Lessons\LessonRoom;
use App\Domain\Lessons\Mentoring;
use App\Domain\Teachers\TeacherOnboarding;
use App\Http\Controllers\Controller;
use App\Models\Career;
use App\Models\Grade;
use App\Models\HelpRequest;
use App\Models\Lesson;
use App\Models\Subject;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** A teacher's own application (Sprint 16B): the same on the website and the app. */
final class TeacherController extends Controller
{
    public function __construct(private readonly TeacherOnboarding $onboarding, private readonly LessonBooking $booking) {}

    public function show(Request $request): JsonResponse
    {
        $user = $this->teacher($request);

        return response()->json(['data' => $this->payload($user)]);
    }

    public function save(Request $request): JsonResponse
    {
        $user = $this->teacher($request);
        $this->onboarding->saveProfile($this->onboarding->profile($user), $request->all());

        return response()->json(['data' => $this->payload($user)]);
    }

    public function upload(Request $request, string $kind): JsonResponse
    {
        $user = $this->teacher($request);
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422, 'Choose a file.');
        $this->onboarding->upload($this->onboarding->profile($user), $kind, $file);

        return response()->json(['data' => $this->payload($user)], 201);
    }

    public function submit(Request $request): JsonResponse
    {
        $user = $this->teacher($request);
        $this->onboarding->submit($this->onboarding->profile($user));

        return response()->json(['data' => $this->payload($user)]);
    }

    public function availability(Request $request): JsonResponse
    {
        $profile = $this->approved($request);
        if ($request->isMethod('put')) {
            $this->booking->setAvailability($profile, (array) $request->input('windows', []));
        }

        return response()->json(['data' => ['windows' => $this->booking->availability($profile)]]);
    }

    public function lessons(Request $request): JsonResponse
    {
        $profile = $this->approved($request);

        return response()->json(['data' => $this->booking->forTeacher($profile)]);
    }

    public function cancelLesson(Request $request, Lesson $lesson): JsonResponse
    {
        $profile = $this->approved($request);
        abort_unless($lesson->teacher_profile_id === $profile->id, 404);
        $this->booking->cancel($lesson, $this->teacher($request), 'teacher', $request->validate(['reason' => ['required', 'string', 'max:300']])['reason']);

        return response()->json(['data' => $this->booking->view($lesson->refresh())]);
    }

    /** Sprint 17C: join the live room as the teacher. */
    public function join(Request $request, Lesson $lesson): JsonResponse
    {
        $profile = $this->approved($request);
        abort_unless($lesson->teacher_profile_id === $profile->id, 404);

        return response()->json(['data' => app(LessonRoom::class)->join($lesson, 'teacher', (string) $profile->display_name)]);
    }

    public function recording(Request $request, Lesson $lesson): JsonResponse
    {
        $profile = $this->approved($request);
        abort_unless($lesson->teacher_profile_id === $profile->id, 404);
        $url = app(LessonRoom::class)->recordingUrl($lesson);
        abort_if($url === null, 404, 'There is no recording for this lesson yet.');

        return response()->json(['data' => ['url' => $url]]);
    }

    /** Sprint 18A: Help Now duty, open requests, accept. */
    public function duty(Request $request, HelpNow $help): JsonResponse
    {
        $profile = $this->approved($request);
        abort_if($profile->kind === 'mentor', 404); // Help Now is for teachers
        if ($request->isMethod('put')) {
            $help->setDuty($profile, (bool) $request->validate(['on' => ['required', 'boolean']])['on']);
        }

        return response()->json(['data' => ['on_duty' => $help->onDuty($profile->refresh()), 'until' => $profile->on_duty_until?->toIso8601String(), 'requests' => $help->openFor($profile)]]);
    }

    public function acceptHelp(Request $request, HelpRequest $helpRequest, HelpNow $help): JsonResponse
    {
        $profile = $this->approved($request);
        abort_if($profile->kind === 'mentor', 404);
        $lesson = $help->accept($profile, $helpRequest);

        return response()->json(['data' => $this->booking->view($lesson)]);
    }

    public function reviews(Request $request, LessonReviews $reviews): JsonResponse
    {
        $profile = $this->approved($request);

        return response()->json(['data' => ['summary' => $reviews->summary($profile), 'reviews' => $reviews->forTeacher($profile)]]);
    }

    public function reply(Request $request, int $review, LessonReviews $reviews): JsonResponse
    {
        $profile = $this->approved($request);
        $reviews->reply($profile, $review, (string) $request->validate(['reply' => ['required', 'string', 'min:2', 'max:500']])['reply']);

        return response()->json(['data' => ['reviews' => $reviews->forTeacher($profile)]]);
    }

    public function earnings(Request $request): JsonResponse
    {
        return response()->json(['data' => app(LessonMoney::class)->earnings($this->approved($request))]);
    }

    public function bank(Request $request): JsonResponse
    {
        $profile = $this->approved($request);
        app(LessonMoney::class)->saveBank($profile, $request->all());

        return response()->json(['data' => app(LessonMoney::class)->earnings($profile)]);
    }

    /** Sprint 20B: notes and next steps after a session (mentors and teachers). */
    public function notes(Request $request, Lesson $lesson, Mentoring $mentoring): JsonResponse
    {
        $data = $request->validate(['summary' => ['required', 'string', 'min:10', 'max:2000'], 'next_steps' => ['nullable', 'string', 'max:1000'], 'links' => ['array', 'max:6'],
            'links.*.type' => ['required', 'in:career,skill'], 'links.*.ref' => ['required', 'string', 'max:120']]);
        $profile = $this->approved($request);
        abort_unless($lesson->teacher_profile_id === $profile->id, 404);
        $mentoring->writeNotes($lesson, $profile->user, $data['summary'], $data['next_steps'] ?? null, array_values($data['links'] ?? []));

        return response()->json(['data' => $this->booking->view($lesson->refresh())]);
    }

    private function approved(Request $request): TeacherProfile
    {
        $profile = $this->onboarding->profile($this->teacher($request));
        abort_unless(in_array($profile->status, ['approved', 'suspended'], true), 403, 'Available once Lumora approves your application.');

        return $profile;
    }

    /** @return array<string, mixed> */
    private function payload(User $user): array
    {
        return [
            'profile' => $this->onboarding->view($this->onboarding->profile($user)),
            'options' => [
                'subjects' => Subject::query()->where('code', 'not like', 'ELDA_%')->get(['code', 'name'])->sortBy('name')->values()->map(fn (Subject $s): array => ['code' => $s->code, 'name' => $s->name]),
                'grades' => Grade::query()->orderBy('sort')->get(['code', 'name'])->map(fn (Grade $g): array => ['code' => $g->code, 'name' => $g->name]),
                'languages' => TeacherOnboarding::LANGUAGES,
                'provinces' => config('lumora.provinces'),
                'rate' => $this->onboarding->rateRange(),
                'note_links' => app(Mentoring::class)->linkOptions(), // Sprint 20B
                // Sprint 20A: what mentors can talk about.
                'areas' => DB::table('strength_areas')->orderBy('sort')->get(['key', 'name', 'icon'])->map(fn (object $a): array => ['key' => (string) $a->key, 'name' => (string) (json_decode((string) $a->name, true)['en'] ?? $a->key), 'icon' => (string) $a->icon])->all(),
                'careers' => Career::query()->where('status', 'published')->orderBy('title')->get(['slug', 'title'])->map(fn (Career $c): array => ['slug' => $c->slug, 'title' => $c->title])->all(),
                'max_mb' => TeacherOnboarding::MAX_BYTES / 1024 / 1024,
            ],
        ];
    }

    private function teacher(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->hasAnyRole([Role::Teacher->value, Role::Mentor->value]), 403); // Sprint 20A: mentors share the portal

        return $user;
    }
}
