<?php

declare(strict_types=1);

namespace App\Domain\Messaging;

use App\Domain\Integrations\IntegrationCategory;
use App\Domain\Integrations\IntegrationManager;
use App\Domain\Integrations\ProviderCatalog;
use App\Domain\Messaging\Contracts\MessageSender;
use App\Domain\Messaging\Senders\AfricasTalkingSender;
use App\Domain\Messaging\Senders\BrevoSender;
use App\Domain\Messaging\Senders\BulkSmsSender;
use App\Domain\Messaging\Senders\ClickatellSender;
use App\Domain\Messaging\Senders\EverlyticSender;
use App\Domain\Messaging\Senders\MailgunSender;
use App\Domain\Messaging\Senders\MailjetSender;
use App\Domain\Messaging\Senders\PanaceaSender;
use App\Domain\Messaging\Senders\PostmarkSender;
use App\Domain\Messaging\Senders\SendGridSender;
use App\Domain\Messaging\Senders\SesSender;
use App\Domain\Messaging\Senders\SmsPortalSender;
use App\Domain\Messaging\Senders\SmtpSender;
use App\Domain\Messaging\Senders\TwilioSmsSender;
use App\Domain\Messaging\Senders\VonageSender;
use App\Domain\Messaging\Senders\WhatsAppCloudSender;
use App\Jobs\SendMessage;
use App\Models\MessageLog;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;
use Throwable;

/**
 * Sends WhatsApp, SMS and email through the provider HQ has made primary for
 * the channel. Every send is logged (without content) and delivered by a
 * queued, encrypted job on the "messages" queue.
 */
final class MessageRouter
{
    /** @var array<string, class-string<MessageSender>> */
    public const SENDERS = [
        'whatsapp_cloud' => WhatsAppCloudSender::class,
        'clickatell' => ClickatellSender::class,
        'bulksms' => BulkSmsSender::class,
        'smsportal' => SmsPortalSender::class,
        'twilio' => TwilioSmsSender::class,
        'brevo' => BrevoSender::class,
        'ses' => SesSender::class,
        'mailgun' => MailgunSender::class,
        'smtp' => SmtpSender::class,
        // Sprint 6E: more email and SMS providers.
        'sendgrid' => SendGridSender::class,
        'postmark' => PostmarkSender::class,
        'mailjet' => MailjetSender::class,
        'everlytic' => EverlyticSender::class,
        'panacea' => PanaceaSender::class,
        'africastalking' => AfricasTalkingSender::class,
        'vonage' => VonageSender::class,
    ];

    public function __construct(
        private readonly IntegrationManager $integrations,
        private readonly ProviderCatalog $catalog,
        private readonly Container $container,
    ) {}

    /** Is there an enabled provider (with a sender) for this channel? */
    public function available(IntegrationCategory $channel): bool
    {
        return $this->resolveProvider($channel) !== null;
    }

    /**
     * Queue a message. Pass $provider to force one (HQ test messages); otherwise
     * the primary enabled provider for the channel is used.
     *
     * @throws NoProviderConfigured
     */
    public function send(OutboundMessage $message, ?string $provider = null, ?MessageLog $fallbackOf = null): MessageLog
    {
        $provider ??= $this->resolveProvider($message->channel);
        if ($provider === null) {
            throw NoProviderConfigured::for($message->channel);
        }

        $definition = $this->catalog->get($provider);
        if ($definition->category !== $message->channel || ! isset(self::SENDERS[$provider])) {
            throw new InvalidArgumentException("{$definition->name} cannot send {$message->channel->label()} messages.");
        }

        $log = MessageLog::create([
            'category' => $message->channel,
            'provider_key' => $provider,
            'purpose' => $message->purpose,
            'destination_masked' => PhoneNumber::maskAny($message->to),
            'status' => MessageStatus::Queued,
            'fallback_of_id' => $fallbackOf?->id,
        ]);

        SendMessage::dispatch($log->id, $message);

        return $log;
    }

    /** Called by the queued job: performs the provider call and records the outcome. */
    public function deliver(MessageLog $log, OutboundMessage $message): SendResult
    {
        try {
            /** @var MessageSender $sender */
            $sender = $this->container->make(self::SENDERS[$log->provider_key]);
            $result = $sender->send($message, $this->integrations->credentials($log->provider_key));
        } catch (Throwable $e) {
            // Exception messages can echo request data, so only the class name is kept.
            $result = SendResult::failed('Send failed: '.class_basename($e));
        }

        if ($result->ok) {
            $log->forceFill(['provider_message_id' => $result->providerMessageId])->save();
            $log->advanceTo(MessageStatus::Sent);
        } else {
            $log->advanceTo(MessageStatus::Failed, $result->error);
        }

        return $result;
    }

    private function resolveProvider(IntegrationCategory $channel): ?string
    {
        $setting = $this->integrations->primary($channel);

        return $setting !== null && isset(self::SENDERS[$setting->provider]) ? $setting->provider : null;
    }
}
