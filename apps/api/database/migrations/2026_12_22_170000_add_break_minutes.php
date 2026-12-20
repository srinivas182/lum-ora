<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gentle breaks (Sprint 11B, S11-4): a parent's per-child choice. Null uses
 * the world's default from HQ → Settings; 0 turns break reminders off.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learner_profiles', fn (Blueprint $t) => $t->unsignedSmallInteger('break_minutes')->nullable());
    }

    public function down(): void
    {
        Schema::table('learner_profiles', fn (Blueprint $t) => $t->dropColumn('break_minutes'));
    }
};
