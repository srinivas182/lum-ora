<?php

declare(strict_types=1);

use Database\Seeders\BadgeSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Early learning games (Sprint 11A, S11-1…S11-3): one row per round played.
 * No scores are shown to children; the rows drive the quiet level changes,
 * learning days and Strength Map evidence.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_plays', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->string('game', 16);
            $t->unsignedTinyInteger('level');
            $t->unsignedTinyInteger('correct');
            $t->unsignedTinyInteger('total');
            $t->unsignedSmallInteger('seconds');
            $t->string('language', 4)->default('en');
            $t->timestamp('played_at');
            $t->index(['learner_profile_id', 'game', 'played_at']);
        });
        // The "Little player" badge (five games).
        (new BadgeSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('game_plays');
    }
};
