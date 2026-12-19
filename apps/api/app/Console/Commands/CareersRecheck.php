<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Careers\CareerWriter;
use Illuminate\Console\Command;

final class CareersRecheck extends Command
{
    protected $signature = 'careers:recheck {--limit=20}';

    protected $description = 'Write and fact-check again careers not checked within the re-check period';

    public function handle(CareerWriter $writer): int
    {
        if (! $writer->available()) {
            $this->warn('No AI provider is connected; nothing written.');

            return self::SUCCESS;
        }
        $r = $writer->recheck((int) $this->option('limit'));
        $this->info("Published {$r['published']}, not yet passed {$r['failed']}.");

        return self::SUCCESS;
    }
}
