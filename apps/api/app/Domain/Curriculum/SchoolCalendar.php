<?php

declare(strict_types=1);

namespace App\Domain\Curriculum;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * The CAPS school term for a date. Until HQ holds the official calendar
 * (Sprint 3D), terms follow the usual public-school pattern: Term 1
 * January–March, Term 2 April–June, Term 3 July–September, Term 4
 * October–December.
 */
final class SchoolCalendar
{
    public function term(?CarbonInterface $on = null): int
    {
        $month = ($on ?? Carbon::today())->month;

        return intdiv($month - 1, 3) + 1;
    }
}
