<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Integrations\IntegrationManager;
use App\Domain\Messaging\MessageStatus;
use App\Domain\Strengths\SparkCards;
use App\Http\Controllers\Controller;
use App\Models\MessageLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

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
                foreach ((array) data_get($change, 'value.messages', []) as $incoming) {
                    // Sprint 7D: a Spark Card quick reply (template button, or an interactive reply).
                    $payload = (string) (data_get($incoming, 'button.payload') ?? data_get($incoming, 'interactive.button_reply.id') ?? '');
                    if ($payload !== '') {
                        app(SparkCards::class)->fromWhatsApp((string) data_get($incoming, 'from'), $payload);

                        continue;
                    }
                    $this->incoming((string) data_get($incoming, 'from'), mb_strtolower(trim((string) data_get($incoming, 'text.body', ''))));
                }
                foreach ((array) data_get($change, 'value.statuses', []) as $status) {
                    $this->apply((string) data_get($status, 'id'), (string) data_get($status, 'status'), data_get($status, 'errors.0.title'));
                }
            }
        }

        return response()->json(['ok' => true]);
    }

    /** "STOP" (or "stop", "ima" in isiZulu) turns off WhatsApp summaries and reminders for that number (Sprint 6D). */
    private function incoming(string $from, string $text): void
    {
        if (! in_array($text, ['stop', 'unsubscribe', 'ima', 'yeka'], true) || $from === '') {
            return;
        }
        $user = User::query()->where('phone', '+'.ltrim($from, '+'))->first();
        if ($user === null) {
            return;
        }
        $types = DB::table('notification_types')->where('audience', 'parent')->where('can_opt_out', true)->get(['key', 'channels'])
            ->filter(fn (object $t): bool => in_array('whatsapp', (array) json_decode((string) $t->channels, true), true));
        foreach ($types as $t) {
            DB::table('notification_preferences')->updateOrInsert(['user_id' => $user->id, 'learner_profile_id' => null, 'type' => $t->key, 'channel' => 'whatsapp'], ['enabled' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
        activity('notifications')->performedOn($user)->event('opt_out')->withProperties(['via' => 'whatsapp_stop'])->log('Opted out of WhatsApp by STOP');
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
