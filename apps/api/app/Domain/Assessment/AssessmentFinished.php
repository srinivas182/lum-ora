<?php

declare(strict_types=1);

namespace App\Domain\Assessment;

/** A topic check or test was finished (mastery listens from Sprint 4D). */
final readonly class AssessmentFinished
{
    public function __construct(public int $attemptId) {}
}
