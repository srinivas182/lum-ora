<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 5B: one row per learner per South African day with any learning.
 * A day "counts" on the calendar when a session or check was finished, or at
 * least three questions were answered. No streaks are stored or derived.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learning_days', function (Blueprint $table): void {
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('items')->default(0);
            $table->unsignedInteger('seconds')->default(0);
            $table->boolean('completed')->default(false)->comment('a coaching session, check or test was finished');
            $table->timestamps();
            $table->primary(['learner_profile_id', 'date']);
        });
        Schema::table('learner_profiles', function (Blueprint $table): void {
            $table->unsignedTinyInteger('weekly_goal')->default(3)->after('daily_target')->comment('learning days a week, 1-7');
        });
    }

    public function down(): void
    {
        Schema::table('learner_profiles', fn (Blueprint $table) => $table->dropColumn('weekly_goal'));
        Schema::dropIfExists('learning_days');
    }
};
