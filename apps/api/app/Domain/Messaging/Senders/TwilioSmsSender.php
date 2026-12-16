<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Senders;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Messaging\OutboundMessage;
use App\Domain\Messaging\SendResult;

/** Twilio Programmable Messaging. */
final class TwilioSmsSender extends ProviderSender
{
    public function send(OutboundMessage $message, array $credentials): SendResult
    {
        $sid = $this->value($credentials, 'account_sid');
        $response = $this->client()
            ->withBasicAuth($sid, $this->value($credentials, 'auth_token'))
            ->asForm()
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                'To' => $message->to,
                'From' => $this->value($credentials, 'from_number'),
                'Body' => $message->text,
            ]);

        if ($response->failed()) {
            return SendResult::failed($this->errorFrom($response));
        }

        return SendResult::sent($response->json('sid'));
    }

    protected function checkCredentials(array $credentials): ConnectionTestResult
    {
        $sid = $this->value($credentials, 'account_sid');
        $response = $this->client()
            ->withBasicAuth($sid, $this->value($credentials, 'auth_token'))
            ->get("https://api.twilio.com/2010-04-01/Accounts/{$sid}.json");

        return $response->successful()
            ? ConnectionTestResult::ok('Connected to Twilio account '.$response->json('friendly_name', $sid).'.')
            : ConnectionTestResult::fail('Twilio rejected the account SID or token: '.$this->errorFrom($response));
    }
}
