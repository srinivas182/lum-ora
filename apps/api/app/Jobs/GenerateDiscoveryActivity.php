<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Discovery\DiscoveryGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** "Generate now" from HQ → Discovery (Sprint 7B). */
final class GenerateDiscoveryActivity implements ShouldQueue
{
    use Queueable;

    public int $timeout = 300;

    public function __construct(public readonly string $world, public readonly ?string $focus = null) {}

    public function handle(DiscoveryGenerator $generator): void
    {
        $generator->generate($this->world, $this->focus);
    }
}
