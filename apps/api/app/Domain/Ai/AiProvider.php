<?php

declare(strict_types=1);

namespace App\Domain\Ai;

interface AiProvider
{
    public function key(): string;

    /** @param  array<string, mixed>  $credentials */
    public function complete(AiRequest $request, array $credentials): AiResponse;
}
