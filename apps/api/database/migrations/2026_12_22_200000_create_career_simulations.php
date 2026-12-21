<?php

declare(strict_types=1);

use Database\Seeders\CareerSimulationSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Career simulations (Sprint 13B, S13-3 to S13-5): scripted days of scenes
 * with an AI role-play character, and each learner's run through them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('career_simulations', function (Blueprint $t): void {
            $t->id();
            $t->string('key', 60)->unique();
            $t->foreignId('career_id')->nullable()->constrained()->nullOnDelete();
            $t->jsonb('title');
            $t->jsonb('summary');
            $t->jsonb('worlds');
            $t->unsignedSmallInteger('minutes')->default(15);
            $t->jsonb('outfit');
            $t->jsonb('scenes');
            $t->string('status', 12)->default('draft');
            $t->string('source', 12)->default('seeded');
            $t->unsignedSmallInteger('sort')->default(50);
            $t->timestamps();
        });
        Schema::create('simulation_runs', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('career_simulation_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('scene')->default(0);
            $t->jsonb('choices')->nullable();
            $t->jsonb('turns')->nullable();
            $t->string('reflection', 1000)->nullable();
            $t->boolean('flagged')->default(false);
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->index(['learner_profile_id', 'career_simulation_id']);
        });
        (new CareerSimulationSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('simulation_runs');
        Schema::dropIfExists('career_simulations');
    }
};
