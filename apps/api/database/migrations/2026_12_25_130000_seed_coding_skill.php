<?php

declare(strict_types=1);

use Database\Seeders\CodingSkillSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Sprint 19A: the Coding & Tech skill (code-lab challenges with verified reference programs). */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('strength_areas')->exists()) {
            (new CodingSkillSeeder)->run();
        }
    }

    public function down(): void
    {
        DB::table('skills')->where('key', 'coding')->delete();
    }
};
