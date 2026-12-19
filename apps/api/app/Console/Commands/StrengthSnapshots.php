<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Strengths\StrengthMap;
use App\Models\LearnerProfile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Monthly Strength Map snapshots (Sprint 7A) for "how my map changed". */
final class StrengthSnapshots extends Command
{
    protected $signature = 'strengths:snapshot {--month= : YYYY-MM, default last month}';

    protected $description = 'Save each learner’s Strength Map for the month';

    public function handle(StrengthMap $map): int
    {
        $option = $this->option('month');
        $month = is_string($option) && preg_match('/^\d{4}-\d{2}$/', $option) === 1 ? now()->setDate((int) substr($option, 0, 4), (int) substr($option, 5, 2), 1) : now()->subMonthNoOverflow();
        $count = 0;
        LearnerProfile::query()->whereIn('id', DB::table('strength_evidence')->select('learner_profile_id')->distinct())
            ->chunkById(200, function ($learners) use ($map, $month, &$count): void {
                foreach ($learners as $learner) {
                    $map->snapshot($learner, $month);
                    $count++;
                }
            });
        $this->info("Snapshots saved: {$count}");

        return self::SUCCESS;
    }
}
