<?php

declare(strict_types=1);

use Database\Seeders\BadgeSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Badges engine (Sprint 10C, S10-5): names in English and isiZulu, a
 * data-driven rule ({event, count}), an avatar item it unlocks, and whether
 * HQ has edited it (a re-seed never overwrites HQ's wording).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('badges', function (Blueprint $t): void {
            $t->jsonb('title')->nullable();
            $t->jsonb('about')->nullable();
            $t->jsonb('rule')->nullable();
            $t->string('avatar_item_key', 40)->nullable();
            $t->string('source', 8)->default('seed');
        });
        // Badges are reference data (like the Sprint 4 learning badges): loaded here so every environment has them.
        (new BadgeSeeder)->run();
    }

    public function down(): void
    {
        Schema::table('badges', fn (Blueprint $t) => $t->dropColumn(['title', 'about', 'rule', 'avatar_item_key', 'source']));
    }
};
