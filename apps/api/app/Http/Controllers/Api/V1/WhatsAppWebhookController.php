<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Integrations\IntegrationManager;
use App\Domain\Messaging\MessageStatus;
use App\Http\Controllers\Controller;
use App\Models\MessageLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * WhatsApp Cloud API webhook: verification handshake and delivery statuses.
 * Every POST must carry a valid X-Hub-Signature-256 made with the app secret.
 */
final class WhatsAppWebhookController extends Controller
{
    public function __construct(private readonly IntegrationManager $integrations) {}

    public function verify(Request $request): Response
    {
        $token = (string) ($this->integrations->credentials('whatsapp_cloud')['verify_token'] ?? '');

        if ($token !== '' && $request->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200, ['Content-Type' => 'text/plain']);
        }

        return response('Forbidden', 403);
    }

    public function receive(Request $request): JsonResponse
    {
        $secret = (string) ($this->integrations->credentials('whatsapp_cloud')['app_secret'] ?? '');
        $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

        if ($secret === '' || ! hash_equals($expected, (string) $request->header('X-Hub-Signature-256'))) {
            return response()->json(['message' => 'Invalid signature.'], 403);
        }

        /** @var array<int, mixed> $entries */
        $entries = (array) $request->input('entry', []);
        foreach ($entries as $entry) {
            foreach ((array) data_get($entry, 'changes', []) as $change) {
                foreach ((array) data_get($change, 'value.statuses', []) as $status) {
                    $this->apply((string) data_get($status, 'id'), (string) data_get($status, 'status'), data_get($status, 'errors.0.title'));
                }
            }
        }

        return response()->json(['ok' => true]);
    }

    private function apply(string $providerMessageId, string $status, mixed $error): void
    {
        $mapped = MessageStatus::tryFrom($status);
        if ($providerMessageId === '' || $mapped === null) {
            return;
        }

        MessageLog::query()
            ->where('provider_key', 'whatsapp_cloud')
            ->where('provider_message_id', $providerMessageId)
            ->first()
            ?->advanceTo($mapped, is_string($error) ? $error : null);
    }
}
