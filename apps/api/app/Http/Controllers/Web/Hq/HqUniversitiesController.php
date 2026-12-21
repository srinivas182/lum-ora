<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Universities\UniversityData;
use App\Http\Controllers\Controller;
use App\Models\Career;
use App\Models\Institution;
use App\Models\Programme;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ → Universities (Sprint 13A, S13-1, S13-2): each university's APS
 * counting rules, its programmes and requirements, "verified by (name) on
 * (date)", CSV import, and a list of programmes that need checking.
 */
final class HqUniversitiesController extends Controller
{
    public function __construct(private readonly UniversityData $data) {}

    public function index(Request $request): Response
    {
        Gate::authorize('hq.content');
        $selected = (string) $request->query('u', '');
        $institutions = Institution::query()->withCount(['programmes', 'programmes as published_count' => fn ($q) => $q->where('status', 'published')])->get()->sortBy('name')->values();
        $current = $institutions->firstWhere('slug', $selected);
        $stale = Programme::query()->where(fn ($q) => $q->whereNull('verified_at')->orWhere('verified_at', '<', now()->subMonths(UniversityData::STALE_MONTHS)))->count();
        $verifiers = User::query()->whereIn('id', Programme::query()->whereNotNull('verified_by_user_id')->distinct()->pluck('verified_by_user_id'))->pluck('name', 'id');

        return Inertia::render('hq/Universities', [
            'canEdit' => Gate::allows('hq.content.edit'),
            'qualifications' => UniversityData::QUALIFICATIONS,
            'scales' => UniversityData::APS_SCALES,
            'loRules' => UniversityData::LO_RULES,
            'staleMonths' => UniversityData::STALE_MONTHS,
            'needsChecking' => $stale,
            'subjects' => Subject::query()->whereNotIn('code', ['LO'])->where('code', 'not like', 'ELDA_%')->get(['code', 'name'])->sortBy('name')->values()->map(fn (Subject $s): array => ['code' => $s->code, 'name' => $s->name]),
            'careers' => Career::query()->get(['slug', 'title'])->sortBy('slug')->values()->map(fn (Career $c): array => ['slug' => $c->slug, 'name' => $c->label('en')]),
            'institutions' => $institutions->map(fn (Institution $i): array => [
                'id' => $i->id, 'slug' => $i->slug, 'name' => $i->name, 'short_name' => $i->short_name, 'type' => $i->type, 'province' => $i->province, 'website' => $i->website, 'active' => $i->active,
                'aps_rules' => $i->aps_rules ?? UniversityData::DEFAULT_APS_RULES, 'aps_rules_verified_at' => $i->aps_rules_verified_at?->toDateString(),
                'programmes' => (int) $i->getAttribute('programmes_count'), 'published' => (int) $i->getAttribute('published_count'),
            ]),
            'current' => $current?->slug,
            'programmes' => $current === null ? [] : Programme::query()->with(['institution', 'requiredSubjects', 'careers'])->where('institution_id', $current->id)->get()->sortBy('name')->values()
                ->map(fn (Programme $p): array => $this->data->view($p) + [
                    'status' => $p->status, 'notes' => $p->notes, 'verified_by' => $p->verified_by_user_id !== null ? ($verifiers[$p->verified_by_user_id] ?? null) : null,
                    'careers' => $p->careers->pluck('slug')->values(),
                ]),
        ]);
    }

    public function institution(Request $request, Institution $institution): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $this->data->saveInstitution($institution, $request->all(), $this->staff($request));

        return back()->with('status', 'University saved.');
    }

    public function save(Request $request, ?Programme $programme = null): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $this->data->saveProgramme($programme, $request->all(), $this->staff($request));

        return back()->with('status', 'Programme saved as a draft. Check it against the source, then mark it verified.');
    }

    public function verify(Request $request, Programme $programme): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $request->validate(['action' => ['required', 'in:verify,unpublish']]);
        $request->input('action') === 'verify' ? $this->data->verify($programme, $this->staff($request)) : $this->data->unpublish($programme, $this->staff($request));

        return back()->with('status', $request->input('action') === 'verify' ? 'Verified and published to learners.' : 'Taken off learner pages.');
    }

    public function import(Request $request): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);
        $out = $this->data->importCsv((string) file_get_contents($file->getRealPath()), $this->staff($request));

        return back()->with('status', "Imported: {$out['created']} new, {$out['updated']} updated, all as drafts to verify.".($out['errors'] !== [] ? ' Problems: '.implode(' ', array_slice($out['errors'], 0, 5)) : ''));
    }

    private function staff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
