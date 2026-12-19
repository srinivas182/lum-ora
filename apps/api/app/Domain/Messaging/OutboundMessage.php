<?php

declare(strict_types=1);

namespace App\Domain\Messaging;

use App\Domain\Integrations\IntegrationCategory;
use InvalidArgumentException;

/**
 * A message to send through WhatsApp, SMS or email.
 *
 * $otpCode is set for one-time codes: WhatsApp then uses the approved
 * authentication template instead of free text. The message (and so the code)
 * only travels inside encrypted queue jobs and is never logged.
 */
final readonly class OutboundMessage
{
    /**
     * @param  array{name: string, language?: string, params?: list<string>, buttons?: list<string>}|null  $template  WhatsApp template (Sprint 6C), for messages outside the 24-hour window
     */
    public function __construct(
        public IntegrationCategory $channel,
        public string $to,
        public string $text,
        public string $purpose = 'general',
        public ?string $subject = null,
        public ?string $otpCode = null,
        public ?array $template = null,
    ) {
        if (! in_array($channel, [IntegrationCategory::WhatsApp, IntegrationCategory::Sms, IntegrationCategory::Email], true)) {
            throw new InvalidArgumentException("{$channel->value} is not a messaging channel.");
        }
    }

    public function isTest(): bool
    {
        return $this->purpose === 'test';
    }
}
