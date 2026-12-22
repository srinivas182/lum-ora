<?php

declare(strict_types=1);

namespace App\Domain\Workbench\Code;

/** Variables of one scope (global, or one function call). */
final class CodeScope
{
    /** @var array<string, mixed> */
    public array $vars = [];
}
