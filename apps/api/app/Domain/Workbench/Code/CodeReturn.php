<?php

declare(strict_types=1);

namespace App\Domain\Workbench\Code;

use RuntimeException;

/** Carries a function's return value up the call (control flow, never shown). */
final class CodeReturn extends RuntimeException
{
    public function __construct(public readonly mixed $value)
    {
        parent::__construct('return');
    }
}
