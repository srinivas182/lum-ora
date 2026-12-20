<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Senders;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Messaging\OutboundMessage;
use App\Domain\Messaging\SendResult;

/** SendGrid (Twilio) Mail Send API v3 (Sprint 6E). */
final class SendGridSender extends ProviderSender
{
    public function send(OutboundMessage $message, array $credentials): SendResult
    {
        $response = $this->client()->withToken($this->value($credentials, 'api_key'))->post('https://api.sendgrid.com/v3/mail/send', [
            'personalizations' => [['to' => [['email' => $message->to]]]],
            'from' => ['email' => $this->value($credentials, 'from_address'), 'name' => $this->value($credentials, 'from_name', 'Lumora')],
            'subject' => $message->subject ?? 'Lumora',
            'content' => [['type' => 'text/plain', 'value' => $message->text]],
            'tracking_settings' => ['click_tracking' => ['enable' => false], 'open_tracking' => ['enable' => false]],
        ]);

        return $response->failed() ? SendResult::failed($this->errorFrom($response)) : SendResult::sent($response->header('X-Message-Id') ?: null);
    }

    protected function checkCredentials(array $credentials): ConnectionTestResult
    {
        $response = $this->client()->withToken($this->value($credentials, 'api_key'))->get('https://api.sendgrid.com/v3/scopes');
        if ($response->failed()) {
            return ConnectionTestResult::fail('SendGrid rejected the API key: '.$this->errorFrom($response));
        }

        return in_array('mail.send', (array) $response->json('scopes', []), true)
            ? ConnectionTestResult::ok('Connected to SendGrid; the key can send mail.')
            : ConnectionTestResult::fail('This SendGrid key cannot send mail. Give it the "Mail Send" permission.');
    }
}
