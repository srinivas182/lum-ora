<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Strengths\StrengthDefaults;
use Illuminate\Database\Seeder;

/** Sprint 7A: the default subject → strength area map (idempotent). */
class StrengthMapSeeder extends Seeder
{
    public function run(): void
    {
        StrengthDefaults::applySubjectMap();
    }
}
