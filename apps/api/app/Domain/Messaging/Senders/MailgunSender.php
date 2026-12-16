<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Senders;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Messaging\OutboundMessage;
use App\Domain\Messaging\SendResult;

/** Mailgun messages API (US or EU endpoint). */
final class MailgunSender extends ProviderSender
{
    public function send(OutboundMessage $message, array $credentials): SendResult
    {
        $response = $this->client()
            ->withBasicAuth('api', $this->value($credentials, 'secret'))
            ->asForm()
            ->post($this->base($credentials).'/v3/'.$this->value($credentials, 'domain').'/messages', [
                'from' => $this->value($credentials, 'from_address'),
                'to' => $message->to,
                'subject' => $message->subject ?? 'Lumora',
                'text' => $message->text,
            ]);

        if ($response->failed()) {
            return SendResult::failed($this->errorFrom($response));
        }

        return SendResult::sent($response->json('id'));
    }

    protected function checkCredentials(array $credentials): ConnectionTestResult
    {
        $domain = $this->value($credentials, 'domain');
        $response = $this->client()
            ->withBasicAuth('api', $this->value($credentials, 'secret'))
            ->get($this->base($credentials).'/v3/domains/'.$domain);

        return $response->successful()
            ? ConnectionTestResult::ok("Connected to Mailgun domain {$domain} (".$response->json('domain.state', 'unknown state').').')
            : ConnectionTestResult::fail('Mailgun rejected the domain or key: '.$this->errorFrom($response));
    }

    /** @param  array<string, mixed>  $credentials */
    private function base(array $credentials): string
    {
        $endpoint = preg_replace('#^https?://#', '', $this->value($credentials, 'endpoint', 'api.mailgun.net'));

        return 'https://'.rtrim((string) $endpoint, '/');
    }
}
