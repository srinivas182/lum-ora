<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Bursaries\Bursaries;
use App\Http\Controllers\Controller;
use App\Models\Bursary;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** HQ → Bursaries (Sprint 15): listings, verification by a named person, CSV import, and a needs-checking count. */
final class HqBursariesController extends Controller
{
    public function __construct(private readonly Bursaries $bursaries) {}

    public function index(Request $request): Response
    {
        Gate::authorize('hq.content');
        $filter = (string) $request->query('show', 'all');
        $q = Bursary::query();
        match ($filter) {
            'draft' => $q->where('status', 'draft'),
            'check' => $q->where(fn ($w) => $w->whereNull('verified_at')->orWhere('verified_at', '<', now()->subMonths(Bursaries::STALE_MONTHS))),
            'closed' => $q->where('rolling', false)->where('closes_on', '<', now()->toDateString()),
            default => null,
        };
        $list = $q->limit(500)->get();
        $verifiers = User::query()->whereIn('id', $list->pluck('verified_by_user_id')->filter()->unique())->pluck('name', 'id');
        $saves = DB::table('bursary_saves')->select('bursary_id', DB::raw('count(*) as n'))->groupBy('bursary_id')->pluck('n', 'bursary_id');

        return Inertia::render('hq/Bursaries', [
            'canEdit' => Gate::allows('hq.content.edit'),
            'show' => $filter,
            'options' => ['fields' => Bursaries::FIELDS, 'levels' => Bursaries::LEVELS, 'covers' => Bursaries::COVERS, 'provinces' => config('lumora.provinces')],
            'needsChecking' => Bursary::query()->where(fn ($w) => $w->whereNull('verified_at')->orWhere('verified_at', '<', now()->subMonths(Bursaries::STALE_MONTHS)))->count(),
            'staleMonths' => Bursaries::STALE_MONTHS,
            'bursaries' => $list->sortBy(fn (Bursary $b): string => ($b->closes_on?->toDateString() ?? '9999').$b->name)->values()->map(fn (Bursary $b): array => [
                'id' => $b->id, 'slug' => $b->slug, 'name' => $b->name, 'provider' => $b->provider, 'description' => $b->description, 'requirements' => $b->requirements,
                'fields' => $b->fields ?? [], 'provinces' => $b->provinces ?? [], 'levels' => $b->levels ?? [], 'covers' => $b->covers ?? [],
                'opens_on' => $b->opens_on?->toDateString(), 'closes_on' => $b->closes_on?->toDateString(), 'rolling' => $b->rolling, 'url' => $b->url, 'source_url' => $b->source_url, 'notes' => $b->notes,
                'status' => $b->status, 'verified_at' => $b->verified_at?->toDateString(), 'verified_by' => $b->verified_by_user_id !== null ? ($verifiers[$b->verified_by_user_id] ?? null) : null,
                'stale' => $b->verified_at === null || $b->verified_at->lt(now()->subMonths(Bursaries::STALE_MONTHS)), 'saves' => (int) ($saves[$b->id] ?? 0),
            ]),
        ]);
    }

    public function save(Request $request, ?Bursary $bursary = null): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $this->bursaries->save($bursary, $request->all(), $this->staff($request));

        return back()->with('status', 'Saved as a draft. Check it against the source, then mark it verified.');
    }

    public function verify(Request $request, Bursary $bursary): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $request->validate(['action' => ['required', 'in:verify,unpublish']]);
        $request->input('action') === 'verify' ? $this->bursaries->verify($bursary, $this->staff($request)) : $this->bursaries->unpublish($bursary, $this->staff($request));

        return back()->with('status', $request->input('action') === 'verify' ? 'Verified and published to learners.' : 'Taken off learner pages.');
    }

    public function import(Request $request): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);
        $out = $this->bursaries->importCsv((string) file_get_contents($file->getRealPath()), $this->staff($request));

        return back()->with('status', "Imported: {$out['created']} new, {$out['updated']} updated, all as drafts to verify.".($out['errors'] !== [] ? ' Problems: '.implode(' ', array_slice($out['errors'], 0, 5)) : ''));
    }

    private function staff(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
