<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Discovery\DiscoveryImages;
use App\Models\DiscoveryActivity;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Makes the pictures for one discovery activity (Sprint 7B). */
final class IllustrateDiscoveryActivity implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $timeout = 900;

    public function __construct(public readonly int $activityId) {}

    public function uniqueId(): string
    {
        return (string) $this->activityId;
    }

    public function handle(DiscoveryImages $images): void
    {
        $activity = DiscoveryActivity::query()->find($this->activityId);
        if ($activity !== null && $activity->status === 'published') {
            $images->illustrate($activity);
        }
    }
}
