<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Progress\LearningDays;
use App\Jobs\DeliverNotification;
use App\Models\LearnerProfile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One way to tell a parent or a learner something (Sprint 6C, §5.1).
 *
 * For each channel the type allows and the person has on: urgent types
 * (safety) go at once; anything else waits until the family's quiet hours end
 * (default 20:00–07:00 SAST); learners get at most two outside messages a day.
 * In-app messages are always stored. Delivery is a queued job per channel.
 */
final class Notifier
{
    public const LEARNER_DAILY_CAP = 2;

    public const CHANNELS = ['in_app', 'push', 'whatsapp', 'email', 'sms'];

    /**
     * @param  array{title: string, body: string, title_zu?: string, body_zu?: string, url?: string, params?: list<string>, params_zu?: list<string>, buttons?: list<string>}  $message
     * @return list<string> uuids of the notifications created
     */
    public function send(User|LearnerProfile $to, string $type, array $message): array
    {
        $definition = DB::table('notification_types')->where('key', $type)->where('active', true)->first();
        if ($definition === null) {
            return [];
        }
        $isLearner = $to instanceof LearnerProfile;
        $language = $isLearner ? ($to->home_language === 'zu' ? 'zu' : 'en') : ($to->locale === 'zu' ? 'zu' : 'en');
        $title = $language === 'zu' && isset($message['title_zu']) ? $message['title_zu'] : $message['title'];
        $body = $language === 'zu' && isset($message['body_zu']) ? $message['body_zu'] : $message['body'];
        $family = $isLearner ? $to->guardian : $to;
        $now = CarbonImmutable::now();
        $quietUntil = (bool) $definition->urgent || $family === null ? null : $this->quietUntil($family, $now);
        $capped = $isLearner && ! (bool) $definition->urgent && $this->learnerSentToday($to) >= self::LEARNER_DAILY_CAP;

        $uuids = [];
        foreach ($this->channelsFor($to, $definition) as $channel) {
            $status = 'queued';
            $reason = null;
            if ($channel !== 'in_app' && $capped) {
                [$status, $reason] = ['skipped', 'daily cap'];
            } elseif ($channel !== 'in_app' && $quietUntil !== null) {
                [$status, $reason] = ['held', 'quiet hours'];
            }
            $uuid = (string) Str::uuid();
            $id = DB::table('notifications')->insertGetId([
                'uuid' => $uuid, 'user_id' => $isLearner ? null : $to->id, 'learner_profile_id' => $isLearner ? $to->id : null,
                'type' => $type, 'channel' => $channel, 'title' => mb_substr($title, 0, 120), 'body' => $body,
                'data' => json_encode(array_filter(['url' => $message['url'] ?? null, 'language' => $language,
                    'params' => $language === 'zu' && isset($message['params_zu']) ? $message['params_zu'] : ($message['params'] ?? null),
                    'buttons' => $message['buttons'] ?? null])), // Sprint 7D: WhatsApp quick-reply payloads
                'status' => $channel === 'in_app' ? 'sent' : $status, 'reason' => $reason,
                'send_after' => $status === 'held' ? $quietUntil : null, 'sent_at' => $channel === 'in_app' ? $now : null,
                'created_at' => $now, 'updated_at' => $now,
            ]);
            if ($channel !== 'in_app' && $status === 'queued') {
                DeliverNotification::dispatch($id);
            }
            $uuids[] = $uuid;
        }

        return $uuids;
    }

    /** Releases messages held for quiet hours (every 5 minutes). */
    public function releaseHeld(): int
    {
        $ids = DB::table('notifications')->where('status', 'held')->where('send_after', '<=', now())->pluck('id');
        foreach ($ids as $id) {
            DB::table('notifications')->where('id', $id)->update(['status' => 'queued', 'reason' => null, 'updated_at' => now()]);
            DeliverNotification::dispatch((int) $id);
        }

        return $ids->count();
    }

    /**
     * Channels on for this person and type: their own choice where they made one, else the type's defaults.
     * Types that can't be opted out of always use their defaults.
     *
     * @return list<string>
     */
    public function channelsFor(User|LearnerProfile $to, object $definition): array
    {
        $allowed = (array) json_decode((string) $definition->channels, true);
        $defaults = (array) json_decode((string) $definition->defaults, true);
        if (! (bool) $definition->can_opt_out) {
            return array_values(array_intersect($allowed, $defaults));
        }
        $prefs = DB::table('notification_preferences')->where('type', $definition->key)
            ->where($to instanceof LearnerProfile ? 'learner_profile_id' : 'user_id', $to->id)->pluck('enabled', 'channel');

        return array_values(array_filter($allowed, fn (string $c): bool => isset($prefs[$c]) ? (bool) $prefs[$c] : in_array($c, $defaults, true)));
    }

    /** End of the family's quiet hours if "now" is inside them, else null. */
    public function quietUntil(User $family, CarbonImmutable $now): ?CarbonImmutable
    {
        $local = $now->setTimezone(LearningDays::ZONE);
        [$sh, $sm] = array_map('intval', explode(':', $family->quiet_start ?? '20:00'));
        [$eh, $em] = array_map('intval', explode(':', $family->quiet_end ?? '07:00'));
        $minutes = $local->hour * 60 + $local->minute;
        $start = $sh * 60 + $sm;
        $end = $eh * 60 + $em;
        if ($start === $end) {
            return null; // quiet hours turned off
        }
        $inside = $start < $end ? ($minutes >= $start && $minutes < $end) : ($minutes >= $start || $minutes < $end);
        if (! $inside) {
            return null;
        }
        $until = $local->setTime($eh, $em);
        if ($until->lessThanOrEqualTo($local)) {
            $until = $until->addDay();
        }

        return $until->utc();
    }

    private function learnerSentToday(LearnerProfile $learner): int
    {
        return DB::table('notifications')->where('learner_profile_id', $learner->id)->where('channel', '!=', 'in_app')
            ->whereIn('status', ['queued', 'held', 'sent'])->where('created_at', '>=', now(LearningDays::ZONE)->startOfDay()->utc())
            ->distinct()->count('type');
    }
}
