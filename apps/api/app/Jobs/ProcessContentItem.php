<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Content\ContentEngine;
use App\Models\ContentItem;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** HQ "Try again" on a draft: three fresh attempts through the checks. */
final class ProcessContentItem implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $contentItemId) {}

    public function handle(ContentEngine $engine): void
    {
        $item = ContentItem::query()->find($this->contentItemId);
        if ($item !== null && $item->status === 'checking') {
            $engine->process($item);
        }
    }
}
