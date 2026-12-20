<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Senders;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Messaging\OutboundMessage;
use App\Domain\Messaging\SendResult;

/** Africa's Talking SMS (Sprint 6E). Username "sandbox" uses the sandbox API. */
final class AfricasTalkingSender extends ProviderSender
{
    public function send(OutboundMessage $message, array $credentials): SendResult
    {
        $body = ['username' => $this->value($credentials, 'username'), 'to' => $message->to, 'message' => $message->text];
        if (($from = $this->value($credentials, 'sender_id')) !== '') {
            $body['from'] = $from;
        }
        $response = $this->client()->asForm()->withHeaders(['apiKey' => $this->value($credentials, 'api_key')])->post($this->base($credentials).'/version1/messaging', $body);
        $status = $response->json('SMSMessageData.Recipients.0.status');

        if ($response->failed() || $status !== 'Success') {
            return SendResult::failed("Africa's Talking: ".mb_substr((string) ($status ?? $response->json('SMSMessageData.Message') ?? 'HTTP '.$response->status()), 0, 200));
        }

        return SendResult::sent($response->json('SMSMessageData.Recipients.0.messageId'));
    }

    protected function checkCredentials(array $credentials): ConnectionTestResult
    {
        $response = $this->client()->withHeaders(['apiKey' => $this->value($credentials, 'api_key')])->get($this->base($credentials).'/version1/user', ['username' => $this->value($credentials, 'username')]);

        return $response->successful()
            ? ConnectionTestResult::ok("Connected to Africa's Talking. Balance: ".$response->json('UserData.balance', 'unknown').'.')
            : ConnectionTestResult::fail("Africa's Talking rejected the username or API key: HTTP ".$response->status().'.');
    }

    /** @param  array<string, mixed>  $credentials */
    private function base(array $credentials): string
    {
        return $this->value($credentials, 'username') === 'sandbox' ? 'https://api.sandbox.africastalking.com' : 'https://api.africastalking.com';
    }
}
