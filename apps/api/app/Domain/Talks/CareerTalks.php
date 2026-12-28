<?php

declare(strict_types=1);

namespace App\Domain\Talks;

use App\Domain\Family\Approvals;
use App\Domain\Lessons\LessonRoom;
use App\Domain\Notifications\Notifier;
use App\Domain\Safety\TextScreen;
use App\Models\Career;
use App\Models\CareerTalk;
use App\Models\LearnerProfile;
use App\Models\TalkQuestion;
use App\Models\TalkRegistration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Career Talks (Sprint 22A).
 *
 * Watch-only webinars (S22-1): learners subscribe to the speaker's audio and
 * video and never publish anything; the speaker (private link, S22-2) and an
 * HQ moderator publish. Registration with parent approval under 13 and two
 * reminders (S22-3); questions are screened, then moderated (S22-4); the room
 * is recorded from the moment the speaker joins (S22-5).
 */
final class CareerTalks
{
    public const APPROVAL_AGE = 13;

    public const EARLY_MINUTES = 10;

    public const MAX_QUESTIONS = 3;

    public function __construct(private readonly LessonRoom $room, private readonly Notifier $notifier, private readonly TextScreen $screen) {}

    /**
     * HQ creates or updates a talk. Returns the speaker link token only when a new one is made (it is stored hashed).
     *
     * @param  array<string, mixed>  $data
     * @return array{0: CareerTalk, 1: ?string}
     */
    public function save(?CareerTalk $t, array $data, User $by): array
    {
        $t ??= new CareerTalk(['status' => 'draft', 'created_by_user_id' => $by->id]);
        if (in_array($t->status, ['ended', 'cancelled'], true)) {
            throw ValidationException::withMessages(['talk' => 'This talk has ended and can’t change.']);
        }
        $t->fill([
            'title' => $data['title'], 'about' => $data['about'], 'speaker_name' => $data['speaker_name'], 'speaker_title' => $data['speaker_title'] ?? null, 'speaker_org' => $data['speaker_org'] ?? null,
            'careers' => array_values(array_unique($data['careers'] ?? [])), 'age_from' => $data['age_from'], 'age_to' => $data['age_to'], 'starts_at' => $data['starts_at'], 'minutes' => $data['minutes'],
            'capacity' => $data['capacity'], 'status' => $data['status'] ?? $t->status,
        ]);
        $token = null;
        if ($t->speaker_token_hash === null) {
            $token = Str::random(48);
            $t->speaker_token_hash = hash('sha256', $token);
        }
        $t->save();
        activity('talks')->causedBy($by)->performedOn($t)->event('talk_saved')->log('Career Talk saved');

        return [$t, $token];
    }

    /** A new speaker link (the old one stops working). */
    public function newSpeakerLink(CareerTalk $t, User $by): string
    {
        $token = Str::random(48);
        $t->forceFill(['speaker_token_hash' => hash('sha256', $token)])->save();
        activity('talks')->causedBy($by)->performedOn($t)->event('speaker_link_renewed')->log('Speaker link renewed');

        return $token;
    }

    public function cancel(CareerTalk $t, User $by): void
    {
        $t->forceFill(['status' => 'cancelled'])->save();
        activity('talks')->causedBy($by)->performedOn($t)->event('talk_cancelled')->log('Career Talk cancelled');
        foreach ($t->registrations()->with('learner.guardian')->where('status', 'registered')->get() as $r) {
            $msg = ['title' => "“{$t->title}” is cancelled", 'body' => 'Sorry, this Career Talk won’t go ahead. Look out for new talks.', 'url' => '/learn/talks'];
            $this->notifier->send($r->learner, 'career_talk', $msg);
        }
    }

    public function byToken(string $token): ?CareerTalk
    {
        return strlen($token) < 40 ? null : CareerTalk::query()->where('speaker_token_hash', hash('sha256', $token))->whereNotIn('status', ['cancelled'])->first();
    }

    public function eligible(LearnerProfile $learner, CareerTalk $t): bool
    {
        $age = $learner->age();

        return $age >= $t->age_from && $age <= $t->age_to;
    }

    public function isOpen(CareerTalk $t): bool
    {
        return $t->status === 'scheduled' && now()->gte($t->starts_at->copy()->subMinutes(self::EARLY_MINUTES)) && now()->lt($t->endsAt()->addMinutes(15));
    }

    /** @return list<array<string, mixed>> */
    public function forLearner(LearnerProfile $learner): array
    {
        $mine = TalkRegistration::query()->where('learner_profile_id', $learner->id)->get()->keyBy('career_talk_id');
        $saved = DB::table('saved_careers')->join('careers', 'careers.id', '=', 'saved_careers.career_id')->where('learner_profile_id', $learner->id)->pluck('careers.slug')->map(fn ($s): string => (string) $s)->all();

        return CareerTalk::query()->whereIn('status', ['scheduled', 'ended'])->where('starts_at', '>', now()->subDays(120))->orderBy('starts_at')->get()
            ->filter(fn (CareerTalk $t): bool => $this->eligible($learner, $t) && ($t->status === 'scheduled' || ($t->recording_status === 'ready' && ! $t->recording_hidden)))
            ->map(fn (CareerTalk $t): array => $this->view($t, $mine->get($t->id)) + ['saved_match' => array_values(array_intersect($t->careers ?? [], $saved)) !== []])
            ->sortBy([['state_rank', 'asc'], ['saved_match', 'desc'], ['starts_at', 'asc']])->values()->all();
    }

    /** @return array<string, mixed> */
    public function view(CareerTalk $t, ?TalkRegistration $reg = null): array
    {
        $state = $t->status === 'cancelled' ? 'cancelled' : ($this->isOpen($t) ? 'live' : (now()->lt($t->starts_at) ? 'upcoming' : 'past'));
        $registered = (int) $t->registrations()->where('status', 'registered')->count();
        $sponsor = $this->sponsor('talk', $t->id);

        return ['uuid' => $t->uuid, 'title' => $t->title, 'about' => $t->about, 'speaker' => ['name' => $t->speaker_name, 'title' => $t->speaker_title, 'org' => $t->speaker_org],
            'careers' => Career::query()->whereIn('slug', $t->careers ?? [])->get(['slug', 'title'])->map(fn (Career $c): array => ['slug' => $c->slug, 'title' => $c->title])->all(),
            'age_from' => $t->age_from, 'age_to' => $t->age_to, 'starts_at' => $t->starts_at->toIso8601String(), 'minutes' => $t->minutes, 'state' => $state, 'state_rank' => ['live' => 0, 'upcoming' => 1, 'past' => 2, 'cancelled' => 3][$state],
            'full' => $registered >= $t->capacity, 'registration' => $reg?->status, 'recording' => $t->recording_status === 'ready' && ! $t->recording_hidden, 'sponsor' => $sponsor];
    }

    public function register(LearnerProfile $learner, CareerTalk $t, User $by, bool $byLearner): TalkRegistration
    {
        if ($t->status !== 'scheduled' || now()->gte($t->endsAt()) || ! $this->eligible($learner, $t)) {
            throw ValidationException::withMessages(['talk' => 'This talk isn’t open for you to join.']);
        }
        $existing = TalkRegistration::query()->where('career_talk_id', $t->id)->where('learner_profile_id', $learner->id)->first();
        if ($existing !== null && $existing->status !== 'cancelled') {
            return $existing;
        }
        if ($t->registrations()->where('status', 'registered')->count() >= $t->capacity) {
            throw ValidationException::withMessages(['talk' => 'This talk is full. The recording will be here afterwards.']);
        }
        $needsParent = $byLearner && $learner->age() < self::APPROVAL_AGE;
        $reg = $existing ?? new TalkRegistration(['career_talk_id' => $t->id, 'learner_profile_id' => $learner->id]);
        $reg->fill(['status' => $needsParent ? 'awaiting_parent' : 'registered'])->save();
        if ($needsParent) {
            $a = app(Approvals::class)->request($learner, $by, 'talk', ['talk' => $t->uuid, 'title' => $t->title]);
            $reg->forceFill(['approval_uuid' => $a->uuid])->save();
        } else {
            $this->registered($reg);
        }

        return $reg->refresh();
    }

    public function parentDecided(string $talkUuid, int $learnerId, bool $approve): void
    {
        $reg = TalkRegistration::query()->whereHas('talk', fn ($q) => $q->where('uuid', $talkUuid))->where('learner_profile_id', $learnerId)->where('status', 'awaiting_parent')->first();
        if ($reg === null) {
            return;
        }
        $reg->forceFill(['status' => $approve ? 'registered' : 'cancelled'])->save();
        if ($approve) {
            $this->registered($reg);
        }
    }

    public function unregister(LearnerProfile $learner, CareerTalk $t): void
    {
        TalkRegistration::query()->where('career_talk_id', $t->id)->where('learner_profile_id', $learner->id)->update(['status' => 'cancelled', 'updated_at' => now()]);
    }

    /**
     * A watch-only token for a registered learner (subscribe only: no camera, microphone or chat).
     *
     * @return array{url: string, token: string, room: string, ends_at: string}
     */
    public function joinLearner(LearnerProfile $learner, CareerTalk $t): array
    {
        $reg = TalkRegistration::query()->where('career_talk_id', $t->id)->where('learner_profile_id', $learner->id)->where('status', 'registered')->first();
        if ($reg === null) {
            throw ValidationException::withMessages(['talk' => 'Register for this talk first.']);
        }
        $lk = $this->ready($t);
        $reg->joined_at ??= now();
        $reg->save();
        $viewers = TalkRegistration::query()->where('career_talk_id', $t->id)->whereNotNull('joined_at')->count();
        if ($viewers > $t->peak_viewers) {
            $t->forceFill(['peak_viewers' => $viewers])->save();
        }

        return ['url' => $lk['url'], 'token' => $this->room->token($lk, 'viewer-'.$learner->id, $learner->first_name, ['room' => (string) $t->room, 'roomJoin' => true, 'canPublish' => false, 'canSubscribe' => true, 'canPublishData' => false, 'hidden' => true], 7200, json_encode(['role' => 'viewer']) ?: null),
            'room' => (string) $t->room, 'ends_at' => $t->endsAt()->toIso8601String()];
    }

    /**
     * The speaker or the HQ moderator: may publish camera, microphone and screen. The speaker joining starts the recording.
     *
     * @param  'speaker'|'moderator'  $who
     * @return array{url: string, token: string, room: string, ends_at: string}
     */
    public function joinHost(CareerTalk $t, string $who, string $name): array
    {
        $lk = $this->ready($t);
        if ($who === 'speaker' && $t->speaker_joined_at === null) {
            $t->forceFill(['speaker_joined_at' => now()])->save();
        }
        if ($who === 'speaker' && $t->egress_id === null) {
            $key = 'talk-recordings/'.$t->uuid.'.mp4';
            $egress = $this->room->startEgress((string) $t->room, $key, 'talk '.$t->uuid);
            if ($egress !== null) {
                $t->forceFill(['egress_id' => $egress, 'recording_key' => $key, 'recording_status' => 'recording'])->save();
            }
        }

        return ['url' => $lk['url'], 'token' => $this->room->token($lk, $who.'-'.$t->id, $name, ['room' => (string) $t->room, 'roomJoin' => true, 'canPublish' => true, 'canSubscribe' => true, 'canPublishData' => true], 7200, json_encode(['role' => $who]) ?: null),
            'room' => (string) $t->room, 'ends_at' => $t->endsAt()->toIso8601String()];
    }

    public function ask(LearnerProfile $learner, CareerTalk $t, string $text): TalkQuestion
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
        if (mb_strlen($text) < 5 || mb_strlen($text) > 200) {
            throw ValidationException::withMessages(['text' => 'Questions are 5 to 200 characters.']);
        }
        if (! TalkRegistration::query()->where('career_talk_id', $t->id)->where('learner_profile_id', $learner->id)->where('status', 'registered')->exists() || ! in_array($t->status, ['scheduled'], true) || now()->gte($t->endsAt())) {
            throw ValidationException::withMessages(['text' => 'Questions are open to registered learners until the talk ends.']);
        }
        if ($why = $this->screen->refuse($text)) {
            throw ValidationException::withMessages(['text' => $why]);
        }
        if (TalkQuestion::query()->where('career_talk_id', $t->id)->where('learner_profile_id', $learner->id)->count() >= self::MAX_QUESTIONS) {
            throw ValidationException::withMessages(['text' => 'You can ask up to 3 questions in a talk.']);
        }

        return TalkQuestion::query()->create(['career_talk_id' => $t->id, 'learner_profile_id' => $learner->id, 'text' => mb_substr($text, 0, 200), 'status' => 'pending']);
    }

    /** @param 'approved'|'rejected'|'answered' $status */
    public function moderate(TalkQuestion $q, string $status, ?User $by): void
    {
        $q->forceFill(['status' => $status] + ($by !== null ? ['moderated_by_user_id' => $by->id] : []))->save();
    }

    /**
     * Questions for a viewer (approved and answered, first names), the speaker (the same) or the moderator (all).
     *
     * @return list<array{id: int, text: string, first_name: string, status: string, mine: bool}>
     */
    public function questions(CareerTalk $t, string $for, ?int $learnerId = null): array
    {
        $q = TalkQuestion::query()->with('learner')->where('career_talk_id', $t->id)->orderBy('id');
        if ($for !== 'moderator') {
            $q->where(fn ($w) => $w->whereIn('status', ['approved', 'answered'])->when($learnerId !== null, fn ($w) => $w->orWhere('learner_profile_id', $learnerId)));
        }

        return $q->get()->map(fn (TalkQuestion $x): array => ['id' => $x->id, 'text' => $x->text, 'first_name' => $x->learner->first_name, 'status' => $x->status, 'mine' => $x->learner_profile_id === $learnerId])->all();
    }

    public function recordingUrl(CareerTalk $t): ?string
    {
        if ($t->recording_status !== 'ready' || $t->recording_hidden || $t->recording_key === null) {
            return null;
        }
        $url = $this->room->presign($t->recording_key);
        if ($url !== null) {
            $t->increment('recording_views');
        }

        return $url;
    }

    public function egressEnded(string $egressId, bool $ok): void
    {
        if ($egressId === '') {
            return;
        }
        $t = CareerTalk::query()->where('egress_id', $egressId)->first();
        $t?->forceFill(['recording_status' => $ok ? 'ready' : 'failed', 'status' => $t->status === 'scheduled' ? 'ended' : $t->status])->save();
    }

    /** Reminders 24 hours and 15 minutes before; ends talks that are over. Runs every 5 minutes. */
    public function tick(): int
    {
        $sent = 0;
        foreach (CareerTalk::query()->where('status', 'scheduled')->where('starts_at', '>', now())->where('starts_at', '<=', now()->addDay())->get() as $t) {
            $soon = $t->starts_at->lte(now()->addMinutes(15));
            if (($soon && $t->reminded_soon) || (! $soon && $t->reminded_day)) {
                continue;
            }
            foreach ($t->registrations()->with('learner')->where('status', 'registered')->get() as $r) {
                $this->notifier->send($r->learner, 'career_talk', ['title' => $soon ? "“{$t->title}” starts soon" : "Tomorrow: “{$t->title}”", 'body' => $soon ? 'The room is open. Tap to join and watch.' : 'Your Career Talk with '.$t->speaker_name.' is at '.$t->starts_at->setTimezone('Africa/Johannesburg')->format('H:i').'.', 'url' => '/learn/talks']);
                $sent++;
            }
            $t->forceFill($soon ? ['reminded_soon' => true, 'reminded_day' => true] : ['reminded_day' => true])->save();
        }
        CareerTalk::query()->where('status', 'scheduled')->where('starts_at', '<', now()->subHours(3))->update(['status' => 'ended', 'updated_at' => now()]);

        return $sent;
    }

    /** @return array{name: string, logo: ?string, website: ?string}|null "Brought to you by" (Sprint 22B) */
    public function sponsor(string $kind, int $id): ?array
    {
        if (! Schema::hasTable('sponsorships')) {
            return null;
        }
        $s = DB::table('sponsorships')->join('sponsors', 'sponsors.id', '=', 'sponsorships.sponsor_id')->where('sponsorships.kind', $kind)->where('sponsorships.ref_id', $id)
            ->where('sponsorships.status', '!=', 'cancelled')->where('sponsors.status', 'active')->first(['sponsors.name', 'sponsors.uuid', 'sponsors.logo_path', 'sponsors.website']);

        return $s === null ? null : ['name' => (string) $s->name, 'logo' => $s->logo_path !== null ? '/sponsors/'.$s->uuid.'/logo' : null, 'website' => $s->website !== null ? (string) $s->website : null];
    }

    /** @return array{url: string, api_key: string, api_secret: string} */
    private function ready(CareerTalk $t): array
    {
        $lk = $this->room->livekit() ?? throw ValidationException::withMessages(['talk' => 'Live talks are not switched on yet. Lumora has been told.']);
        if (! $this->isOpen($t)) {
            throw ValidationException::withMessages(['talk' => 'The room opens '.self::EARLY_MINUTES.' minutes before the talk starts.']);
        }
        if ($t->room === null) {
            $t->forceFill(['room' => 'talk-'.$t->uuid])->save();
        }

        return $lk;
    }

    private function registered(TalkRegistration $reg): void
    {
        $t = $reg->talk;
        $l = $reg->learner;
        $when = $t->starts_at->setTimezone('Africa/Johannesburg')->format('D j M, H:i');
        $this->notifier->send($l, 'career_talk', ['title' => "You’re registered: {$t->title}", 'body' => "{$when}. We’ll remind you the day before and 15 minutes before.", 'url' => '/learn/talks']);
        if ($l->guardian !== null) {
            $this->notifier->send($l->guardian, 'career_talk', ['title' => "{$l->first_name} registered for a Career Talk", 'body' => "“{$t->title}” with {$t->speaker_name}, {$when}. Learners watch and listen only; questions are checked by Lumora first.", 'url' => "/parent/children/{$l->uuid}"]);
        }
    }
}
