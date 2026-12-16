<?php

declare(strict_types=1);

namespace App\Domain\Messaging;

final readonly class SendResult
{
    private function __construct(public bool $ok, public ?string $providerMessageId, public ?string $error) {}

    public static function sent(?string $providerMessageId): self
    {
        return new self(true, $providerMessageId, null);
    }

    public static function failed(string $error): self
    {
        return new self(false, null, mb_substr($error, 0, 500));
    }
}
