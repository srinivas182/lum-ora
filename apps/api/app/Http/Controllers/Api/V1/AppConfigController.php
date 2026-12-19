<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Integrations\IntegrationManager;
use App\Http\Controllers\Controller;
use App\Models\IntegrationSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * Public settings the apps and website read at start-up (Sprint 6C), so
 * providers connected in HQ → Integrations work without a new app build:
 * the Expo project ID for app push and the VAPID public key for web push.
 * Only public values are exposed.
 */
final class AppConfigController extends Controller
{
    public function __invoke(IntegrationManager $integrations): JsonResponse
    {
        $config = Cache::remember('app_config', 300, function () use ($integrations): array {
            $on = fn (string $p): bool => IntegrationSetting::query()->where('provider', $p)->where('enabled', true)->exists();

            return [
                'expo_project_id' => $on('expo_push') ? (($integrations->credentials('expo_push')['project_id'] ?? null) ?: null) : null,
                'web_push_public_key' => $on('web_push') ? (($integrations->credentials('web_push')['public_key'] ?? null) ?: null) : null,
            ];
        });

        return response()->json(['data' => $config]);
    }
}
