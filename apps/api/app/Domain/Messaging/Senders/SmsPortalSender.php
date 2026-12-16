<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Senders;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Messaging\OutboundMessage;
use App\Domain\Messaging\SendResult;

/** SMSPortal (REST API: basic auth exchanges for a bearer token). */
final class SmsPortalSender extends ProviderSender
{
    public function send(OutboundMessage $message, array $credentials): SendResult
    {
        $token = $this->token($credentials);
        if ($token === null) {
            return SendResult::failed('SMSPortal authentication failed.');
        }

        $response = $this->client()->withToken($token)->post('https://rest.smsportal.com/bulkmessages', [
            'messages' => [['content' => $message->text, 'destination' => $this->digits($message->to)]],
        ]);

        if ($response->failed()) {
            return SendResult::failed($this->errorFrom($response));
        }

        return SendResult::sent((string) $response->json('eventId'));
    }

    protected function checkCredentials(array $credentials): ConnectionTestResult
    {
        return $this->token($credentials) !== null
            ? ConnectionTestResult::ok('Connected to SMSPortal.')
            : ConnectionTestResult::fail('SMSPortal rejected the client ID or secret.');
    }

    /** @param  array<string, mixed>  $credentials */
    private function token(array $credentials): ?string
    {
        $response = $this->client()
            ->withBasicAuth($this->value($credentials, 'client_id'), $this->value($credentials, 'api_secret'))
            ->get('https://rest.smsportal.com/Authentication');

        $token = $response->successful() ? $response->json('token') : null;

        return is_string($token) && $token !== '' ? $token : null;
    }
}
