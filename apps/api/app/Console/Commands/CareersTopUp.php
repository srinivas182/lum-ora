<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Careers\CareerWriter;
use Illuminate\Console\Command;

final class CareersTopUp extends Command
{
    protected $signature = 'careers:top-up {--limit=20}';

    protected $description = 'Write and fact-check career records that are still drafts';

    public function handle(CareerWriter $writer): int
    {
        if (! $writer->available()) {
            $this->warn('No AI provider is connected; nothing written.');

            return self::SUCCESS;
        }
        $r = $writer->topUp((int) $this->option('limit'));
        $this->info("Published {$r['published']}, not yet passed {$r['failed']}.");

        return self::SUCCESS;
    }
}
