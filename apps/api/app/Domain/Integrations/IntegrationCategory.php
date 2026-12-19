<?php

declare(strict_types=1);

namespace App\Domain\Integrations;

enum IntegrationCategory: string
{
    case Payments = 'payments';
    case Sms = 'sms';
    case Email = 'email';
    case WhatsApp = 'whatsapp';
    case Ai = 'ai';
    case Speech = 'speech';
    case Video = 'video';
    case Live = 'live';
    case Storage = 'storage';
    case Push = 'push';
    case Images = 'images';
    case Presenter = 'presenter';

    public function label(): string
    {
        return match ($this) {
            self::Sms => 'SMS',
            self::WhatsApp => 'WhatsApp',
            self::Ai => 'AI',
            self::Live => 'Live classes',
            self::Presenter => 'AI presenter videos',
            default => ucfirst($this->value),
        };
    }
}
