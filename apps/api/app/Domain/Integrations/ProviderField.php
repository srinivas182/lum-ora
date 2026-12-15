<?php

declare(strict_types=1);

namespace App\Domain\Integrations;

/** One credential or setting a provider needs (shown as a field on HQ → Integrations). */
final readonly class ProviderField
{
    public function __construct(
        public string $key,
        public string $label,
        public bool $secret = true,
        public bool $required = true,
        public ?string $help = null,
    ) {}

    public static function secret(string $key, string $label, ?string $help = null): self
    {
        return new self($key, $label, true, true, $help);
    }

    public static function plain(string $key, string $label, bool $required = true, ?string $help = null): self
    {
        return new self($key, $label, false, $required, $help);
    }
}
