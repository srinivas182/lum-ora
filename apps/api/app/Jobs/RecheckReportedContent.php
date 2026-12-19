<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Content\ContentReports;
use App\Models\ContentReport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class RecheckReportedContent implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public int $reportId) {}

    public function handle(ContentReports $reports): void
    {
        $report = ContentReport::query()->find($this->reportId);
        if ($report !== null && $report->resolved_at === null) {
            $reports->recheck($report);
        }
    }
}
