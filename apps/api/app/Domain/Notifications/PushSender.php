<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Integrations\IntegrationManager;
use App\Models\IntegrationSetting;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Push to the apps (Expo push service) and the website (Web Push). Tokens a
 * service reports as gone are removed straight away.
 */
final class PushSender
{
    public function __construct(private readonly HttpFactory $http, private readonly IntegrationManager $integrations) {}

    /**
     * @param  Collection<int, \stdClass>  $tokens  push_tokens rows
     * @param  array<string, mixed>  $data
     * @return int devices reached
     */
    public function send(Collection $tokens, string $title, string $body, array $data): int
    {
        $sent = 0;
        $expo = $tokens->whereIn('platform', ['ios', 'android'])->values();
        if ($expo->isNotEmpty() && $this->enabled('expo_push')) {
            $token = (string) ($this->integrations->credentials('expo_push')['access_token'] ?? '');
            $request = $this->http->acceptJson()->timeout(15);
            if ($token !== '') {
                $request = $request->withToken($token);
            }
            $response = $request->post('https://exp.host/--/api/v2/push/send', $expo->map(fn (\stdClass $t): array => [
                'to' => $t->token, 'title' => $title, 'body' => $body, 'data' => $data, 'sound' => 'default', 'priority' => 'high',
            ])->all());
            foreach ((array) $response->json('data') as $i => $ticket) {
                if (($ticket['status'] ?? '') === 'ok') {
                    $sent++;
                } elseif (($ticket['details']['error'] ?? '') === 'DeviceNotRegistered' && isset($expo[$i])) {
                    DB::table('push_tokens')->where('id', $expo[$i]->id)->delete();
                }
            }
        }
        $web = $tokens->where('platform', 'web');
        if ($web->isNotEmpty() && $this->enabled('web_push')) {
            $c = $this->integrations->credentials('web_push');
            $payload = (string) json_encode(['title' => $title, 'body' => $body, 'url' => $data['url'] ?? '/'], JSON_UNESCAPED_UNICODE);
            foreach ($web as $t) {
                $keys = (array) json_decode((string) $t->keys, true);
                try {
                    $response = $this->http->timeout(15)->withHeaders([
                        'Authorization' => WebPush::vapidHeader((string) $t->token, (string) ($c['public_key'] ?? ''), (string) ($c['private_key'] ?? ''), (string) ($c['subject'] ?? 'mailto:hq@lumora.co.za')),
                        'Content-Encoding' => 'aes128gcm', 'TTL' => '86400', 'Urgency' => 'normal',
                    ])->withBody(WebPush::encrypt($payload, (string) ($keys['p256dh'] ?? ''), (string) ($keys['auth'] ?? '')), 'application/octet-stream')->post((string) $t->token);
                } catch (\RuntimeException $e) {
                    report($e);

                    continue;
                }
                if ($response->status() === 404 || $response->status() === 410) {
                    DB::table('push_tokens')->where('id', $t->id)->delete();
                } elseif ($response->successful()) {
                    $sent++;
                }
            }
        }

        return $sent;
    }

    private function enabled(string $provider): bool
    {
        return IntegrationSetting::query()->where('provider', $provider)->where('enabled', true)->exists();
    }
}
