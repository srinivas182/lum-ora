<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Workbench\MakeAndShow;
use App\Models\ChallengeEvidence;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Sprint 10B: runs the Make & show checks for one piece of evidence off the request. */
final class CheckMakeEvidence implements ShouldQueue
{
    use Queueable;

    public int $timeout = 180;

    public function __construct(public int $evidenceId) {}

    public function handle(MakeAndShow $make): void
    {
        $evidence = ChallengeEvidence::query()->find($this->evidenceId);
        if ($evidence !== null && $evidence->status === 'checking') {
            $make->check($evidence);
        }
    }
}
