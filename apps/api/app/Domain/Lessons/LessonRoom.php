<?php

declare(strict_types=1);

namespace App\Domain\Lessons;

use App\Domain\Integrations\IntegrationCategory;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Notifications\Notifier;
use App\Domain\Talks\CareerTalks;
use App\Models\IntegrationSetting;
use App\Models\Lesson;
use App\Support\AwsSigV4;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The live lesson room (Sprint 17C, S17-5): LiveKit video, a whiteboard over the
 * room's data channel, and recording through LiveKit Egress into Lumora's own
 * storage bucket. LiveKit is configured in HQ → Integrations, never in .env.
 *
 * Only the booked learner and teacher can join, from 10 minutes before the
 * start until the end. Tokens are short-lived and limited to the one room.
 */
final class LessonRoom
{
    public const EARLY_MINUTES = 10;

    private const TOKEN_TTL = 7200;

    public function __construct(
        private readonly IntegrationManager $integrations,
        private readonly HttpFactory $http,
        private readonly AwsSigV4 $signer,
        private readonly Notifier $notifier,
    ) {}

    /** @return array{url: string, api_key: string, api_secret: string}|null */
    public function livekit(): ?array
    {
        $s = IntegrationSetting::query()->where('provider', 'livekit')->where('enabled', true)->first();
        $c = $s->credentials ?? [];
        $url = trim((string) ($c['url'] ?? ''));
        $key = trim((string) ($c['api_key'] ?? ''));
        $secret = (string) ($c['api_secret'] ?? '');

        return $url !== '' && $key !== '' && $secret !== '' ? ['url' => rtrim($url, '/'), 'api_key' => $key, 'api_secret' => $secret] : null;
    }

    /** Recording needs LiveKit plus a storage bucket (HQ → Integrations → Storage). */
    public function recordingAvailable(): bool
    {
        return $this->livekit() !== null && $this->storage() !== null;
    }

    /** Whether the room is open for this lesson now (10 minutes before the start to the end). */
    public function isOpen(Lesson $l): bool
    {
        return $l->status === 'confirmed' && now()->gte($l->starts_at->copy()->subMinutes(self::EARLY_MINUTES)) && now()->lt($l->endsAt());
    }

    /**
     * Joins the booked learner or teacher to the lesson's room.
     *
     * @param  'learner'|'teacher'  $who
     * @return array{url: string, token: string, room: string, identity: string, recorded: bool, ends_at: string}
     */
    public function join(Lesson $l, string $who, string $name): array
    {
        $lk = $this->livekit() ?? throw ValidationException::withMessages(['room' => 'Live lessons are not switched on yet. Lumora has been told.']);
        if (! $this->isOpen($l)) {
            throw ValidationException::withMessages(['room' => 'The room opens '.self::EARLY_MINUTES.' minutes before the lesson starts and closes when it ends.']);
        }
        $room = $l->room ?? 'lesson-'.$l->uuid;
        $column = $who === 'teacher' ? 'teacher_joined_at' : 'learner_joined_at';
        $l->forceFill(['room' => $room] + ($l->{$column} === null ? [$column => now()] : []))->save();

        if ($l->egress_id === null && $l->learner_joined_at !== null && $l->teacher_joined_at !== null) {
            $this->startRecording($l);
        }

        $identity = $who.'-'.($who === 'teacher' ? $l->teacher_profile_id : $l->learner_profile_id);

        return [
            'url' => $lk['url'],
            'token' => $this->token($lk, $identity, $name, ['room' => $room, 'roomJoin' => true, 'canPublish' => true, 'canSubscribe' => true, 'canPublishData' => true], self::TOKEN_TTL, json_encode(['role' => $who]) ?: null),
            'room' => $room,
            'identity' => $identity,
            'recorded' => $this->recordingAvailable(),
            'ends_at' => $l->endsAt()->toIso8601String(),
        ];
    }

    /**
     * A LiveKit access token (HS256 JWT signed with the API secret).
     *
     * @param  array{url: string, api_key: string, api_secret: string}  $lk
     * @param  array<string, mixed>  $grant
     */
    public function token(array $lk, string $identity, string $name, array $grant, int $ttl = 600, ?string $metadata = null): string
    {
        $claims = array_filter(['iss' => $lk['api_key'], 'sub' => $identity, 'jti' => $identity, 'name' => $name, 'nbf' => now()->getTimestamp() - 10, 'exp' => now()->getTimestamp() + $ttl, 'video' => $grant, 'metadata' => $metadata], fn ($v): bool => $v !== null && $v !== '');

        return $this->jwt($claims, $lk['api_secret']);
    }

    /** Starts recording the room to the storage bucket (once both are in). Failures never stop the lesson. */
    public function startRecording(Lesson $l): void
    {
        if ($l->room === null) {
            return;
        }
        $key = 'lesson-recordings/'.$l->uuid.'.mp4';
        $egress = $this->startEgress($l->room, $key, 'lesson '.$l->uuid);
        if ($egress !== null) {
            $l->forceFill(['egress_id' => $egress, 'recording_key' => $key, 'recording_status' => 'recording'])->save();
        }
    }

    /**
     * Starts recording a room to the storage bucket (Egress, room composite, MP4). Returns the egress id, or null
     * when recording is unavailable or did not start. Shared with Career Talks (Sprint 22A).
     */
    public function startEgress(string $room, string $key, string $label): ?string
    {
        $lk = $this->livekit();
        $store = $this->storage();
        if ($lk === null || $store === null) {
            return null;
        }
        $s3 = array_filter(['access_key' => $store['key'], 'secret' => $store['secret'], 'region' => $store['region'], 'bucket' => $store['bucket'], 'endpoint' => $store['endpoint'] ?: null, 'force_path_style' => $store['endpoint'] !== '' ? true : null], fn ($v): bool => $v !== null);
        try {
            $res = $this->http->withToken($this->token($lk, 'lumora-recorder', 'Lumora', ['roomRecord' => true]))->timeout(15)
                ->post($this->httpUrl($lk['url']).'/twirp/livekit.Egress/StartRoomCompositeEgress', ['room_name' => $room, 'layout' => 'speaker', 'file_outputs' => [['file_type' => 'MP4', 'filepath' => $key, 's3' => $s3]]]);
            if ($res->failed()) {
                Log::warning('Recording did not start', ['for' => $label, 'status' => $res->status()]);

                return null;
            }

            return (string) ($res->json('egressId') ?? $res->json('egress_id') ?? '');
        } catch (Throwable $e) {
            Log::warning('Recording did not start', ['for' => $label, 'error' => $e::class]);

            return null;
        }
    }

    /**
     * Handles a LiveKit webhook: the Authorization header is a JWT signed with the
     * API secret whose `sha256` claim is the base64 SHA-256 of the body.
     */
    public function webhook(string $body, string $authorization): bool
    {
        $lk = $this->livekit();
        if ($lk === null) {
            return false;
        }
        $claims = $this->verify(preg_replace('/^Bearer\s+/i', '', $authorization) ?? '', $lk['api_secret']);
        if ($claims === null || ($claims['iss'] ?? null) !== $lk['api_key'] || ! hash_equals((string) ($claims['sha256'] ?? ''), base64_encode(hash('sha256', $body, true)))) {
            return false;
        }
        /** @var array<string, mixed> $event */
        $event = json_decode($body, true) ?: [];
        if (($event['event'] ?? null) === 'egress_ended') {
            /** @var array<string, mixed> $info */
            $info = $event['egressInfo'] ?? [];
            $lesson = Lesson::query()->where('egress_id', (string) ($info['egressId'] ?? ''))->first();
            if ($lesson !== null) {
                $ok = ($info['status'] ?? '') === 'EGRESS_COMPLETE';
                $lesson->forceFill(['recording_status' => $ok ? 'ready' : 'failed'])->save();
                if ($ok && $lesson->payer !== null) {
                    $this->notifier->send($lesson->payer, 'lesson_update', ['title' => 'The lesson recording is ready', 'body' => 'You can watch '.$lesson->learner->first_name.'’s lesson from the lessons list.', 'url' => '/parent']);
                }
            } else {
                app(CareerTalks::class)->egressEnded((string) ($info['egressId'] ?? ''), ($info['status'] ?? '') === 'EGRESS_COMPLETE'); // Sprint 22A
            }
        }

        return true;
    }

    /** A 1-hour link to play the recording, or null when there is none (yet). */
    public function recordingUrl(Lesson $l): ?string
    {
        return $l->recording_status === 'ready' && $l->recording_key !== null ? $this->presign($l->recording_key) : null;
    }

    /** A 1-hour signed link to a file in the storage bucket. */
    public function presign(string $key): ?string
    {
        $store = $this->storage();
        if ($store === null) {
            return null;
        }
        $base = $store['endpoint'] !== '' ? $store['endpoint'].'/'.$store['bucket'] : "https://{$store['bucket']}.s3.{$store['region']}.amazonaws.com";

        return $this->signer->presign($base.'/'.$key, $store['region'], 's3', $store['key'], $store['secret']);
    }

    /** @return array{key: string, secret: string, region: string, bucket: string, endpoint: string}|null */
    private function storage(): ?array
    {
        $s = $this->integrations->primary(IntegrationCategory::Storage);
        $c = $s->credentials ?? [];
        $out = ['key' => trim((string) ($c['key'] ?? '')), 'secret' => (string) ($c['secret'] ?? ''), 'region' => trim((string) ($c['region'] ?? '')) ?: 'af-south-1', 'bucket' => trim((string) ($c['bucket'] ?? '')), 'endpoint' => rtrim(trim((string) ($c['endpoint'] ?? '')), '/')];

        return $out['key'] !== '' && $out['secret'] !== '' && $out['bucket'] !== '' ? $out : null;
    }

    private function httpUrl(string $url): string
    {
        return (string) preg_replace(['#^wss://#', '#^ws://#'], ['https://', 'http://'], $url);
    }

    /** @param array<string, mixed> $claims */
    private function jwt(array $claims, string $secret): string
    {
        $b64 = fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $head = $b64((string) json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $body = $b64((string) json_encode($claims));

        return $head.'.'.$body.'.'.$b64(hash_hmac('sha256', $head.'.'.$body, $secret, true));
    }

    /** @return array<string, mixed>|null */
    private function verify(string $jwt, string $secret): ?array
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            return null;
        }
        $b64 = fn (string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        if (! hash_equals($b64(hash_hmac('sha256', $parts[0].'.'.$parts[1], $secret, true)), $parts[2])) {
            return null;
        }
        /** @var array<string, mixed>|null $claims */
        $claims = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/'), true), true);
        if (! is_array($claims) || (isset($claims['exp']) && (int) $claims['exp'] < now()->getTimestamp() - 60)) {
            return null;
        }

        return $claims;
    }
}
