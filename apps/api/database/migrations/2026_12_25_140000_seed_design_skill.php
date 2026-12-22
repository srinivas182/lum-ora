<?php

declare(strict_types=1);

use Database\Seeders\DesignSkillSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Sprint 19B: the Creative Design skill (design-canvas challenges with verified reference designs). */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('strength_areas')->exists()) {
            (new DesignSkillSeeder)->run();
        }
    }

    public function down(): void
    {
        DB::table('skills')->where('key', 'design')->delete();
    }
};
