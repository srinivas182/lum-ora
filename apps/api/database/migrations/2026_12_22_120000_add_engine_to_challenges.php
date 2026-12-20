<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 10 (S10-1): a challenge is a Workbench `build`, a virtual `lab` or a `make` (Make & show). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('challenges', fn (Blueprint $t) => $t->string('engine', 8)->default('build'));
    }

    public function down(): void
    {
        Schema::table('challenges', fn (Blueprint $t) => $t->dropColumn('engine'));
    }
};
