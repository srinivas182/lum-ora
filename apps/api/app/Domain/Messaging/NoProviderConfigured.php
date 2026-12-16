<?php

declare(strict_types=1);

namespace App\Domain\Messaging;

use App\Domain\Integrations\IntegrationCategory;
use RuntimeException;

/** No enabled provider for a channel. HQ must set one up in HQ → Integrations. */
final class NoProviderConfigured extends RuntimeException
{
    public static function for(IntegrationCategory $channel): self
    {
        return new self("No {$channel->label()} provider is enabled. Set one up in HQ → Integrations.");
    }
}
