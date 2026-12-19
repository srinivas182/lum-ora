<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Content\ContentEngine;
use App\Models\ContentJob;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Fills one topic's content in one language (S3-9). One at a time per topic and language. */
final class GenerateTopicContent implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public int $contentJobId) {}

    public function uniqueId(): string
    {
        return (string) $this->contentJobId;
    }

    public function handle(ContentEngine $engine): void
    {
        $job = ContentJob::query()->find($this->contentJobId);
        if ($job !== null && in_array($job->status, ['queued', 'paused'], true)) {
            $engine->fill($job);
        }
    }
}
