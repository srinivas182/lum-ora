<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Senders;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Messaging\OutboundMessage;
use App\Domain\Messaging\SendResult;

/** BulkSMS (JSON REST API v1). */
final class BulkSmsSender extends ProviderSender
{
    public function send(OutboundMessage $message, array $credentials): SendResult
    {
        $response = $this->client()
            ->withBasicAuth($this->value($credentials, 'token_id'), $this->value($credentials, 'token_secret'))
            ->post('https://api.bulksms.com/v1/messages', ['to' => $message->to, 'body' => $message->text]);

        if ($response->failed()) {
            return SendResult::failed($this->errorFrom($response));
        }

        return SendResult::sent($response->json('0.id'));
    }

    protected function checkCredentials(array $credentials): ConnectionTestResult
    {
        $response = $this->client()
            ->withBasicAuth($this->value($credentials, 'token_id'), $this->value($credentials, 'token_secret'))
            ->get('https://api.bulksms.com/v1/profile');

        return $response->successful()
            ? ConnectionTestResult::ok('Connected to BulkSMS. Credits: '.$response->json('credits.balance', 'unknown').'.')
            : ConnectionTestResult::fail('BulkSMS rejected the token: '.$this->errorFrom($response));
    }
}
