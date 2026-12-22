<?php

declare(strict_types=1);

namespace App\Domain\Partners;

use App\Domain\Cv\DigitalCv;
use App\Domain\Family\Approvals;
use App\Domain\Lessons\Mentoring;
use App\Domain\Notifications\Notifier;
use App\Domain\Platform\PlatformSettings;
use App\Models\Career;
use App\Models\LearnerProfile;
use App\Models\Opportunity;
use App\Models\OpportunityApplication;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Job shadowing and internship applications (Sprint 21B).
 *
 * Learners see live listings they are old enough for, ranked by their saved
 * careers and Strength Map (S21-5). Every application a learner makes waits
 * for the parent; the host sees first name, grade, province, the motivation
 * and, if chosen, the CV without contact details. The host shortlists,
 * offers or says not this time; an offer goes to the parent with the
 * practical details, and the parent accepts or declines (S21-6).
 */
final class Placements
{
    /** Where an application can still be withdrawn by the family. */
    public const OPEN = ['awaiting_parent', 'sent', 'shortlisted', 'offered'];

    public function __construct(private readonly Notifier $notifier, private readonly Partners $partners, private readonly PlatformSettings $settings) {}

    public function minAge(): int
    {
        return min($this->settings->int('shadowing_min_age'), $this->settings->int('internship_min_age'));
    }

    public function allowed(LearnerProfile $learner): bool
    {
        return $learner->age() >= $this->minAge() && $learner->age() <= 18;
    }

    public function eligible(LearnerProfile $learner, Opportunity $o): bool
    {
        $age = $learner->age();

        return $o->status === 'published' && $o->closes_on !== null && ! $o->closes_on->isPast() && $o->partner?->status === 'approved'
            && $age >= (int) $o->min_age && $age <= (int) ($o->max_age ?? 18)
            && ($o->grades === null || $o->grades === [] || in_array((string) $learner->grade?->code, $o->grades, true));
    }

    /**
     * @param  array{type?: string|null, career?: string|null}  $f
     * @return array{listings: list<array<string, mixed>>, applications: list<array<string, mixed>>}
     */
    public function forLearner(LearnerProfile $learner, array $f, bool $parent): array
    {
        $saved = DB::table('saved_careers')->join('careers', 'careers.id', '=', 'saved_careers.career_id')->where('learner_profile_id', $learner->id)->pluck('careers.slug')->map(fn ($s): string => (string) $s)->all();
        $top = app(Mentoring::class)->topAreas($learner);
        $mine = OpportunityApplication::query()->where('learner_profile_id', $learner->id)->get()->keyBy('opportunity_id');
        $q = Opportunity::query()->with('partner')->where('status', 'published')->whereDate('closes_on', '>=', today());
        if (($f['type'] ?? null) !== null) {
            $q->where('type', $f['type']);
        }
        if (($f['career'] ?? null) !== null) {
            $q->whereJsonContains('careers', $f['career']);
        }
        $listings = $q->limit(200)->get()->filter(fn (Opportunity $o): bool => $this->eligible($learner, $o))->map(function (Opportunity $o) use ($saved, $top, $mine, $learner): array {
            $careers = $o->careers ?? [];
            $savedHit = array_values(array_intersect($careers, $saved));
            $areas = Career::query()->whereIn('slug', $careers)->pluck('strengths')->flatten()->map(fn ($a): string => (string) $a)->unique()->all();
            $areaHit = array_values(array_intersect($top, $areas));
            $score = count($savedHit) * 20 + count($areaHit) * 5 + ($o->province === $this->province($learner) ? 3 : 0);
            $app = $mine->get($o->id);

            return $this->partners->listingView($o, false) + ['match' => $score, 'why_careers' => Career::query()->whereIn('slug', $savedHit)->pluck('title')->map(fn ($t): string => (string) $t)->all(),
                'application' => $app !== null ? ['uuid' => $app->uuid, 'status' => $app->status] : null];
        })->sortByDesc('match')->values()->all();

        $applications = OpportunityApplication::query()->with('opportunity.partner', 'opportunity.supervisor')->where('learner_profile_id', $learner->id)->latest('updated_at')->get()
            ->map(fn (OpportunityApplication $a): array => $this->familyView($a, $parent))->all();

        return ['listings' => $listings, 'applications' => $applications];
    }

    public function apply(LearnerProfile $learner, User $by, bool $byLearner, Opportunity $o, string $motivation, bool $shareCv): OpportunityApplication
    {
        if (! $this->eligible($learner, $o)) {
            throw ValidationException::withMessages(['listing' => 'This isn’t open to you right now.']);
        }
        $motivation = trim($motivation);
        if (mb_strlen($motivation) < 30) {
            throw ValidationException::withMessages(['motivation' => 'Tell the host a little more: why this, and what you hope to learn (at least 30 characters).']);
        }
        $existing = OpportunityApplication::query()->where('opportunity_id', $o->id)->where('learner_profile_id', $learner->id)->first();
        if ($existing !== null && $existing->status !== 'withdrawn') {
            throw ValidationException::withMessages(['listing' => 'You’ve already applied for this.']);
        }
        $cv = null;
        if ($shareCv && app(DigitalCv::class)->allowed($learner)) {
            $cv = app(DigitalCv::class)->document($learner);
            unset($cv['contact_email']); // no contact details reach the host
        }
        $a = $existing ?? new OpportunityApplication(['opportunity_id' => $o->id, 'learner_profile_id' => $learner->id]);
        $a->fill(['motivation' => mb_substr($motivation, 0, 1000), 'cv' => $cv, 'status' => $byLearner ? 'awaiting_parent' : 'sent', 'sent_at' => $byLearner ? null : now(),
            'host_note' => null, 'offer_note' => null, 'decided_at' => null])->save();
        if ($byLearner) {
            $approval = app(Approvals::class)->request($learner, $by, 'opportunity', ['application' => $a->uuid, 'title' => $o->title, 'organisation' => $o->organisation]);
            $a->forceFill(['approval_uuid' => $approval->uuid])->save();
        } else {
            $this->sent($a);
        }
        activity('placements')->causedBy($by)->performedOn($a)->event('application_made')->log('Application made');

        return $a->refresh();
    }

    /** The parent's answer to an application (from Approvals). */
    public function parentDecided(string $uuid, bool $approve): void
    {
        $a = OpportunityApplication::query()->where('uuid', $uuid)->first();
        if ($a === null || $a->status !== 'awaiting_parent') {
            return;
        }
        $open = $this->eligible($a->learner, $a->opportunity);
        $a->forceFill(['status' => $approve && $open ? 'sent' : 'withdrawn', 'sent_at' => $approve && $open ? now() : null])->save();
        if ($approve && $open) {
            $this->sent($a);
        }
    }

    public function withdraw(LearnerProfile $learner, OpportunityApplication $a, User $by): void
    {
        abort_unless($a->learner_profile_id === $learner->id, 404);
        if (! in_array($a->status, self::OPEN, true)) {
            throw ValidationException::withMessages(['application' => 'This application can’t be withdrawn now.']);
        }
        $a->forceFill(['status' => 'withdrawn', 'decided_at' => now()])->save();
        activity('placements')->causedBy($by)->performedOn($a)->event('application_withdrawn')->log('Application withdrawn');
    }

    /** The parent accepts or declines an offered place. */
    public function answerOffer(LearnerProfile $learner, OpportunityApplication $a, User $parent, bool $accept): void
    {
        abort_unless($a->learner_profile_id === $learner->id && $learner->guardian_user_id === $parent->id, 404);
        if ($a->status !== 'offered') {
            throw ValidationException::withMessages(['application' => 'There is no offer to answer.']);
        }
        $a->forceFill(['status' => $accept ? 'accepted' : 'declined', 'decided_at' => now()])->save();
        activity('placements')->causedBy($parent)->performedOn($a)->event($accept ? 'offer_accepted' : 'offer_declined')->log('Offer answered');
        $o = $a->opportunity;
        $this->notifier->send($a->learner, 'partner', ['title' => $accept ? "You’re going to {$o->organisation}!" : "You won’t be going to {$o->organisation}", 'body' => $accept ? 'Your grown-up has the details.' : 'Your grown-up declined the place.', 'url' => '/learn/opportunities']);
        if ($o->partner !== null) {
            $this->tellHost($o->partner, $accept ? "{$a->learner->first_name} accepted a place on “{$o->title}”" : "{$a->learner->first_name} declined a place on “{$o->title}”", $accept ? 'The parent has your address, times and supervisor details.' : 'You can offer the place to someone else.');
        }
    }

    /**
     * The host's list of applications for its listings (sent and later only).
     *
     * @return list<array<string, mixed>>
     */
    public function forHost(Partner $p): array
    {
        return OpportunityApplication::query()->with(['learner.grade', 'opportunity'])->whereIn('opportunity_id', $p->opportunities()->pluck('id'))->whereNotIn('status', ['awaiting_parent'])
            ->latest('sent_at')->get()->map(fn (OpportunityApplication $a): array => [
                'uuid' => $a->uuid, 'listing' => $a->opportunity->uuid, 'listing_title' => $a->opportunity->title, 'status' => $a->status, 'sent_at' => $a->sent_at?->toIso8601String(),
                'first_name' => $a->learner->first_name, 'grade' => (string) $a->learner->grade?->code, 'age' => $a->learner->age(), 'province' => $this->province($a->learner),
                'motivation' => $a->motivation, 'cv' => $a->cv, 'host_note' => $a->host_note, 'offer_note' => $a->offer_note,
            ])->all();
    }

    public function hostDecide(Partner $p, OpportunityApplication $a, string $decision, ?string $note, User $by): void
    {
        $o = $a->opportunity;
        abort_unless($o->partner_id === $p->id && $p->status === 'approved', 404);
        $allowed = ['shortlist' => ['sent'], 'offer' => ['sent', 'shortlisted'], 'not_selected' => ['sent', 'shortlisted', 'offered']];
        if (! in_array($a->status, $allowed[$decision] ?? [], true)) {
            throw ValidationException::withMessages(['decision' => 'That step isn’t possible for this application now.']);
        }
        if ($decision === 'offer') {
            if (blank($note)) {
                throw ValidationException::withMessages(['note' => 'Add the practical details for the parent: when and where to arrive, and anything else they need.']);
            }
            $taken = OpportunityApplication::query()->where('opportunity_id', $o->id)->whereIn('status', ['offered', 'accepted'])->count();
            if ($taken >= (int) $o->places) {
                throw ValidationException::withMessages(['decision' => 'All places are offered or taken.']);
            }
        }
        $status = ['shortlist' => 'shortlisted', 'offer' => 'offered', 'not_selected' => 'not_selected'][$decision];
        $a->forceFill(['status' => $status] + ($decision === 'offer' ? ['offer_note' => mb_substr(trim((string) $note), 0, 1000)] : ['host_note' => $note !== null ? mb_substr(trim($note), 0, 1000) : $a->host_note]))->save();
        activity('placements')->causedBy($by)->performedOn($a)->withProperties(['decision' => $decision])->event('application_'.$status)->log('Application '.$status);
        $l = $a->learner;
        $msg = match ($status) {
            'shortlisted' => ["You’re on the shortlist for “{$o->title}”", "{$o->organisation} liked your application."],
            'offered' => ["{$o->organisation} offered you a place!", 'Your grown-up has the details and needs to accept.'],
            default => ["“{$o->title}”: not this time", 'Thank you for applying. Keep going: there are more opportunities on Lumora.'],
        };
        $this->notifier->send($l, 'partner', ['title' => $msg[0], 'body' => $msg[1], 'url' => '/learn/opportunities']);
        if ($l->guardian !== null) {
            $this->notifier->send($l->guardian, 'partner', ['title' => $status === 'offered' ? "{$l->first_name} is offered a place: {$o->title}" : "{$l->first_name}: {$msg[0]}",
                'body' => $status === 'offered' ? 'See the address, dates and supervisor, and accept or decline.' : $msg[1], 'url' => "/parent/children/{$l->uuid}"]);
        }
    }

    /** @return array<string, mixed> */
    public function familyView(OpportunityApplication $a, bool $parent): array
    {
        $o = $a->opportunity;
        $details = $parent && in_array($a->status, ['offered', 'accepted'], true) ? [
            'address' => $o->virtual ? 'Online in the Lumora room' : $o->address, 'supervisor' => $o->supervisor?->name, 'supervisor_title' => $o->supervisor?->job_title, 'work_phone' => $o->supervisor?->work_phone,
            'offer_note' => $a->offer_note,
        ] : null;

        return ['uuid' => $a->uuid, 'status' => $a->status, 'motivation' => $a->motivation, 'shared_cv' => $a->cv !== null, 'sent_at' => $a->sent_at?->toIso8601String(),
            'host_note' => in_array($a->status, ['not_selected'], true) ? $a->host_note : null, 'listing' => $this->partners->listingView($o, false), 'details' => $details];
    }

    private function sent(OpportunityApplication $a): void
    {
        $o = $a->opportunity;
        if ($o->partner !== null) {
            $this->tellHost($o->partner, "New application for “{$o->title}”", "From {$a->learner->first_name}, Grade ".(string) $a->learner->grade?->code.'.');
        }
        if ($a->learner->guardian !== null) {
            $this->notifier->send($a->learner->guardian, 'partner', ['title' => "{$a->learner->first_name}’s application was sent", 'body' => "{$o->organisation} will review it. You’ll hear at each step.", 'url' => "/parent/children/{$a->learner->uuid}"]);
        }
    }

    private function tellHost(Partner $p, string $title, string $body): void
    {
        foreach ($p->users()->get() as $u) {
            $this->notifier->send($u, 'partner', ['title' => $title, 'body' => $body, 'url' => '/host']);
        }
    }

    private function province(LearnerProfile $learner): ?string
    {
        $v = DB::table('school_learners')->join('schools', 'schools.id', '=', 'school_learners.school_id')->where('school_learners.learner_profile_id', $learner->id)->whereNull('school_learners.left_at')->value('schools.province');

        return $v !== null ? (string) $v : null;
    }
}
