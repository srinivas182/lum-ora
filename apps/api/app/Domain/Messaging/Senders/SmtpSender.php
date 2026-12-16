<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Senders;

use App\Domain\Integrations\ConnectionTestResult;
use App\Domain\Messaging\OutboundMessage;
use App\Domain\Messaging\SendResult;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Mail\Mailer;
use Illuminate\Mail\MailManager;
use Illuminate\Mail\Message;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;

/** Any SMTP server. Builds a one-off mailer from the HQ settings. */
final class SmtpSender extends ProviderSender
{
    public function __construct(HttpFactory $http, private readonly MailManager $mail)
    {
        parent::__construct($http);
    }

    public function send(OutboundMessage $message, array $credentials): SendResult
    {
        $sent = $this->mailer($credentials)->raw($message->text, function (Message $mail) use ($message, $credentials): void {
            $mail->to($message->to)
                ->from($this->value($credentials, 'from_address'), 'Lumora')
                ->subject($message->subject ?? 'Lumora');
        });

        return SendResult::sent($sent?->getMessageId());
    }

    protected function checkCredentials(array $credentials): ConnectionTestResult
    {
        $transport = $this->mailer($credentials)->getSymfonyTransport();
        if ($transport instanceof SmtpTransport) {
            $transport->start();
            $transport->stop();
        }

        return ConnectionTestResult::ok('Connected to SMTP server '.$this->value($credentials, 'host').'.');
    }

    /** @param  array<string, mixed>  $credentials */
    private function mailer(array $credentials): Mailer
    {
        $encryption = strtolower($this->value($credentials, 'encryption'));

        return $this->mail->build([
            'transport' => 'smtp',
            'scheme' => $encryption === 'ssl' ? 'smtps' : 'smtp',
            'host' => $this->value($credentials, 'host'),
            'port' => (int) $this->value($credentials, 'port', '587'),
            'username' => $this->value($credentials, 'username') ?: null,
            'password' => $this->value($credentials, 'password') ?: null,
            'timeout' => 15,
        ]);
    }
}
