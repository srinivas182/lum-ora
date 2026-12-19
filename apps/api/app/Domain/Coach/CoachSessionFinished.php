<?php

declare(strict_types=1);

namespace App\Domain\Coach;

/** A coaching session ended (mastery and the plan listen from Sprint 4D). */
final readonly class CoachSessionFinished
{
    public function __construct(public int $sessionId) {}
}
