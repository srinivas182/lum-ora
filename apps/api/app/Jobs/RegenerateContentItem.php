<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Content\ContentEngine;
use App\Models\ContentItem;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Writes a replacement for a withdrawn item. */
final class RegenerateContentItem implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public int $contentItemId) {}

    public function handle(ContentEngine $engine): void
    {
        $item = ContentItem::query()->find($this->contentItemId);
        if ($item !== null && $item->status === 'withdrawn' && $engine->withinBudget()) {
            $engine->replace($item);
        }
    }
}
