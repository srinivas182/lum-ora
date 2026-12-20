<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 9D: `seed` challenges come from WorkbenchSeeder; `hq` ones are edited in the Skill Builder and never overwritten by a re-seed. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('challenges', fn (Blueprint $t) => $t->string('source', 8)->default('seed'));
        Schema::table('skills', fn (Blueprint $t) => $t->string('source', 8)->default('seed'));
    }

    public function down(): void
    {
        Schema::table('challenges', fn (Blueprint $t) => $t->dropColumn('source'));
        Schema::table('skills', fn (Blueprint $t) => $t->dropColumn('source'));
    }
};
