<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Careers\CareerLibrary;
use Illuminate\Database\Seeder;

/** Sprint 8B: draft careers from the DHET 2024 high-demand list plus extras; text is written by `careers:top-up`. */
class CareerLibrarySeeder extends Seeder
{
    public function run(CareerLibrary $library): void
    {
        $library->import();
    }
}
