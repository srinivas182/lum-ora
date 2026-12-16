<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Senders;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Messaging\OutboundMessage;
use App\Domain\Messaging\SendResult;

/** Clickatell (One API, South Africa). */
final class ClickatellSender extends ProviderSender
{
    public function send(OutboundMessage $message, array $credentials): SendResult
    {
        $sms = ['channel' => 'sms', 'to' => $this->digits($message->to), 'content' => $message->text];
        if (($from = $this->value($credentials, 'sender_id')) !== '') {
            $sms['from'] = $from;
        }

        $response = $this->client()
            ->withHeaders(['Authorization' => $this->value($credentials, 'api_key')])
            ->post('https://platform.clickatell.com/v1/message', ['messages' => [$sms]]);

        if ($response->failed() || $response->json('messages.0.accepted') === false) {
            return SendResult::failed($this->errorFrom($response));
        }

        return SendResult::sent($response->json('messages.0.apiMessageId'));
    }

    protected function checkCredentials(array $credentials): ConnectionTestResult
    {
        $response = $this->client()
            ->withHeaders(['Authorization' => $this->value($credentials, 'api_key')])
            ->get('https://platform.clickatell.com/v1/balance');

        return $response->successful()
            ? ConnectionTestResult::ok('Connected to Clickatell. Balance: '.$response->json('balance', 'unknown').'.')
            : ConnectionTestResult::fail('Clickatell rejected the API key: '.$this->errorFrom($response));
    }
}
