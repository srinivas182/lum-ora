<?php

declare(strict_types=1);

namespace App\Domain\Workbench\Code;

use RuntimeException;

/** A mistake in a learner's program, with the line it is on (shown to the learner). */
final class CodeError extends RuntimeException
{
    public function __construct(string $message, public readonly int $codeLine)
    {
        parent::__construct($message);
    }
}
