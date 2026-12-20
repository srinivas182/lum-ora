<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Senders;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Messaging\OutboundMessage;
use App\Domain\Messaging\SendResult;

/** Postmark transactional email (Sprint 6E), on the default "outbound" stream. */
final class PostmarkSender extends ProviderSender
{
    public function send(OutboundMessage $message, array $credentials): SendResult
    {
        $from = $this->value($credentials, 'from_address');
        $name = $this->value($credentials, 'from_name', 'Lumora');
        $response = $this->client()->withHeaders(['X-Postmark-Server-Token' => $this->value($credentials, 'server_token')])->post('https://api.postmarkapp.com/email', [
            'From' => "{$name} <{$from}>",
            'To' => $message->to,
            'Subject' => $message->subject ?? 'Lumora',
            'TextBody' => $message->text,
            'MessageStream' => $this->value($credentials, 'message_stream', 'outbound'),
            'TrackOpens' => false,
        ]);

        if ($response->failed() || (int) $response->json('ErrorCode', 0) !== 0) {
            return SendResult::failed('HTTP '.$response->status().': '.mb_substr((string) $response->json('Message', ''), 0, 200));
        }

        return SendResult::sent($response->json('MessageID'));
    }

    protected function checkCredentials(array $credentials): ConnectionTestResult
    {
        $response = $this->client()->withHeaders(['X-Postmark-Server-Token' => $this->value($credentials, 'server_token')])->get('https://api.postmarkapp.com/server');

        return $response->successful()
            ? ConnectionTestResult::ok('Connected to Postmark server "'.$response->json('Name', '').'".')
            : ConnectionTestResult::fail('Postmark rejected the server token: HTTP '.$response->status().'.');
    }
}
