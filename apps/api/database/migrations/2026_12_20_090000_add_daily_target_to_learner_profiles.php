<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 5A: how many topics "Today" offers; null means the world's default. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learner_profiles', function (Blueprint $table): void {
            $table->unsignedTinyInteger('daily_target')->nullable()->after('onboarding')->comment('1-6; null = world default');
        });
    }

    public function down(): void
    {
        Schema::table('learner_profiles', fn (Blueprint $table) => $table->dropColumn('daily_target'));
    }
};
