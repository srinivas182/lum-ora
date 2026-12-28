<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Sponsors\Sponsors;
use App\Http\Controllers\Controller;
use App\Models\CareerTalk;
use App\Models\Competition;
use App\Models\Sponsor;
use App\Models\Sponsorship;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/** HQ → Sponsors (Sprint 22B): sponsors, sponsorships of talks and competitions, invoices and reports. */
final class HqSponsorsController extends Controller
{
    public function __construct(private readonly Sponsors $sponsors) {}

    public function index(): Response
    {
        Gate::authorize('hq.sponsors');
        $title = fn (Sponsorship $sp): string => $sp->kind === 'talk' ? (string) CareerTalk::query()->whereKey($sp->ref_id)->value('title') : (string) (Competition::query()->find($sp->ref_id)?->title['en'] ?? '');

        return Inertia::render('hq/Sponsors', [
            'canEdit' => Gate::allows('hq.sponsors.edit'),
            'sponsors' => Sponsor::query()->orderBy('name')->get()->map(fn (Sponsor $s): array => [
                'uuid' => $s->uuid, 'name' => $s->name, 'website' => $s->website, 'contact_name' => $s->contact_name, 'contact_email' => $s->contact_email, 'vat_number' => $s->vat_number, 'address' => $s->address,
                'status' => $s->status, 'logo' => $s->logo_path !== null ? '/sponsors/'.$s->uuid.'/logo' : null,
                'sponsorships' => $s->sponsorships()->latest()->get()->map(fn (Sponsorship $sp): array => ['uuid' => $sp->uuid, 'kind' => $sp->kind, 'title' => $title($sp), 'amount_cents' => $sp->amount_cents, 'vat_cents' => $sp->vat_cents,
                    'description' => $sp->description, 'status' => $sp->status, 'invoice_number' => $sp->invoice_number, 'due_on' => $sp->due_on?->toDateString(), 'paid_at' => $sp->paid_at?->toIso8601String()])->all(),
            ])->all(),
            'talks' => CareerTalk::query()->whereIn('status', ['draft', 'scheduled', 'ended'])->orderByDesc('starts_at')->limit(50)->get(['uuid', 'title', 'starts_at'])->map(fn (CareerTalk $t): array => ['uuid' => $t->uuid, 'title' => $t->title.' ('.$t->starts_at->format('j M Y').')'])->all(),
            'competitions' => Competition::query()->orderByDesc('opens_at')->limit(50)->get()->map(fn (Competition $c): array => ['uuid' => $c->uuid, 'title' => (string) ($c->title['en'] ?? '')])->all(),
            'totals' => ['invoiced' => (int) Sponsorship::query()->where('status', 'invoiced')->sum('amount_cents'), 'paid' => (int) Sponsorship::query()->where('status', 'paid')->sum('amount_cents')],
        ]);
    }

    public function save(Request $request, ?Sponsor $sponsor = null): RedirectResponse
    {
        Gate::authorize('hq.sponsors.edit');
        $logo = $request->file('logo');
        $this->sponsors->save($sponsor, $request->only(['name', 'website', 'contact_name', 'contact_email', 'vat_number', 'address', 'status']), $logo instanceof UploadedFile ? $logo : null, $this->staff($request));

        return back()->with('status', 'Sponsor saved.');
    }

    public function sponsor(Request $request, Sponsor $sponsor): RedirectResponse
    {
        Gate::authorize('hq.sponsors.edit');
        $this->sponsors->sponsor($sponsor, $request->only(['kind', 'ref', 'amount', 'description']), $this->staff($request));

        return back()->with('status', 'Sponsorship added. Learners now see “Brought to you by '.$sponsor->name.'”.');
    }

    public function action(Request $request, Sponsorship $sponsorship): RedirectResponse
    {
        Gate::authorize('hq.sponsors.edit');
        $data = $request->validate(['action' => ['required', 'in:invoice,paid,cancel']]);
        match ($data['action']) {
            'invoice' => $this->sponsors->invoice($sponsorship, $this->staff($request)),
            'paid' => $this->sponsors->markPaid($sponsorship, $this->staff($request)),
            default => $this->sponsors->cancel($sponsorship, $this->staff($request)),
        };

        return back()->with('status', ['invoice' => 'Invoice issued.', 'paid' => 'Marked as paid.', 'cancel' => 'Sponsorship cancelled.'][$data['action']]);
    }

    public function invoice(Sponsorship $sponsorship): HttpResponse
    {
        Gate::authorize('hq.sponsors');

        return response($this->sponsors->invoicePdf($sponsorship), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$sponsorship->invoice_number.'.pdf"']);
    }

    public function report(Request $request, Sponsorship $sponsorship): HttpResponse
    {
        Gate::authorize('hq.sponsors');
        if ($request->query('format') === 'csv') {
            return response($this->sponsors->reportCsv($sponsorship), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="sponsor-report-'.$sponsorship->uuid.'.csv"']);
        }

        return response($this->sponsors->reportPdf($sponsorship), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="sponsor-report.pdf"']);
    }

    /** A sponsor's logo, public (shown to learners next to "Brought to you by"). */
    public function logo(Sponsor $sponsor): HttpResponse
    {
        abort_if($sponsor->logo_path === null || $sponsor->status !== 'active' || ! Storage::disk('local')->exists($sponsor->logo_path), 404);
        $mime = Storage::disk('local')->mimeType($sponsor->logo_path) ?: 'image/png';
        abort_unless(in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true), 404);

        return response((string) Storage::disk('local')->get($sponsor->logo_path), 200, ['Content-Type' => $mime, 'Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function staff(Request $request): User
    {
        $u = $request->user();
        abort_unless($u instanceof User, 401);

        return $u;
    }
}
