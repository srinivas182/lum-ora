<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Talks\CareerTalks;
use App\Http\Controllers\Controller;
use App\Models\Career;
use App\Models\CareerTalk;
use App\Models\TalkQuestion;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** HQ → Career Talks (Sprint 22A): schedule talks, share the speaker link, moderate questions live. */
final class HqTalksController extends Controller
{
    public function __construct(private readonly CareerTalks $talks) {}

    public function index(): Response
    {
        Gate::authorize('hq.content');

        return Inertia::render('hq/Talks', [
            'canEdit' => Gate::allows('hq.content.edit'),
            'talks' => CareerTalk::query()->orderByDesc('starts_at')->limit(100)->get()->map(fn (CareerTalk $t): array => $this->talks->view($t) + [
                'status' => $t->status, 'capacity' => $t->capacity, 'careers_slugs' => $t->careers ?? [], 'speaker_name' => $t->speaker_name, 'speaker_title' => $t->speaker_title, 'speaker_org' => $t->speaker_org,
                'registered' => $t->registrations()->where('status', 'registered')->count(), 'joined' => $t->registrations()->whereNotNull('joined_at')->count(), 'peak' => $t->peak_viewers,
                'questions' => $t->questions()->count(), 'recording_status' => $t->recording_status, 'recording_hidden' => $t->recording_hidden, 'views' => $t->recording_views,
            ])->all(),
            'careers' => Career::query()->where('status', 'published')->orderBy('title')->get(['slug', 'title'])->map(fn (Career $c): array => ['slug' => $c->slug, 'title' => $c->title])->all(),
            'speakerLink' => session('speaker_link'),
        ]);
    }

    public function save(Request $request, ?CareerTalk $talk = null): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'], 'about' => ['required', 'string', 'max:2000'],
            'speaker_name' => ['required', 'string', 'max:120'], 'speaker_title' => ['nullable', 'string', 'max:120'], 'speaker_org' => ['nullable', 'string', 'max:120'],
            'careers' => ['array', 'max:4'], 'careers.*' => ['string', Rule::exists('careers', 'slug')->where('status', 'published')],
            'age_from' => ['required', 'integer', 'between:8,18'], 'age_to' => ['required', 'integer', 'between:8,18', 'gte:age_from'],
            'starts_at' => ['required', 'date', $talk === null ? 'after:now' : 'date'], 'minutes' => ['required', 'integer', 'between:30,90'], 'capacity' => ['required', 'integer', 'between:10,5000'],
            'status' => ['nullable', Rule::in(['draft', 'scheduled'])],
        ]);
        [$t, $token] = $this->talks->save($talk, $data, $this->staff($request));

        return back()->with('status', 'Career Talk saved.')->with('speaker_link', $token !== null ? ['talk' => $t->uuid, 'url' => url('/talks/speak/'.$token)] : null);
    }

    public function link(Request $request, CareerTalk $talk): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $token = $this->talks->newSpeakerLink($talk, $this->staff($request));

        return back()->with('status', 'New speaker link made. The old one no longer works.')->with('speaker_link', ['talk' => $talk->uuid, 'url' => url('/talks/speak/'.$token)]);
    }

    public function cancel(Request $request, CareerTalk $talk): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $this->talks->cancel($talk, $this->staff($request));

        return back()->with('status', 'Talk cancelled. Registered learners have been told.');
    }

    public function recording(Request $request, CareerTalk $talk): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $talk->forceFill(['recording_hidden' => $request->boolean('hidden')])->save();
        activity('talks')->causedBy($this->staff($request))->performedOn($talk)->event($talk->recording_hidden ? 'recording_hidden' : 'recording_shown')->log('Recording visibility changed');

        return back()->with('status', $talk->recording_hidden ? 'Recording hidden from learners.' : 'Recording shown to learners.');
    }

    /** The moderator's live page. */
    public function live(CareerTalk $talk): Response
    {
        Gate::authorize('hq.content');

        return Inertia::render('hq/TalkLive', ['talk' => $this->talks->view($talk)]);
    }

    public function join(Request $request, CareerTalk $talk): JsonResponse
    {
        Gate::authorize('hq.content');

        return response()->json(['data' => $this->talks->joinHost($talk, 'moderator', 'Lumora moderator')]);
    }

    public function questions(CareerTalk $talk): JsonResponse
    {
        Gate::authorize('hq.content');

        return response()->json(['data' => $this->talks->questions($talk, 'moderator')]);
    }

    public function moderate(Request $request, TalkQuestion $question): JsonResponse
    {
        Gate::authorize('hq.content');
        $data = $request->validate(['status' => ['required', Rule::in(['approved', 'rejected', 'answered'])]]);
        $this->talks->moderate($question, $data['status'], $this->staff($request));
        $talk = CareerTalk::query()->findOrFail($question->career_talk_id);

        return response()->json(['data' => $this->talks->questions($talk, 'moderator')]);
    }

    private function staff(Request $request): User
    {
        $u = $request->user();
        abort_unless($u instanceof User, 401);

        return $u;
    }
}
