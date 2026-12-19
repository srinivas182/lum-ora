<?php

declare(strict_types=1);

namespace App\Domain\Careers\Video;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Integrations\Contracts\ConnectionTester;
use App\Domain\Integrations\IntegrationCategory;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Integrations\ProviderDefinition;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use RuntimeException;
use Throwable;

/**
 * HeyGen AI presenter videos (Sprint 8D, S8-4), configured in HQ →
 * Integrations → AI presenter videos. Uses the v3 API (v1/v2 reached end of
 * support on 31 Oct 2026):
 * - POST /v3/videos {type: "avatar", avatar_id, script, voice_id?, …} → data.video_id
 * - GET /v3/videos/{id} → data.status (pending | processing | completed | failed),
 *   data.video_url, data.thumbnail_url, data.duration, data.failure_message
 * Auth: `x-api-key`. The key is never logged.
 */
final class HeyGenPresenter implements ConnectionTester
{
    private const BASE = 'https://api.heygen.com';

    public function __construct(private readonly Factory $http, private readonly IntegrationManager $integrations) {}

    public function available(): bool
    {
        return $this->integrations->primary(IntegrationCategory::Presenter)?->provider === 'heygen' && $this->avatars() !== [];
    }

    /** @return list<string> */
    public function avatars(): array
    {
        $raw = (string) ($this->integrations->credentials('heygen')['avatar_ids'] ?? '');

        return array_values(array_filter(array_map('trim', explode(',', $raw)), fn (string $a): bool => preg_match('/^[A-Za-z0-9_\-]{3,80}$/', $a) === 1));
    }

    /** @return array{video_id: string} */
    public function create(string $script, string $avatarId, string $title, string $callbackId): array
    {
        $voice = trim((string) ($this->integrations->credentials('heygen')['voice_id'] ?? ''));
        $body = array_filter([
            'type' => 'avatar', 'avatar_id' => $avatarId, 'script' => $script, 'voice_id' => $voice !== '' ? $voice : null,
            'title' => mb_substr($title, 0, 120), 'resolution' => '720p', 'aspect_ratio' => '16:9',
            'caption' => ['file_format' => 'srt'], 'callback_id' => $callbackId,
        ], fn ($v): bool => $v !== null);
        $r = $this->client()->post(self::BASE.'/v3/videos', $body);
        $id = $r->json('data.video_id');
        if ($r->failed() || ! is_string($id) || $id === '') {
            throw new RuntimeException('HeyGen refused the video (HTTP '.$r->status().'): '.mb_substr((string) ($r->json('error.message') ?? $r->json('message') ?? ''), 0, 200));
        }

        return ['video_id' => $id];
    }

    /** @return array{status: string, video_url: ?string, thumbnail_url: ?string, duration: ?float, error: ?string} */
    public function status(string $videoId): array
    {
        $r = $this->client()->get(self::BASE.'/v3/videos/'.rawurlencode($videoId));
        if ($r->failed()) {
            throw new RuntimeException('HeyGen status check failed (HTTP '.$r->status().').');
        }
        $d = (array) $r->json('data', []);

        return [
            'status' => (string) ($d['status'] ?? 'pending'),
            'video_url' => is_string($d['video_url'] ?? null) ? $d['video_url'] : null,
            'thumbnail_url' => is_string($d['thumbnail_url'] ?? null) ? $d['thumbnail_url'] : null,
            'duration' => is_numeric($d['duration'] ?? null) ? (float) $d['duration'] : null,
            'error' => is_string($d['failure_message'] ?? null) ? mb_substr($d['failure_message'], 0, 300) : null,
        ];
    }

    /** Downloads a finished file (video or poster) from HeyGen's presigned URL. */
    public function download(string $url): string
    {
        if (! str_starts_with($url, 'https://')) {
            throw new RuntimeException('Refusing a non-HTTPS download.');
        }
        $r = $this->http->timeout(300)->get($url);
        if ($r->failed()) {
            throw new RuntimeException('Download failed (HTTP '.$r->status().').');
        }

        return $r->body();
    }

    public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult
    {
        try {
            $r = $this->http->withHeaders(['x-api-key' => (string) ($credentials['api_key'] ?? '')])->acceptJson()->timeout(15)->get(self::BASE.'/v3/avatars');
        } catch (Throwable) {
            return ConnectionTestResult::fail('Could not reach HeyGen.');
        }
        if ($r->status() === 401 || $r->status() === 403) {
            return ConnectionTestResult::fail('The API key was refused.');
        }
        if ($r->failed()) {
            return ConnectionTestResult::fail("HeyGen answered HTTP {$r->status()}.");
        }
        $count = count(array_filter(array_map('trim', explode(',', (string) ($credentials['avatar_ids'] ?? '')))));

        return $count > 0 ? ConnectionTestResult::ok("Connected. Videos will rotate between {$count} presenter(s).") : ConnectionTestResult::fail('Connected, but add at least one presenter avatar ID.');
    }

    private function client(): PendingRequest
    {
        return $this->http->withHeaders(['x-api-key' => (string) ($this->integrations->credentials('heygen')['api_key'] ?? '')])->acceptJson()->asJson()->timeout(30);
    }
}
