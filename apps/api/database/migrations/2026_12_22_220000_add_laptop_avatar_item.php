<?php

declare(strict_types=1);

use Database\Seeders\AvatarItemSeeder;
use Database\Seeders\CareerSimulationSeeder;
use Illuminate\Database\Migrations\Migration;

/** Sprint 14B: the laptop (earned in the software developer simulation) and the two new launch simulations. */
return new class extends Migration
{
    public function up(): void
    {
        (new AvatarItemSeeder)->run();
        (new CareerSimulationSeeder)->run();
    }

    public function down(): void {}
};
