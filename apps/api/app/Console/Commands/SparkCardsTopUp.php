<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Strengths\SparkCardGenerator;
use Illuminate\Console\Command;

/** Weekly: keep at least 5 published Spark Cards per area (Sprint 7D, S7-5). */
final class SparkCardsTopUp extends Command
{
    protected $signature = 'spark-cards:top-up';

    protected $description = 'Write and check new Spark Cards where an area is running low';

    public function handle(SparkCardGenerator $generator): int
    {
        if (! $generator->available()) {
            $this->warn('No AI provider is connected; nothing generated.');

            return self::SUCCESS;
        }
        foreach ($generator->topUp() as $area => $n) {
            $this->info("{$area}: {$n} new");
        }

        return self::SUCCESS;
    }
}
