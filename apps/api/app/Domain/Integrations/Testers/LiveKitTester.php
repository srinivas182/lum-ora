<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Testers;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Integrations\Contracts\ConnectionTester;
use App\Domain\Integrations\ProviderDefinition;
use App\Domain\Lessons\LessonRoom;
use Illuminate\Http\Client\Factory as HttpFactory;
use Throwable;

/** Lists rooms with a short-lived admin token: proves the URL, key and secret match (Sprint 17C). */
final class LiveKitTester implements ConnectionTester
{
    public function __construct(private readonly HttpFactory $http, private readonly LessonRoom $room) {}

    public function test(ProviderDefinition $provider, array $credentials): ConnectionTestResult
    {
        $url = rtrim(trim((string) ($credentials['url'] ?? '')), '/');
        $key = trim((string) ($credentials['api_key'] ?? ''));
        $secret = (string) ($credentials['api_secret'] ?? '');
        if ($url === '' || $key === '' || $secret === '') {
            return ConnectionTestResult::fail('Add the server URL, API key and API secret.');
        }
        $http = (string) preg_replace(['#^wss://#', '#^ws://#'], ['https://', 'http://'], $url);
        try {
            $res = $this->http->withToken($this->room->token(['url' => $url, 'api_key' => $key, 'api_secret' => $secret], 'lumora-test', 'Lumora', ['roomList' => true]))
                ->timeout(15)->post($http.'/twirp/livekit.RoomService/ListRooms', (object) []);
        } catch (Throwable) {
            return ConnectionTestResult::fail('Could not reach the LiveKit server. Check the URL (wss://…).');
        }

        return match (true) {
            $res->successful() => ConnectionTestResult::ok('Connected. '.count((array) $res->json('rooms', [])).' room(s) open now.'),
            $res->status() === 401 => ConnectionTestResult::fail('LiveKit refused the key and secret.'),
            default => ConnectionTestResult::fail('LiveKit answered HTTP '.$res->status().'.'),
        };
    }
}
