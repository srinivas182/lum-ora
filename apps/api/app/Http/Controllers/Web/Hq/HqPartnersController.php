<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Partners\Partners;
use App\Http\Controllers\Controller;
use App\Models\Opportunity;
use App\Models\Partner;
use App\Models\PartnerDocument;
use App\Models\PartnerSupervisor;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** HQ → Partners (Sprint 21A): vet partner organisations and supervisors, and check listings before they go live. */
final class HqPartnersController extends Controller
{
    public function __construct(private readonly Partners $partners) {}

    public function index(Request $request): Response
    {
        Gate::authorize('hq.partners');
        $show = (string) $request->query('show', 'submitted');
        $q = Partner::query()->where('name', '!=', '')->latest('updated_at');
        if ($show !== 'all') {
            $q->where('status', $show);
        }
        $current = $request->filled('p') ? Partner::query()->where('uuid', (string) $request->query('p'))->first() : null;

        return Inertia::render('hq/Partners', [
            'show' => $show,
            'counts' => Partner::query()->where('name', '!=', '')->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'partners' => $q->limit(100)->get()->map(fn (Partner $p): array => ['uuid' => $p->uuid, 'name' => $p->name, 'type' => $p->type, 'province' => $p->province, 'status' => $p->status, 'submitted_at' => $p->submitted_at?->toIso8601String(),
                'pending_supervisors' => $p->supervisors()->where('status', 'pending')->count()])->all(),
            'current' => $current !== null ? $this->partners->view($current, true) : null,
            'listings' => Opportunity::query()->with(['partner', 'supervisor'])->where('status', 'in_review')->oldest('updated_at')->get()
                ->map(fn (Opportunity $o): array => $this->partners->listingView($o) + ['partner' => $o->partner?->name, 'partner_uuid' => $o->partner?->uuid, 'supervisor_status' => $o->supervisor?->status])->all(),
            'types' => Partners::TYPES,
        ]);
    }

    public function document(Request $request, PartnerDocument $document): HttpResponse
    {
        Gate::authorize('hq.partners');
        activity('partners')->causedBy($request->user())->withProperties(['document' => $document->id, 'kind' => $document->kind])->event('partner_document_viewed')->log('Partner document opened');

        return response($this->partners->contents($document), 200, ['Content-Type' => $document->mime, 'Content-Disposition' => 'inline; filename="'.addslashes($document->original_name).'"', 'Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function reviewDocument(Request $request, PartnerDocument $document): RedirectResponse
    {
        Gate::authorize('hq.partners');
        $data = $request->validate(['status' => ['required', 'in:accepted,rejected'], 'note' => ['nullable', 'string', 'max:500', 'required_if:status,rejected']]);
        $this->partners->reviewDocument($document, $data['status'], $data['note'] ?? null, $this->staff($request));

        return back()->with('status', 'Document '.$data['status'].'.');
    }

    public function reviewSupervisor(Request $request, PartnerSupervisor $supervisor): RedirectResponse
    {
        Gate::authorize('hq.partners');
        $data = $request->validate(['status' => ['required', 'in:approved,rejected']]);
        $this->partners->reviewSupervisor($supervisor, $data['status'], $this->staff($request));

        return back()->with('status', 'Supervisor '.$data['status'].'.');
    }

    public function decide(Request $request, Partner $partner): RedirectResponse
    {
        Gate::authorize('hq.partners');
        $data = $request->validate(['decision' => ['required', 'in:approve,changes,reject,suspend'], 'note' => ['nullable', 'string', 'max:1000']]);
        $this->partners->decide($partner, $data['decision'], $data['note'] ?? null, $this->staff($request));

        return back()->with('status', 'Decision saved. The partner has been told.');
    }

    public function reviewListing(Request $request, Opportunity $listing): RedirectResponse
    {
        Gate::authorize('hq.partners');
        $data = $request->validate(['decision' => ['required', 'in:approve,changes'], 'note' => ['nullable', 'string', 'max:500']]);
        $this->partners->reviewListing($listing, $data['decision'], $data['note'] ?? null, $this->staff($request));

        return back()->with('status', $data['decision'] === 'approve' ? 'Listing is live.' : 'Sent back to the partner.');
    }

    private function staff(Request $request): User
    {
        $u = $request->user();
        abort_unless($u instanceof User, 401);

        return $u;
    }
}
