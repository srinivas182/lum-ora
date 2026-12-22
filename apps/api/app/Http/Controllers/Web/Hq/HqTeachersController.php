<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Teachers\TeacherOnboarding;
use App\Http\Controllers\Controller;
use App\Models\TeacherDocument;
use App\Models\TeacherProfile;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ → Teachers (Sprint 16B): applications by status, each document opened
 * (decrypted, never cached) and accepted or rejected, the demo lesson scored,
 * and the decision. Every view of a document is audit-logged.
 */
final class HqTeachersController extends Controller
{
    public function __construct(private readonly TeacherOnboarding $onboarding) {}

    public function index(Request $request): Response
    {
        Gate::authorize('hq.teachers');
        $show = (string) $request->query('show', 'submitted');
        $selected = $request->integer('t');
        $current = $selected > 0 ? TeacherProfile::query()->with('user')->find($selected) : null;
        // Sprint 20A: teachers and mentors are vetted on the same page.
        $kind = $current !== null ? $current->kind : ($request->query('kind') === 'mentor' ? 'mentor' : 'teacher');
        $q = TeacherProfile::query()->with('user')->where('kind', $kind)->latest('updated_at');
        if ($show !== 'all') {
            $q->where('status', $show);
        }

        return Inertia::render('hq/Teachers', [
            'show' => $show,
            'kind' => $kind,
            'kindCounts' => TeacherProfile::query()->where('status', 'submitted')->selectRaw('kind, count(*) as n')->groupBy('kind')->pluck('n', 'kind'),
            'counts' => TeacherProfile::query()->where('kind', $kind)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'teachers' => $q->limit(200)->get()->map(fn (TeacherProfile $p): array => ['id' => $p->id, 'name' => $p->display_name ?? $p->user->name, 'status' => $p->status, 'submitted_at' => $p->submitted_at?->toDateString(), 'province' => $p->province]),
            'current' => $current === null ? null : $this->onboarding->view($current, true),
            'criteria' => $current !== null ? TeacherOnboarding::criteria($current) : ($kind === 'mentor' ? TeacherOnboarding::INTRO_CRITERIA : TeacherOnboarding::DEMO_CRITERIA),
            'canDecide' => Gate::allows('hq.teachers'),
        ]);
    }

    public function document(Request $request, TeacherDocument $document): HttpResponse
    {
        Gate::authorize('hq.teachers');
        activity('teachers')->causedBy($request->user())->withProperties(['document' => $document->id, 'kind' => $document->kind])->event('teacher_document_viewed')->log('Teacher document opened');

        return response($this->onboarding->contents($document), 200, ['Content-Type' => $document->mime, 'Content-Disposition' => 'inline; filename="'.addslashes($document->original_name).'"', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function reviewDocument(Request $request, TeacherDocument $document): RedirectResponse
    {
        Gate::authorize('hq.teachers');
        $data = $request->validate(['status' => ['required', 'in:accepted,rejected'], 'note' => ['nullable', 'string', 'max:500', 'required_if:status,rejected']]);
        $this->onboarding->reviewDocument($document, $data['status'], $data['note'] ?? null, $this->staff($request));

        return back()->with('status', 'Document '.$data['status'].'.');
    }

    public function demo(Request $request, TeacherProfile $teacher): RedirectResponse
    {
        Gate::authorize('hq.teachers');
        $data = $request->validate(['scores' => ['required', 'array'], 'note' => ['nullable', 'string', 'max:1000']]);
        $this->onboarding->scoreDemo($teacher, array_map('intval', $data['scores']), $data['note'] ?? null, $this->staff($request));

        return back()->with('status', 'Demo lesson scored.');
    }

    public function decide(Request $request, TeacherProfile $teacher): RedirectResponse
    {
        Gate::authorize('hq.teachers');
        $data = $request->validate(['decision' => ['required', 'in:approve,changes,reject,suspend'], 'note' => ['nullable', 'string', 'max:1000']]);
        $this->onboarding->decide($teacher, $data['decision'], $data['note'] ?? null, $this->staff($request));

        return back()->with('status', 'Decision saved and the teacher has been told.');
    }

    private function staff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
