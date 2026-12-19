<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Integrations\IntegrationCategory;
use App\Domain\Messaging\MessageRouter;
use App\Domain\Messaging\OutboundMessage;
use App\Domain\Notifications\PushSender;
use App\Models\LearnerProfile;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Delivers one notification on its channel (Sprint 6C). WhatsApp uses the
 * type's approved template; without one, or without WhatsApp, it falls back
 * to SMS for South African numbers, then e-mail.
 */
final class DeliverNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly int $notificationId)
    {
        $this->onQueue('messages');
    }

    public function handle(MessageRouter $router, PushSender $push): void
    {
        $n = DB::table('notifications')->where('id', $this->notificationId)->first();
        if ($n === null || $n->status !== 'queued') {
            return;
        }
        $data = (array) json_decode((string) $n->data, true);
        $user = $n->user_id !== null ? User::query()->find($n->user_id) : null;
        $learner = $n->learner_profile_id !== null ? LearnerProfile::query()->find($n->learner_profile_id) : null;
        try {
            $result = match ($n->channel) {
                'push' => $this->push($push, $n, $data, $user, $learner),
                'whatsapp' => $this->whatsapp($router, $n, $data, $user),
                'email' => $this->email($router, $n, $user),
                'sms' => $this->sms($router, $n, $user),
                default => ['skipped', 'unknown channel'],
            };
        } catch (Throwable $e) {
            report($e);
            $result = ['failed', mb_substr($e->getMessage(), 0, 60)];
        }
        DB::table('notifications')->where('id', $n->id)->update([
            'status' => $result[0], 'reason' => $result[1], 'sent_at' => $result[0] === 'sent' ? now() : null, 'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: string|null}
     */
    private function push(PushSender $push, object $n, array $data, ?User $user, ?LearnerProfile $learner): array
    {
        $tokens = DB::table('push_tokens')
            ->when($learner !== null, fn ($q) => $q->where(fn ($w) => $w->where('learner_profile_id', $learner?->id)->when($learner?->user_id, fn ($x, $uid) => $x->orWhere('user_id', $uid))))
            ->when($learner === null, fn ($q) => $q->where('user_id', $user?->id)->whereNull('learner_profile_id'))
            ->get();
        if ($tokens->isEmpty()) {
            return ['skipped', 'no device'];
        }

        return $push->send($tokens, (string) $n->title, (string) $n->body, $data + ['notification' => $n->uuid]) > 0 ? ['sent', null] : ['failed', 'push not delivered'];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: string|null}
     */
    private function whatsapp(MessageRouter $router, object $n, array $data, ?User $user): array
    {
        $type = DB::table('notification_types')->where('key', $n->type)->first();
        $language = (string) ($data['language'] ?? 'en');
        $template = ((array) json_decode((string) ($type->templates ?? 'null'), true))[$language] ?? null;
        if ($user?->phone !== null && is_array($template) && ($template['status'] ?? '') === 'APPROVED' && $router->available(IntegrationCategory::WhatsApp)) {
            $router->send(new OutboundMessage(IntegrationCategory::WhatsApp, $user->phone, (string) $n->body, $n->type,
                template: ['name' => (string) $template['name'], 'language' => (string) ($template['code'] ?? $language), 'params' => array_map('strval', (array) ($data['params'] ?? [])), 'buttons' => array_map('strval', (array) ($data['buttons'] ?? []))]));

            return ['sent', null];
        }
        // No approved template or no WhatsApp: SMS, then e-mail.
        $sms = $this->sms($router, $n, $user);

        return $sms[0] === 'sent' ? ['sent', 'sms fallback'] : ($this->email($router, $n, $user)[0] === 'sent' ? ['sent', 'email fallback'] : ['skipped', 'no WhatsApp template']);
    }

    /** @return array{0: string, 1: string|null} */
    private function email(MessageRouter $router, object $n, ?User $user): array
    {
        if ($user?->email === null || ! $router->available(IntegrationCategory::Email)) {
            return ['skipped', 'no email'];
        }
        $router->send(new OutboundMessage(IntegrationCategory::Email, $user->email, $n->body."\n\nLumora", $n->type, (string) $n->title));

        return ['sent', null];
    }

    /** @return array{0: string, 1: string|null} */
    private function sms(MessageRouter $router, object $n, ?User $user): array
    {
        if ($user?->phone === null || ! PhoneNumber::isSouthAfrican($user->phone) || ! $router->available(IntegrationCategory::Sms)) {
            return ['skipped', 'no SMS'];
        }
        $router->send(new OutboundMessage(IntegrationCategory::Sms, $user->phone, mb_substr("Lumora: {$n->body}", 0, 300), $n->type));

        return ['sent', null];
    }
}
