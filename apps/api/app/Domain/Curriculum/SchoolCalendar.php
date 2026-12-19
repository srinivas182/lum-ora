<?php

declare(strict_types=1);

namespace App\Domain\Curriculum;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The CAPS school term for a date, from the calendar HQ keeps in
 * HQ → Curriculum → School calendar. In a holiday the next term counts (the
 * plan looks ahead); after Term 4 it is the next year's Term 1. Without a
 * calendar for the year, terms follow the usual pattern: Term 1
 * January–March, Term 2 April–June, Term 3 July–September, Term 4
 * October–December.
 */
final class SchoolCalendar
{
    /** @return array{year: int, term: int} */
    public function current(?CarbonInterface $on = null): array
    {
        $date = Carbon::instance($on ?? Carbon::today())->startOfDay();
        $terms = DB::table('school_terms')->where('year', $date->year)->orderBy('term')->get();
        if ($terms->isNotEmpty()) {
            foreach ($terms as $t) {
                if ($date->lte(Carbon::parse($t->ends_on))) {
                    return ['year' => (int) $t->year, 'term' => (int) $t->term];
                }
            }

            return ['year' => $date->year + 1, 'term' => 1];
        }

        return ['year' => $date->year, 'term' => intdiv($date->month - 1, 3) + 1];
    }

    public function term(?CarbonInterface $on = null): int
    {
        return $this->current($on)['term'];
    }
}
