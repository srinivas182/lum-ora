<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Lum\ChunkIndexer;
use App\Models\ContentItem;
use Illuminate\Console\Command;

/** Rebuilds Lum AI's passages from all published content (normally kept up to date on publish). */
final class LumReindex extends Command
{
    protected $signature = 'lum:reindex';

    protected $description = 'Rebuild Lum AI search passages from published content';

    public function handle(ChunkIndexer $indexer): int
    {
        $n = 0;
        ContentItem::query()->with('publishedVersion')->where('status', 'published')->chunkById(200, function ($items) use ($indexer, &$n): void {
            foreach ($items as $item) {
                $n += $indexer->index($item);
            }
        });
        $this->info("Indexed {$n} passages.");

        return self::SUCCESS;
    }
}
