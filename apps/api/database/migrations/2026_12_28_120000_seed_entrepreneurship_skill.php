<?php

declare(strict_types=1);

use Database\Seeders\EntrepreneurshipSkillSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Sprint 23A: the Entrepreneurship skill (venture builder challenges with verified reference plans). */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('strength_areas')->exists()) {
            (new EntrepreneurshipSkillSeeder)->run();
        }
    }

    public function down(): void
    {
        DB::table('skills')->where('key', 'entrepreneurship')->delete();
    }
};
