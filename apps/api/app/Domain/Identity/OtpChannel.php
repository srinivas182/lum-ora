<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Domain\Integrations\IntegrationCategory;

enum OtpChannel: string
{
    case WhatsApp = 'whatsapp';
    case Sms = 'sms';
    case Email = 'email';

    public function category(): IntegrationCategory
    {
        return match ($this) {
            self::WhatsApp => IntegrationCategory::WhatsApp,
            self::Sms => IntegrationCategory::Sms,
            self::Email => IntegrationCategory::Email,
        };
    }
}
