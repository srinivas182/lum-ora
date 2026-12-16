<?php

declare(strict_types=1);

namespace App\Domain\Identity;

/** A phone number or email address the person has just proved they control. */
final readonly class VerifiedDestination
{
    public function __construct(public string $value, public OtpPurpose $purpose) {}

    public function isEmail(): bool
    {
        return str_contains($this->value, '@');
    }
}
