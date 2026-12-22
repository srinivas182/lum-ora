<?php

declare(strict_types=1);

namespace App\Domain\Partners;

use App\Domain\Access\Role;
use App\Domain\Notifications\Notifier;
use App\Domain\Platform\PlatformSettings;
use App\Models\Career;
use App\Models\Opportunity;
use App\Models\Partner;
use App\Models\PartnerDocument;
use App\Models\PartnerSupervisor;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Partner organisations (Sprint 21A).
 *
 * A partner signs up, describes the organisation, names the supervisors who
 * will meet learners and uploads documents for both (S21-2). HQ accepts or
 * rejects each document and supervisor and approves the partner. An approved
 * partner writes listings that must follow the safety rules (S21-3); HQ
 * reviews each listing before learners see it (S21-4).
 */
final class Partners
{
    public const TYPES = ['company' => 'Company', 'ngo' => 'Non-profit (NPO/NGO)', 'government' => 'Government or SOE', 'school' => 'School, college or university'];

    public const ORG_DOCUMENTS = [
        'registration' => 'Registration certificate (CIPC, NPO or other)',
        'address' => 'Proof of the workplace address',
        'safety_agreement' => 'Signed Lumora safety agreement',
    ];

    public const SUPERVISOR_DOCUMENTS = [
        'id_document' => 'ID or passport',
        'police_clearance' => 'Police clearance (SAPS) not older than 6 months',
    ];

    public const EDITABLE = ['draft', 'changes_requested'];

    public const LISTING_TYPES = ['job_shadowing' => 'Job shadowing', 'internship' => 'Internship'];

    public const MAX_DAYS = 10;

    public const DAY_START = '07:00';

    public const DAY_END = '17:00';

    private const MAX_BYTES = 8 * 1024 * 1024;

    public function __construct(private readonly Notifier $notifier, private readonly PlatformSettings $settings) {}

    public function forUser(User $user): ?Partner
    {
        return Partner::query()->whereHas('users', fn ($q) => $q->where('users.id', $user->id))->first();
    }

    /** The partner a host user belongs to, created as a draft for the first person who signs up. */
    public function ensure(User $user): Partner
    {
        return $this->forUser($user) ?? DB::transaction(function () use ($user): Partner {
            $p = Partner::query()->create(['name' => '', 'type' => 'company', 'status' => 'draft']);
            $p->users()->attach($user->id, ['role' => 'owner']);

            return $p;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function saveProfile(Partner $p, array $data, User $by): void
    {
        $this->editable($p);
        $v = Validator::make($data, [
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::in(array_keys(self::TYPES))],
            'registration_number' => ['nullable', 'string', 'max:40'],
            'province' => ['required', Rule::in(array_keys((array) config('lumora.provinces')))],
            'town' => ['required', 'string', 'max:80'],
            'website' => ['nullable', 'url:https,http', 'max:190'],
            'about' => ['nullable', 'string', 'max:1200'],
        ])->validate();
        $p->forceFill($v)->save();
        activity('partners')->causedBy($by)->performedOn($p)->event('partner_profile_saved')->log('Partner profile saved');
    }

    /** @param  array<string, mixed>  $data */
    public function addSupervisor(Partner $p, array $data, User $by): PartnerSupervisor
    {
        if (! in_array($p->status, [...self::EDITABLE, 'approved'], true)) {
            throw ValidationException::withMessages(['supervisor' => 'Supervisors can be added while you prepare the application, or once you are approved.']);
        }
        $v = Validator::make($data, ['name' => ['required', 'string', 'max:120'], 'job_title' => ['nullable', 'string', 'max:120'], 'work_phone' => ['required', 'string', 'regex:/^[0-9 +()-]{9,20}$/']])->validate();
        if ($p->supervisors()->count() >= 20) {
            throw ValidationException::withMessages(['supervisor' => 'At most 20 supervisors.']);
        }
        $s = $p->supervisors()->create($v + ['status' => 'pending']);
        activity('partners')->causedBy($by)->performedOn($p)->withProperties(['supervisor' => $s->id])->event('supervisor_added')->log('Supervisor added');

        return $s;
    }

    public function removeSupervisor(Partner $p, PartnerSupervisor $s, User $by): void
    {
        abort_unless($s->partner_id === $p->id, 404);
        if (Opportunity::query()->where('partner_supervisor_id', $s->id)->where('status', 'published')->exists()) {
            throw ValidationException::withMessages(['supervisor' => 'This supervisor is on a live listing. Change or close the listing first.']);
        }
        foreach (PartnerDocument::query()->where('partner_supervisor_id', $s->id)->get() as $d) {
            Storage::disk('local')->delete($d->path);
        }
        $s->delete();
        activity('partners')->causedBy($by)->performedOn($p)->event('supervisor_removed')->log('Supervisor removed');
    }

    public function upload(Partner $p, string $kind, UploadedFile $file, ?PartnerSupervisor $s, User $by): PartnerDocument
    {
        $allowed = $s === null ? self::ORG_DOCUMENTS : self::SUPERVISOR_DOCUMENTS;
        if (! array_key_exists($kind, $allowed) || ($s !== null && $s->partner_id !== $p->id)) {
            abort(404);
        }
        // Supervisors of an approved partner may still be added and checked; organisation documents are locked once sent.
        if ($s === null ? ! in_array($p->status, self::EDITABLE, true) : ($s->status === 'approved' || ! in_array($p->status, [...self::EDITABLE, 'approved'], true))) {
            throw ValidationException::withMessages(['file' => 'This document is with Lumora. You can change it if we ask.']);
        }
        Validator::make(['file' => $file], ['file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.(self::MAX_BYTES / 1024)]])->validate();
        $path = "partners/{$p->id}/{$kind}-".Str::uuid().'.enc';
        Storage::disk('local')->put($path, Crypt::encryptString((string) file_get_contents($file->getRealPath())));
        $old = PartnerDocument::query()->where('partner_id', $p->id)->where('partner_supervisor_id', $s?->id)->where('kind', $kind)->first();
        if ($old !== null) {
            Storage::disk('local')->delete($old->path);
            $old->delete();
        }
        $doc = PartnerDocument::query()->create(['partner_id' => $p->id, 'partner_supervisor_id' => $s?->id, 'kind' => $kind, 'path' => $path, 'original_name' => mb_substr($file->getClientOriginalName(), 0, 191),
            'mime' => (string) $file->getMimeType(), 'size' => (int) $file->getSize(), 'status' => 'pending']);
        if ($s !== null && $s->status === 'rejected') {
            $s->forceFill(['status' => 'pending'])->save();
        }
        activity('partners')->causedBy($by)->performedOn($p)->withProperties(['kind' => $kind, 'supervisor' => $s?->id])->event('partner_document_uploaded')->log('Partner document uploaded');

        return $doc;
    }

    public function contents(PartnerDocument $doc): string
    {
        return Crypt::decryptString((string) Storage::disk('local')->get($doc->path));
    }

    /** @return list<string> */
    public function missing(Partner $p): array
    {
        $missing = [];
        foreach (['name' => 'Organisation name', 'province' => 'Province', 'town' => 'Town or city'] as $k => $label) {
            if (blank($p->getAttribute($k))) {
                $missing[] = $label;
            }
        }
        $have = PartnerDocument::query()->where('partner_id', $p->id)->whereNull('partner_supervisor_id')->where('status', '!=', 'rejected')->pluck('kind')->all();
        foreach (self::ORG_DOCUMENTS as $k => $label) {
            if (! in_array($k, $have, true)) {
                $missing[] = $label;
            }
        }
        $complete = $p->supervisors()->get()->filter(fn (PartnerSupervisor $s): bool => PartnerDocument::query()->where('partner_supervisor_id', $s->id)->where('status', '!=', 'rejected')->count() >= count(self::SUPERVISOR_DOCUMENTS));
        if ($complete->isEmpty()) {
            $missing[] = 'At least one supervisor with ID and police clearance';
        }

        return $missing;
    }

    public function submit(Partner $p, User $by): void
    {
        $this->editable($p);
        if (($missing = $this->missing($p)) !== []) {
            throw ValidationException::withMessages(['submit' => 'Still needed: '.implode(', ', $missing).'.']);
        }
        $p->forceFill(['status' => 'submitted', 'submitted_at' => now()])->save();
        activity('partners')->causedBy($by)->performedOn($p)->event('partner_submitted')->log('Partner application sent');
        $this->tell($p, 'Application received', 'Thank you. The Lumora team will check your documents and supervisors, usually within 5 working days.');
    }

    public function addColleague(Partner $p, string $email, string $name, User $by): User
    {
        $email = mb_strtolower(trim($email));
        $user = User::query()->where('email', $email)->first();
        if ($user !== null && ($this->forUser($user) !== null || $user->hasAnyRole([...Role::staffValues(), Role::Parent->value, Role::Teacher->value, Role::Mentor->value]))) {
            throw ValidationException::withMessages(['email' => 'This email already has another Lumora account. Use a work email.']);
        }
        if ($p->users()->count() >= 10) {
            throw ValidationException::withMessages(['email' => 'At most 10 people per partner.']);
        }
        $user ??= User::query()->create(['name' => $name, 'email' => $email, 'password' => Str::random(40), 'status' => 'active', 'email_verified_at' => now()]);
        $user->assignRole(Role::Host->value);
        $p->users()->attach($user->id, ['role' => 'staff']);
        $this->notifier->send($user, 'partner', ['title' => "You’ve been added to {$p->name} on Lumora", 'body' => 'Sign in with this email to manage job shadowing and internships.', 'url' => '/host']);
        activity('partners')->causedBy($by)->performedOn($p)->withProperties(['user' => $user->id])->event('partner_colleague_added')->log('Colleague added');

        return $user;
    }

    // ---- HQ ----

    public function reviewDocument(PartnerDocument $doc, string $status, ?string $note, User $by): void
    {
        $doc->forceFill(['status' => $status, 'note' => $note, 'reviewed_by_user_id' => $by->id, 'reviewed_at' => now()])->save();
        activity('partners')->causedBy($by)->withProperties(['document' => $doc->id, 'kind' => $doc->kind, 'status' => $status])->event('partner_document_reviewed')->log('Partner document reviewed');
    }

    public function reviewSupervisor(PartnerSupervisor $s, string $status, User $by): void
    {
        if ($status === 'approved') {
            $accepted = PartnerDocument::query()->where('partner_supervisor_id', $s->id)->where('status', 'accepted')->count();
            if ($accepted < count(self::SUPERVISOR_DOCUMENTS)) {
                throw ValidationException::withMessages(['supervisor' => 'Accept the ID and police clearance first.']);
            }
        }
        $s->forceFill(['status' => $status])->save();
        activity('partners')->causedBy($by)->performedOn($s->partner)->withProperties(['supervisor' => $s->id, 'status' => $status])->event('supervisor_reviewed')->log('Supervisor reviewed');
        if ($s->partner->status === 'approved') {
            $this->tell($s->partner, $status === 'approved' ? "{$s->name} is approved as a supervisor" : "{$s->name} wasn’t approved as a supervisor", $status === 'approved' ? 'They can now be named on listings.' : 'Check the documents in the Host portal.');
        }
    }

    public function decide(Partner $p, string $decision, ?string $note, User $by): void
    {
        $status = match ($decision) {
            'approve' => 'approved', 'changes' => 'changes_requested', 'reject' => 'rejected', 'suspend' => 'suspended',
            default => throw ValidationException::withMessages(['decision' => 'Unknown decision.']),
        };
        if ($decision === 'approve') {
            $accepted = PartnerDocument::query()->where('partner_id', $p->id)->whereNull('partner_supervisor_id')->where('status', 'accepted')->pluck('kind')->all();
            if (array_diff(array_keys(self::ORG_DOCUMENTS), $accepted) !== []) {
                throw ValidationException::withMessages(['decision' => 'Accept every organisation document first.']);
            }
            if (! $p->supervisors()->where('status', 'approved')->exists()) {
                throw ValidationException::withMessages(['decision' => 'Approve at least one supervisor first.']);
            }
        }
        if ($decision !== 'approve' && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Tell the partner what to change, or why.']);
        }
        $p->forceFill(['status' => $status, 'decided_at' => now(), 'decision_note' => $note])->save();
        if ($status === 'suspended') {
            $p->opportunities()->where('status', 'published')->update(['status' => 'closed', 'updated_at' => now()]);
        }
        activity('partners')->causedBy($by)->performedOn($p)->withProperties(['decision' => $decision])->event('partner_decided')->log('Partner decision');
        [$title, $body] = match ($status) {
            'approved' => ['You’re approved to host on Lumora', 'Welcome! You can now publish job shadowing and internships. Lumora checks each listing before learners see it.'],
            'changes_requested' => ['Please update your application', (string) $note],
            'rejected' => ['Your application to host on Lumora', (string) $note],
            default => ['Hosting on Lumora is paused', (string) $note],
        };
        $this->tell($p, $title, $body);
    }

    // ---- Listings ----

    /** @param  array<string, mixed>  $data */
    public function saveListing(Partner $p, ?Opportunity $o, array $data, User $by): Opportunity
    {
        if ($p->status !== 'approved') {
            throw ValidationException::withMessages(['listing' => 'Listings open once Lumora approves your organisation.']);
        }
        if ($o !== null && ($o->partner_id !== $p->id)) {
            abort(404);
        }
        $type = (string) ($data['type'] ?? '');
        $min = $type === 'internship' ? $this->settings->int('internship_min_age') : $this->settings->int('shadowing_min_age');
        $v = Validator::make($data, [
            'type' => ['required', Rule::in(array_keys(self::LISTING_TYPES))],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['required', 'string', 'min:40', 'max:2000'],
            'careers' => ['present', 'array', 'max:4'], 'careers.*' => ['string', Rule::exists('careers', 'slug')->where('status', 'published')],
            'min_age' => ['required', 'integer', "min:{$min}", 'max:18'],
            'max_age' => ['required', 'integer', 'gte:min_age', 'max:18'],
            'grades' => ['array'], 'grades.*' => ['string', 'max:4'],
            'partner_supervisor_id' => ['required', 'integer', Rule::exists('partner_supervisors', 'id')->where('partner_id', $p->id)->where('status', 'approved')],
            'virtual' => ['boolean'],
            'province' => ['required', Rule::in(array_keys((array) config('lumora.provinces')))],
            'town' => ['required_unless:virtual,true', 'nullable', 'string', 'max:80'],
            'address' => ['required_unless:virtual,true', 'nullable', 'string', 'max:300'],
            'flexible' => ['boolean'],
            'starts_on' => ['required_unless:flexible,true', 'nullable', 'date', 'after:today'],
            'ends_on' => ['required_unless:flexible,true', 'nullable', 'date', 'after_or_equal:starts_on'],
            'days' => ['required', 'integer', 'between:1,'.self::MAX_DAYS],
            'day_start' => ['required', 'date_format:H:i'],
            'day_end' => ['required', 'date_format:H:i', 'after:day_start'],
            'places' => ['required', 'integer', 'between:1,50'],
            'closes_on' => ['required', 'date', 'after:today'],
            'bring' => ['nullable', 'string', 'max:500'],
        ], ['min_age.min' => "Lumora’s youngest age for this is {$min}.", 'partner_supervisor_id.exists' => 'Choose a supervisor Lumora has approved.'])->validate();
        // Safety rules (S21-3): daytime only, weekdays or school holidays, never overnight, at most 10 days.
        if ($v['day_start'] < self::DAY_START || $v['day_end'] > self::DAY_END) {
            throw ValidationException::withMessages(['day_start' => 'Placements are daytime only, between 07:00 and 17:00.']);
        }
        if (! ($v['flexible'] ?? false)) {
            $start = Carbon::parse((string) $v['starts_on']);
            $end = Carbon::parse((string) $v['ends_on']);
            if ($start->diffInDays($end) + 1 > 21) {
                throw ValidationException::withMessages(['ends_on' => 'Keep the dates within 3 weeks.']);
            }
            if (Carbon::parse((string) $v['closes_on'])->gt($start)) {
                throw ValidationException::withMessages(['closes_on' => 'Applications must close before the start date.']);
            }
        }
        $o ??= new Opportunity(['partner_id' => $p->id, 'status' => 'draft']);
        if ($o->status === 'published') {
            $o->status = 'in_review'; // a changed live listing is checked again
        }
        $o->fill([
            'type' => $v['type'], 'title' => $v['title'], 'organisation' => $p->name, 'description' => $v['description'], 'careers' => array_values(array_unique($v['careers'])),
            'min_age' => $v['min_age'], 'max_age' => $v['max_age'], 'grades' => array_values($v['grades'] ?? []) ?: null, 'partner_supervisor_id' => $v['partner_supervisor_id'],
            'virtual' => (bool) ($v['virtual'] ?? false), 'province' => $v['province'], 'town' => ($v['virtual'] ?? false) ? null : $v['town'], 'address' => ($v['virtual'] ?? false) ? null : $v['address'],
            'flexible' => (bool) ($v['flexible'] ?? false), 'starts_on' => ($v['flexible'] ?? false) ? null : $v['starts_on'], 'ends_on' => ($v['flexible'] ?? false) ? null : $v['ends_on'],
            'days' => $v['days'], 'day_start' => $v['day_start'], 'day_end' => $v['day_end'], 'places' => $v['places'], 'closes_on' => $v['closes_on'], 'bring' => $v['bring'] ?? null,
        ])->save();
        activity('partners')->causedBy($by)->performedOn($o)->event('listing_saved')->log('Listing saved');

        return $o;
    }

    public function sendListing(Partner $p, Opportunity $o, User $by): void
    {
        abort_unless($o->partner_id === $p->id, 404);
        if (! in_array($o->status, ['draft', 'changes_requested'], true)) {
            throw ValidationException::withMessages(['listing' => 'This listing is already with Lumora or live.']);
        }
        $o->forceFill(['status' => 'in_review'])->save();
        activity('partners')->causedBy($by)->performedOn($o)->event('listing_sent')->log('Listing sent for review');
    }

    public function closeListing(Partner $p, Opportunity $o, User $by): void
    {
        abort_unless($o->partner_id === $p->id, 404);
        $o->forceFill(['status' => 'closed'])->save();
        activity('partners')->causedBy($by)->performedOn($o)->event('listing_closed')->log('Listing closed');
    }

    public function reviewListing(Opportunity $o, string $decision, ?string $note, User $by): void
    {
        $p = $o->partner ?? abort(404);
        if ($o->status !== 'in_review') {
            throw ValidationException::withMessages(['listing' => 'This listing isn’t waiting for review.']);
        }
        if ($decision === 'approve' && ($p->status !== 'approved' || $o->supervisor?->status !== 'approved')) {
            throw ValidationException::withMessages(['listing' => 'The partner and the supervisor must both be approved.']);
        }
        if ($decision !== 'approve' && blank($note)) {
            throw ValidationException::withMessages(['note' => 'Tell the partner what to change.']);
        }
        $o->forceFill($decision === 'approve' ? ['status' => 'published', 'published_at' => $o->published_at ?? now(), 'review_note' => null] : ['status' => 'changes_requested', 'review_note' => $note])->save();
        activity('partners')->causedBy($by)->performedOn($o)->withProperties(['decision' => $decision])->event('listing_reviewed')->log('Listing reviewed');
        $this->tell($p, $decision === 'approve' ? "“{$o->title}” is live" : "Please update “{$o->title}”", $decision === 'approve' ? 'Learners aged '.$o->min_age.'–'.$o->max_age.' can now apply.' : (string) $note);
    }

    /** @return array<string, mixed> */
    public function view(Partner $p, bool $forStaff = false): array
    {
        $docs = PartnerDocument::query()->where('partner_id', $p->id)->get();
        $doc = fn (?int $sup, string $kind, string $label): array => ['kind' => $kind, 'label' => $label] + (($d = $docs->first(fn (PartnerDocument $x): bool => $x->partner_supervisor_id === $sup && $x->kind === $kind)) !== null
            ? ['uploaded' => true, 'id' => $forStaff ? $d->id : null, 'name' => $d->original_name, 'status' => $d->status, 'note' => $d->note, 'at' => $d->created_at->toIso8601String()]
            : ['uploaded' => false, 'id' => null, 'name' => null, 'status' => null, 'note' => null, 'at' => null]);

        return [
            'uuid' => $p->uuid, 'name' => $p->name, 'type' => $p->type, 'registration_number' => $p->registration_number, 'province' => $p->province, 'town' => $p->town, 'website' => $p->website, 'about' => $p->about,
            'status' => $p->status, 'submitted_at' => $p->submitted_at?->toIso8601String(), 'decision_note' => $p->decision_note,
            'documents' => array_map(fn (string $k): array => $doc(null, $k, self::ORG_DOCUMENTS[$k]), array_keys(self::ORG_DOCUMENTS)),
            'supervisors' => $p->supervisors()->orderBy('id')->get()->map(fn (PartnerSupervisor $s): array => ['id' => $s->id, 'name' => $s->name, 'job_title' => $s->job_title, 'work_phone' => $s->work_phone, 'status' => $s->status,
                'documents' => array_map(fn (string $k): array => $doc($s->id, $k, self::SUPERVISOR_DOCUMENTS[$k]), array_keys(self::SUPERVISOR_DOCUMENTS))])->all(),
            'people' => $p->users()->get()->map(fn (User $u): array => ['name' => $u->name, 'email' => $u->email, 'role' => (string) $u->getRelationValue('pivot')?->getAttribute('role')])->all(),
            'missing' => $this->missing($p),
        ];
    }

    /** @return array<string, mixed> */
    public function listingView(Opportunity $o, bool $private = true): array
    {
        $careers = Career::query()->whereIn('slug', $o->careers ?? [])->get(['slug', 'title'])->map(fn (Career $c): array => ['slug' => $c->slug, 'title' => $c->title])->all();

        return ['uuid' => $o->uuid, 'type' => $o->type, 'title' => $o->title, 'organisation' => $o->organisation, 'description' => $o->description, 'careers' => $careers,
            'min_age' => $o->min_age, 'max_age' => $o->max_age, 'grades' => $o->grades ?? [], 'province' => $o->province, 'town' => $o->town, 'virtual' => $o->virtual,
            'flexible' => $o->flexible, 'starts_on' => $o->starts_on?->toDateString(), 'ends_on' => $o->ends_on?->toDateString(), 'days' => $o->days, 'day_start' => $o->day_start, 'day_end' => $o->day_end,
            'places' => $o->places, 'closes_on' => $o->closes_on?->toDateString(), 'bring' => $o->bring, 'status' => $o->status, 'review_note' => $o->review_note]
            + ($private ? ['address' => $o->address, 'partner_supervisor_id' => $o->partner_supervisor_id, 'supervisor' => $o->supervisor?->name] : []);
    }

    private function editable(Partner $p): void
    {
        if (! in_array($p->status, self::EDITABLE, true)) {
            throw ValidationException::withMessages(['partner' => 'Your application is with Lumora. You can change it if we ask for changes.']);
        }
    }

    private function tell(Partner $p, string $title, string $body): void
    {
        foreach ($p->users()->get() as $u) {
            $this->notifier->send($u, 'partner', ['title' => $title, 'body' => $body, 'url' => '/host']);
        }
    }
}
