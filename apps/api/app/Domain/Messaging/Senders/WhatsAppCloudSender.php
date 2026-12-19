<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Senders;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Messaging\OutboundMessage;
use App\Domain\Messaging\SendResult;

/**
 * WhatsApp Cloud API (Meta). One-time codes use an approved authentication
 * template (body parameter plus copy-code button); HQ test messages use the
 * default "hello_world" template; anything else is sent as text, which Meta
 * only delivers inside a 24-hour customer-service window.
 */
final class WhatsAppCloudSender extends ProviderSender
{
    public function send(OutboundMessage $message, array $credentials): SendResult
    {
        $payload = ['messaging_product' => 'whatsapp', 'to' => $this->digits($message->to)];

        if ($message->otpCode !== null) {
            $payload += ['type' => 'template', 'template' => [
                'name' => $this->value($credentials, 'otp_template', 'lumora_otp'),
                'language' => ['code' => $this->value($credentials, 'template_language', 'en')],
                'components' => [
                    ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $message->otpCode]]],
                    ['type' => 'button', 'sub_type' => 'url', 'index' => '0', 'parameters' => [['type' => 'text', 'text' => $message->otpCode]]],
                ],
            ]];
        } elseif ($message->template !== null) {
            $payload += ['type' => 'template', 'template' => [
                'name' => (string) $message->template['name'],
                'language' => ['code' => (string) ($message->template['language'] ?? 'en')],
                'components' => [
                    ['type' => 'body', 'parameters' => array_map(fn ($v): array => ['type' => 'text', 'text' => mb_substr((string) $v, 0, 1000)], $message->template['params'] ?? [])],
                    // Sprint 7D: quick-reply buttons carry a payload that comes back on the webhook.
                    ...array_map(fn ($payload, $i): array => ['type' => 'button', 'sub_type' => 'quick_reply', 'index' => (string) $i, 'parameters' => [['type' => 'payload', 'payload' => mb_substr((string) $payload, 0, 128)]]],
                        $message->template['buttons'] ?? [], array_keys($message->template['buttons'] ?? [])),
                ],
            ]];
        } elseif ($message->isTest()) {
            $payload += ['type' => 'template', 'template' => ['name' => 'hello_world', 'language' => ['code' => 'en_US']]];
        } else {
            $payload += ['type' => 'text', 'text' => ['body' => $message->text]];
        }

        $response = $this->client()
            ->withToken($this->value($credentials, 'access_token'))
            ->post($this->url($credentials, $this->value($credentials, 'phone_number_id').'/messages'), $payload);

        if ($response->failed()) {
            return SendResult::failed($this->errorFrom($response));
        }

        return SendResult::sent($response->json('messages.0.id'));
    }

    protected function checkCredentials(array $credentials): ConnectionTestResult
    {
        $response = $this->client()
            ->withToken($this->value($credentials, 'access_token'))
            ->get($this->url($credentials, $this->value($credentials, 'phone_number_id')), ['fields' => 'display_phone_number,verified_name,quality_rating']);

        if ($response->failed()) {
            return ConnectionTestResult::fail('WhatsApp rejected the settings: '.$this->errorFrom($response));
        }

        $name = (string) $response->json('verified_name', 'unknown name');
        $number = (string) $response->json('display_phone_number', 'unknown number');

        return ConnectionTestResult::ok("Connected to WhatsApp number {$number} ({$name}).");
    }

    /** @param  array<string, mixed>  $credentials */
    private function url(array $credentials, string $path): string
    {
        return 'https://graph.facebook.com/'.$this->value($credentials, 'graph_version', 'v23.0').'/'.$path;
    }
}
