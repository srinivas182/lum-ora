<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Senders;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Messaging\OutboundMessage;
use App\Domain\Messaging\SendResult;

/** Mailjet Send API v3.1 (Sprint 6E). */
final class MailjetSender extends ProviderSender
{
    public function send(OutboundMessage $message, array $credentials): SendResult
    {
        $response = $this->client()->withBasicAuth($this->value($credentials, 'api_key'), $this->value($credentials, 'secret_key'))->post('https://api.mailjet.com/v3.1/send', [
            'Messages' => [[
                'From' => ['Email' => $this->value($credentials, 'from_address'), 'Name' => $this->value($credentials, 'from_name', 'Lumora')],
                'To' => [['Email' => $message->to]],
                'Subject' => $message->subject ?? 'Lumora',
                'TextPart' => $message->text,
            ]],
        ]);

        if ($response->failed() || $response->json('Messages.0.Status') !== 'success') {
            return SendResult::failed('HTTP '.$response->status().(is_string($e = $response->json('Messages.0.Errors.0.ErrorMessage')) ? ': '.mb_substr($e, 0, 200) : ''));
        }

        return SendResult::sent((string) $response->json('Messages.0.To.0.MessageID'));
    }

    protected function checkCredentials(array $credentials): ConnectionTestResult
    {
        $response = $this->client()->withBasicAuth($this->value($credentials, 'api_key'), $this->value($credentials, 'secret_key'))->get('https://api.mailjet.com/v3/REST/apikey', ['Limit' => 1]);

        return $response->successful()
            ? ConnectionTestResult::ok('Connected to Mailjet.')
            : ConnectionTestResult::fail('Mailjet rejected the API key and secret: HTTP '.$response->status().'.');
    }
}
