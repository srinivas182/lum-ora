<?php

declare(strict_types=1);

namespace App\Domain\Lum;

use RuntimeException;

/** Lum AI can't answer now, with a kind message for the learner (test lock, limit, consent, plan). */
final class LumUnavailable extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }
}
