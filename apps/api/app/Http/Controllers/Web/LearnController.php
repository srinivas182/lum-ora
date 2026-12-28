<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domain\Access\Role;
use App\Domain\Cv\DigitalCv;
use App\Domain\Identity\OtpPurpose;
use App\Domain\Identity\OtpService;
use App\Domain\Identity\ParentPinService;
use App\Http\Controllers\Controller;
use App\Http\Resources\AccountResource;
use App\Http\Resources\LearnerResource;
use App\Models\LearnerProfile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The learner website (Sprint 2D): "Who's learning?", then the child's world.
 *
 * On a parent's browser, opening a child switches the session into child
 * mode: the parent portal and family settings are locked (User::canUseAbility)
 * until the parent PIN is entered to leave. A teen with their own login goes
 * straight to their own world.
 */
final class LearnController extends Controller
{
    public function who(Request $request): Response|RedirectResponse
    {
        $user = $this->user($request);
        if ($this->teenLearner($user) !== null) {
            return redirect('/learn/home');
        }
        if (User::webChildMode() !== null) {
            return redirect('/learn/home');
        }

        return Inertia::render('learn/Who', [
            'account' => (new AccountResource($user))->resolve($request),
            'pinSet' => $user->parent_pin !== null,
        ]);
    }

    public function open(Request $request, LearnerProfile $learner): RedirectResponse
    {
        Gate::authorize('manage', $learner);
        $request->session()->put('learn.child', $learner->uuid);
        activity('access')->performedOn($learner)->causedBy($this->user($request))->event('child_mode_opened')->log('Child started learning on the website');

        return redirect('/learn/home');
    }

    /**
     * Leave child mode: the parent PIN when one is set, or (forgotten PIN) a
     * fresh sign-in code to the parent's own phone or email plus a new PIN.
     */
    public function leave(Request $request, ParentPinService $pins, OtpService $otp): RedirectResponse
    {
        $user = $this->user($request);
        if ($request->filled('verification_token')) {
            $data = $request->validate([
                'verification_token' => ['required', 'string', 'max:100'],
                'new_pin' => ['required', 'string', 'confirmed'],
            ]);
            $verified = $otp->redeem($data['verification_token'], OtpPurpose::SignIn);
            abort_unless(in_array($verified->value, array_filter([$user->phone, $user->email]), true), 403);
            $pins->set($user, $data['new_pin'], null, true);
        } elseif ($user->parent_pin !== null) {
            $data = $request->validate(['pin' => ['required', 'string', 'max:8']]);
            $pins->check($user, $data['pin']);
        }
        $request->session()->forget('learn.child');

        return redirect($request->input('to') === 'parent' ? '/parent' : '/learn');
    }

    public function home(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'learn/Home');
    }

    public function me(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'learn/Me');
    }

    public function avatar(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'learn/Avatar');
    }

    public function portfolio(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'learn/Portfolio');
    }

    /** Early learning games (Sprint 11A). */
    public function play(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'learn/Play');
    }

    public function game(Request $request, string $game): Response|RedirectResponse
    {
        return $this->page($request, 'learn/Game', ['game' => $game]);
    }

    public function onboarding(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'learn/Onboarding');
    }

    public function door(Request $request, string $door): Response|RedirectResponse
    {
        abort_unless(in_array($door, ['explore', 'learn', 'build'], true), 404);

        // Learn is the plan (3D), Explore the Strength Map and careers (7C, 8C), Build the Workbench (9B).
        return match ($door) {
            'learn' => $this->page($request, 'learn/Plan'),
            'explore' => $this->page($request, 'learn/Explore'),
            default => $this->page($request, 'learn/Build'),
        };
    }

    /** Playing a discovery activity (Sprint 7C). */
    public function discover(Request $request, string $activity): Response|RedirectResponse
    {
        abort_unless(Str::isUuid($activity), 404);

        return $this->page($request, 'learn/Discover', ['activityUuid' => $activity]);
    }

    /** A Workbench challenge (Sprint 9B). */
    public function challenge(Request $request, string $challenge): Response|RedirectResponse
    {
        abort_unless(Str::isUuid($challenge), 404);

        return $this->page($request, 'learn/Challenge', ['challengeUuid' => $challenge]);
    }

    /** Every career, to browse (Sprint 8C). */
    public function careers(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'learn/Careers');
    }

    /** One career page (Sprint 8C). */
    public function career(Request $request, string $slug): Response|RedirectResponse
    {
        abort_unless(preg_match('/^[a-z0-9-]{1,120}$/', $slug) === 1, 404);

        return $this->page($request, 'learn/Career', ['slug' => $slug]);
    }

    /** The Grade 9 subject-choice guide (Sprint 14B). */
    public function subjectGuide(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'learn/SubjectGuide');
    }

    /** Ask a Teacher (Sprint 17A). */
    public function teachers(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'learn/Teachers');
    }

    /** Tests and mock exams (Sprint 18B). */
    public function exams(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'learn/Exams');
    }

    /** The revision planner (Sprint 18C). */
    public function revision(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'learn/Revision');
    }

    /** Career Talks (Sprint 22A). */
    public function talks(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'learn/Talks');
    }

    /** Job shadowing and internships (Sprint 21B). */
    public function opportunities(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'learn/Opportunities');
    }

    /** Mentors (Sprint 20B), ages 13–18. */
    public function mentors(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'learn/Mentors');
    }

    /** Competitions (Sprint 19C). */
    public function competitions(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'learn/Competitions');
    }

    public function exam(Request $request, string $exam): Response|RedirectResponse
    {
        return $this->page($request, 'learn/Exam', ['examUuid' => $exam]);
    }

    /** The live lesson room (Sprint 17C). The page joins through the API with the learner's session. */
    public function lessonRoom(Request $request, string $lesson): Response|RedirectResponse
    {
        return $this->page($request, 'learn/LessonRoom', ['lessonUuid' => $lesson]);
    }

    /** The digital CV (Sprint 16A). */
    public function cv(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'learn/Cv');
    }

    /** The CV as a PDF download, in the learner's own web session (Sprint 16A). */
    public function cvPdf(Request $request, DigitalCv $cv): HttpResponse|RedirectResponse
    {
        $user = $this->user($request);
        $learner = $this->teenLearner($user) ?? $this->childInMode($user);
        if ($learner === null) {
            return redirect('/learn');
        }
        abort_unless($cv->allowed($learner), 404);

        return response($cv->pdf($learner), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$cv->filename($learner).'"', 'Cache-Control' => 'no-store']);
    }

    /** The bursary finder (Sprint 15). */
    public function bursaries(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'learn/Bursaries');
    }

    /** My APS (Sprint 14A). */
    public function aps(Request $request): Response|RedirectResponse
    {
        return $this->page($request, 'learn/Aps');
    }

    /** A career simulation (Sprint 13B). */
    public function simulation(Request $request, string $key): Response|RedirectResponse
    {
        abort_unless(preg_match('/^[a-z0-9-]{1,60}$/', $key) === 1, 404);

        return $this->page($request, 'learn/Simulation', ['simKey' => $key]);
    }

    /** A topic check or test (Sprint 4C). */
    public function test(Request $request, string $topic): Response|RedirectResponse
    {
        abort_unless(Str::isUuid($topic), 404);

        return $this->page($request, 'learn/Test', ['topicUuid' => $topic]);
    }

    /** The coach player for a topic (Sprint 4A). */
    public function coach(Request $request, string $topic): Response|RedirectResponse
    {
        abort_unless(Str::isUuid($topic), 404);

        return $this->page($request, 'learn/Coach', ['topicUuid' => $topic]);
    }

    /** A topic: its explanation and worked examples (S3-10), with "Report a problem". */
    public function topic(Request $request, string $topic): Response|RedirectResponse
    {
        abort_unless(Str::isUuid($topic), 404);

        return $this->page($request, 'learn/Topic', ['topicUuid' => $topic]);
    }

    /** @param  array<string, mixed>  $props */
    private function page(Request $request, string $component, array $props = []): Response|RedirectResponse
    {
        $user = $this->user($request);
        $learner = $this->teenLearner($user) ?? $this->childInMode($user);
        if ($learner === null) {
            return redirect('/learn');
        }
        // Sprint 3C: first visit goes through onboarding.
        if ($learner->onboarded_at === null && $component !== 'learn/Onboarding' && $component !== 'learn/Avatar') {
            return redirect('/learn/onboarding');
        }
        if ($learner->onboarded_at !== null && $component === 'learn/Onboarding') {
            return redirect('/learn/home');
        }

        return Inertia::render($component, $props + [
            'learner' => (new LearnerResource($learner->load('grade')))->resolve($request),
            'ownLogin' => $learner->user_id === $user->id,
            'pinSet' => $user->parent_pin !== null,
        ]);
    }

    private function teenLearner(User $user): ?LearnerProfile
    {
        return $user->hasRole(Role::Learner->value)
            ? LearnerProfile::query()->where('user_id', $user->id)->first()
            : null;
    }

    private function childInMode(User $user): ?LearnerProfile
    {
        $uuid = User::webChildMode();

        return $uuid === null ? null : LearnerProfile::query()->where('uuid', $uuid)->where('guardian_user_id', $user->id)->first();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
