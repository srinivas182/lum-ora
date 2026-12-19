<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Careers\Video\CareerVideoStudio;
use Illuminate\Console\Command;

/** Sprint 8D: polls renders, writes missing scripts and starts videos within the monthly cap. */
final class CareerVideosRun extends Command
{
    protected $signature = 'career-videos:run {--scripts=10}';

    protected $description = 'Career Video Studio: poll renders, write and check scripts, start new videos within the cap';

    public function handle(CareerVideoStudio $studio): int
    {
        $r = $studio->run((int) $this->option('scripts'));
        $this->info("Polled {$r['polled']}, scripts passed {$r['scripted']}, videos started {$r['started']}.");

        return self::SUCCESS;
    }
}
