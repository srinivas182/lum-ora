<?php

declare(strict_types=1);

namespace App\Domain\Workbench\Code;

/** A list value: shared by reference, as lists are in code.ts. */
final class CodeList
{
    /** @param list<mixed> $items */
    public function __construct(public array $items = []) {}
}
