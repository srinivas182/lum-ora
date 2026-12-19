<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Discovery\DiscoveryGenerator;
use Illuminate\Console\Command;

/** Weekly: keep every world stocked with discovery activities (Sprint 7B, S7-5). */
final class DiscoveryTopUp extends Command
{
    protected $signature = 'discovery:top-up';

    protected $description = 'Generate and check new discovery activities where a world is running low';

    public function handle(DiscoveryGenerator $generator): int
    {
        if (! $generator->available()) {
            $this->warn('No AI provider is connected; nothing generated.');

            return self::SUCCESS;
        }
        foreach ($generator->topUp() as $world => $n) {
            $this->info("{$world}: {$n} new");
        }

        return self::SUCCESS;
    }
}
