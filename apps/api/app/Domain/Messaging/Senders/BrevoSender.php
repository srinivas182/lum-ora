<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Senders;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Messaging\OutboundMessage;
use App\Domain\Messaging\SendResult;

/** Brevo transactional email API v3. */
final class BrevoSender extends ProviderSender
{
    public function send(OutboundMessage $message, array $credentials): SendResult
    {
        $response = $this->client()
            ->withHeaders(['api-key' => $this->value($credentials, 'api_key')])
            ->post('https://api.brevo.com/v3/smtp/email', [
                'sender' => ['email' => $this->value($credentials, 'from_address'), 'name' => $this->value($credentials, 'from_name', 'Lumora')],
                'to' => [['email' => $message->to]],
                'subject' => $message->subject ?? 'Lumora',
                'textContent' => $message->text,
            ]);

        if ($response->failed()) {
            return SendResult::failed($this->errorFrom($response));
        }

        return SendResult::sent($response->json('messageId'));
    }

    protected function checkCredentials(array $credentials): ConnectionTestResult
    {
        $response = $this->client()
            ->withHeaders(['api-key' => $this->value($credentials, 'api_key')])
            ->get('https://api.brevo.com/v3/account');

        return $response->successful()
            ? ConnectionTestResult::ok('Connected to Brevo account '.$response->json('email', '').'.')
            : ConnectionTestResult::fail('Brevo rejected the API key: '.$this->errorFrom($response));
    }
}
