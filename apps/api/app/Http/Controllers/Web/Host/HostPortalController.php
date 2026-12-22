<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Host;

use App\Domain\Partners\Partners;
use App\Domain\Partners\Placements;
use App\Domain\Platform\PlatformSettings;
use App\Http\Controllers\Controller;
use App\Models\Career;
use App\Models\Opportunity;
use App\Models\OpportunityApplication;
use App\Models\Partner;
use App\Models\PartnerSupervisor;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Host on Lumora (Sprint 21A): the partner portal, website only. The
 * organisation, its supervisors and documents, colleagues, and listings.
 */
final class HostPortalController extends Controller
{
    public function __construct(private readonly Partners $partners) {}

    public function index(Request $request, PlatformSettings $settings): Response
    {
        [$user, $p] = $this->partner($request);

        return Inertia::render('host/Portal', [
            'partner' => $this->partners->view($p),
            'listings' => $p->opportunities()->latest('updated_at')->get()->map(fn (Opportunity $o): array => $this->partners->listingView($o))->all(),
            'applications' => $p->status === 'approved' ? app(Placements::class)->forHost($p) : [], // Sprint 21B
            'options' => [
                'types' => Partners::TYPES, 'listing_types' => Partners::LISTING_TYPES, 'provinces' => config('lumora.provinces'),
                'careers' => Career::query()->where('status', 'published')->orderBy('title')->get(['slug', 'title'])->map(fn (Career $c): array => ['slug' => $c->slug, 'title' => $c->title])->all(),
                'min_age' => ['job_shadowing' => $settings->int('shadowing_min_age'), 'internship' => $settings->int('internship_min_age')], 'max_days' => Partners::MAX_DAYS,
                'day' => [Partners::DAY_START, Partners::DAY_END],
            ],
            'me' => ['name' => $user->name, 'owner' => $p->users()->where('users.id', $user->id)->wherePivot('role', 'owner')->exists()],
        ]);
    }

    public function profile(Request $request): RedirectResponse
    {
        [$user, $p] = $this->partner($request);
        $this->partners->saveProfile($p, $request->only(['name', 'type', 'registration_number', 'province', 'town', 'website', 'about']), $user);

        return back()->with('status', 'Saved.');
    }

    public function addSupervisor(Request $request): RedirectResponse
    {
        [$user, $p] = $this->partner($request);
        $this->partners->addSupervisor($p, $request->only(['name', 'job_title', 'work_phone']), $user);

        return back()->with('status', 'Supervisor added. Upload their ID and police clearance.');
    }

    public function removeSupervisor(Request $request, PartnerSupervisor $supervisor): RedirectResponse
    {
        [$user, $p] = $this->partner($request);
        $this->partners->removeSupervisor($p, $supervisor, $user);

        return back()->with('status', 'Supervisor removed.');
    }

    public function upload(Request $request, string $kind): RedirectResponse
    {
        [$user, $p] = $this->partner($request);
        $request->validate(['file' => ['required', 'file'], 'supervisor_id' => ['nullable', 'integer']]);
        $s = $request->filled('supervisor_id') ? PartnerSupervisor::query()->where('partner_id', $p->id)->findOrFail($request->integer('supervisor_id')) : null;
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);
        $this->partners->upload($p, $kind, $file, $s, $user);

        return back()->with('status', 'Uploaded.');
    }

    public function submit(Request $request): RedirectResponse
    {
        [$user, $p] = $this->partner($request);
        $this->partners->submit($p, $user);

        return back()->with('status', 'Application sent to Lumora.');
    }

    public function addColleague(Request $request): RedirectResponse
    {
        [$user, $p] = $this->partner($request);
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:190'], 'name' => ['required', 'string', 'max:120']]);
        $this->partners->addColleague($p, $data['email'], $data['name'], $user);

        return back()->with('status', 'Colleague added. They sign in with their email.');
    }

    public function saveListing(Request $request, ?Opportunity $listing = null): RedirectResponse
    {
        [$user, $p] = $this->partner($request);
        $o = $this->partners->saveListing($p, $listing, $request->all(), $user);
        if ($request->boolean('send')) {
            $this->partners->sendListing($p, $o, $user);

            return back()->with('status', 'Listing sent to Lumora for checking.');
        }

        return back()->with('status', 'Listing saved.');
    }

    public function closeListing(Request $request, Opportunity $listing): RedirectResponse
    {
        [$user, $p] = $this->partner($request);
        $this->partners->closeListing($p, $listing, $user);

        return back()->with('status', 'Listing closed.');
    }

    /** Sprint 21B: shortlist, offer (with practical details for the parent) or not this time. */
    public function decide(Request $request, OpportunityApplication $application, Placements $placements): RedirectResponse
    {
        [$user, $p] = $this->partner($request);
        $data = $request->validate(['decision' => ['required', 'in:shortlist,offer,not_selected'], 'note' => ['nullable', 'string', 'max:1000']]);
        $placements->hostDecide($p, $application, $data['decision'], $data['note'] ?? null, $user);

        return back()->with('status', ['shortlist' => 'Shortlisted.', 'offer' => 'Place offered. The parent has the details and will accept or decline.', 'not_selected' => 'The learner has been told, kindly.'][$data['decision']]);
    }

    /** @return array{0: User, 1: Partner} */
    private function partner(Request $request): array
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return [$user, $this->partners->ensure($user)];
    }
}
