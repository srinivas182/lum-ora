<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Senders;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Messaging\OutboundMessage;
use App\Domain\Messaging\SendResult;
use Illuminate\Http\Client\Response;

/**
 * Everlytic transactional email (South Africa, Sprint 6E). HTTP Basic with
 * the account username and API key. Everlytic has no read-only endpoint for
 * transactional keys, so "Test connection" sends a short check to an address
 * HQ chooses (the "test address" setting), never to a family.
 */
final class EverlyticSender extends ProviderSender
{
    private const URL = 'https://api.everlytic.net/transactional/email/v1/mail';

    public function send(OutboundMessage $message, array $credentials): SendResult
    {
        $response = $this->post($credentials, $message->to, $message->subject ?? 'Lumora', $message->text);
        if ($response->failed()) {
            return SendResult::failed('HTTP '.$response->status().(is_string($m = $response->json('message')) ? ': '.mb_substr($m, 0, 200) : ''));
        }

        return SendResult::sent(is_string($id = $response->json('transaction.0.id')) ? $id : null);
    }

    protected function checkCredentials(array $credentials): ConnectionTestResult
    {
        $to = $this->value($credentials, 'test_address');
        if ($to === '') {
            return ConnectionTestResult::fail('Add a test address (an HQ inbox) so Lumora can send Everlytic a short check message.');
        }
        $response = $this->post($credentials, $to, 'Lumora connection test', 'This is a connection test from Lumora HQ → Integrations. No action is needed.');

        return $response->successful()
            ? ConnectionTestResult::ok("Everlytic accepted a test email to {$to}.")
            : ConnectionTestResult::fail('Everlytic rejected the request: HTTP '.$response->status().'.');
    }

    /** @param  array<string, mixed>  $credentials */
    private function post(array $credentials, string $to, string $subject, string $text): Response
    {
        return $this->client()->withBasicAuth($this->value($credentials, 'username'), $this->value($credentials, 'api_key'))->post(self::URL, [
            'headers' => [
                'subject' => $subject,
                'from' => ['email' => $this->value($credentials, 'from_address'), 'name' => $this->value($credentials, 'from_name', 'Lumora')],
                'to' => [['email' => $to]],
            ],
            'body' => ['html' => nl2br(e($text)), 'text' => $text],
            'options' => ['track_opens' => false, 'track_links' => false],
        ]);
    }
}
