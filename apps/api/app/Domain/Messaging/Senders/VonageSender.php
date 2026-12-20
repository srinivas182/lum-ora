<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Senders;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Messaging\OutboundMessage;
use App\Domain\Messaging\SendResult;

/** Vonage (Nexmo) SMS API (Sprint 6E). Status "0" means accepted. */
final class VonageSender extends ProviderSender
{
    public function send(OutboundMessage $message, array $credentials): SendResult
    {
        $response = $this->client()->asForm()->post('https://rest.nexmo.com/sms/json', [
            'api_key' => $this->value($credentials, 'api_key'),
            'api_secret' => $this->value($credentials, 'api_secret'),
            'from' => $this->value($credentials, 'sender_id', 'Lumora'),
            'to' => $this->digits($message->to),
            'text' => $message->text,
            'type' => 'unicode',
        ]);

        if ($response->failed() || (string) $response->json('messages.0.status') !== '0') {
            return SendResult::failed('Vonage: '.mb_substr((string) ($response->json('messages.0.error-text') ?? 'HTTP '.$response->status()), 0, 200));
        }

        return SendResult::sent($response->json('messages.0.message-id'));
    }

    protected function checkCredentials(array $credentials): ConnectionTestResult
    {
        $response = $this->client()->get('https://rest.nexmo.com/account/get-balance', ['api_key' => $this->value($credentials, 'api_key'), 'api_secret' => $this->value($credentials, 'api_secret')]);

        return $response->successful()
            ? ConnectionTestResult::ok('Connected to Vonage. Balance: €'.number_format((float) $response->json('value', 0), 2).'.')
            : ConnectionTestResult::fail('Vonage rejected the API key or secret: HTTP '.$response->status().'.');
    }
}
