<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Skills Workbench (Sprint 9, spec §4.2): skills with levels and build
 * challenges, learners' attempts (the design and the server's test result),
 * portfolio items (screens in Sprint 10) and licensed 3D models.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skills', function (Blueprint $t): void {
            $t->id();
            $t->string('key', 40)->unique();
            $t->jsonb('name');
            $t->jsonb('description');
            $t->string('icon', 16);
            $t->string('colour', 7)->default('#F4B740');
            $t->jsonb('areas'); // {area: weight}
            $t->unsignedTinyInteger('age_from');
            $t->unsignedTinyInteger('age_to');
            $t->string('status', 12)->default('draft'); // draft | published | withdrawn
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });
        Schema::create('skill_levels', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('skill_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('number');
            $t->jsonb('name');
            $t->timestamps();
            $t->unique(['skill_id', 'number']);
        });
        Schema::create('model_assets', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('name', 80);
            $t->string('path');
            $t->unsignedInteger('bytes');
            $t->string('licence', 12); // cc0 | cc-by | purchased | own
            $t->string('source_url', 300)->nullable();
            $t->string('attribution', 200)->nullable();
            $t->string('proof_path')->nullable();
            $t->string('status', 12)->default('pending'); // pending | approved | withdrawn
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('challenges', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('skill_level_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('position')->default(1);
            $t->jsonb('title');
            $t->jsonb('brief');
            $t->jsonb('scene');
            $t->jsonb('parts'); // allowed parts
            $t->jsonb('tests');
            $t->jsonb('steps'); // [{text {en,zu}, check?, hint {en,zu}}]
            $t->jsonb('start')->nullable(); // parts already placed
            $t->jsonb('solution')->nullable(); // HQ's reference design; must pass to publish
            $t->jsonb('model_ids')->nullable();
            $t->unsignedTinyInteger('minutes')->default(10);
            $t->string('status', 12)->default('draft');
            $t->unsignedInteger('version')->default(1);
            $t->timestamps();
        });
        Schema::create('challenge_attempts', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('challenge_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('version');
            $t->jsonb('design');
            $t->jsonb('result')->nullable();
            $t->unsignedSmallInteger('tests_run')->default(0);
            $t->unsignedTinyInteger('hints_used')->default(0);
            $t->timestamp('passed_at')->nullable();
            $t->timestamps();
            $t->index(['learner_profile_id', 'challenge_id']);
        });
        Schema::create('portfolio_items', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 16); // challenge (Sprint 9); project, badge, milestone (Sprint 10)
            $t->string('ref', 80);
            $t->jsonb('title');
            $t->jsonb('summary');
            $t->jsonb('snapshot')->nullable();
            $t->timestamps();
            $t->unique(['learner_profile_id', 'kind', 'ref']);
        });
    }

    public function down(): void
    {
        foreach (['portfolio_items', 'challenge_attempts', 'challenges', 'model_assets', 'skill_levels', 'skills'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
