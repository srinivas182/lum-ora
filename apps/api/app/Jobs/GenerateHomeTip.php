<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Family\HomeTips;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Writes a topic's "how to help at home" tip once (Sprint 6D). */
final class GenerateHomeTip implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $topicId, public readonly string $language) {}

    public function uniqueId(): string
    {
        return "{$this->topicId}:{$this->language}";
    }

    public function handle(HomeTips $tips): void
    {
        $tips->generate($this->topicId, $this->language);
    }
}
