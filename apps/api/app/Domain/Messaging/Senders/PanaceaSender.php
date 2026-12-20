<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Senders;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Messaging\OutboundMessage;
use App\Domain\Messaging\SendResult;

/**
 * Panacea Mobile SMS (South Africa, Sprint 6E): the JSON HTTPS API
 * (`action=message_send`). The API host can differ per account, so it is a
 * setting (default https://api.panaceamobile.com/json).
 */
final class PanaceaSender extends ProviderSender
{
    public function send(OutboundMessage $message, array $credentials): SendResult
    {
        $response = $this->client()->asForm()->post($this->url($credentials).'?action=message_send', [
            'username' => $this->value($credentials, 'username'),
            'password' => $this->value($credentials, 'password'),
            'to' => $this->digits($message->to),
            'from' => $this->value($credentials, 'sender_id', 'Lumora'),
            'text' => $message->text,
            'client_reference' => mb_substr($message->purpose, 0, 40),
        ]);

        if ($response->failed() || (int) $response->json('status', 0) !== 1) {
            return SendResult::failed('Panacea: '.mb_substr((string) ($response->json('message') ?? 'HTTP '.$response->status()), 0, 200));
        }

        return SendResult::sent(is_scalar($id = $response->json('details')) ? (string) $id : null);
    }

    protected function checkCredentials(array $credentials): ConnectionTestResult
    {
        $response = $this->client()->get($this->url($credentials), [
            'action' => 'user_get_balance',
            'username' => $this->value($credentials, 'username'),
            'password' => $this->value($credentials, 'password'),
        ]);

        return $response->successful() && (int) $response->json('status', 0) === 1
            ? ConnectionTestResult::ok('Connected to Panacea Mobile. Balance: '.(is_scalar($b = $response->json('details')) ? $b : 'unknown').'.')
            : ConnectionTestResult::fail('Panacea Mobile rejected the login: '.mb_substr((string) ($response->json('message') ?? 'HTTP '.$response->status()), 0, 200));
    }

    /** @param  array<string, mixed>  $credentials */
    private function url(array $credentials): string
    {
        return $this->value($credentials, 'api_url', 'https://api.panaceamobile.com/json');
    }
}
