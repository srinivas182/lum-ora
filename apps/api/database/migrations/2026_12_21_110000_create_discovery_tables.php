<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Discovery activities (Sprint 7B, spec §4.2; S7-5). Activities are generated
 * and checked automatically; HQ can edit, withdraw or add. Text is stored in
 * English and isiZulu ({"en": …, "zu": …}).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discovery_images', function (Blueprint $t): void {
            $t->id();
            $t->uuid()->unique();
            $t->string('path');
            $t->string('prompt', 600);
            $t->jsonb('tags'); // area, world, setting, people
            $t->string('provider', 32);
            $t->string('licence', 120);
            $t->string('status', 16)->default('active'); // active | rejected | withdrawn
            $t->jsonb('checks')->nullable();
            $t->timestamps();
        });

        Schema::create('discovery_activities', function (Blueprint $t): void {
            $t->id();
            $t->uuid()->unique();
            $t->string('world', 8); // little | rising | future
            $t->string('kind', 16); // picture_choice | play | scenario | ability | day_in
            $t->string('focus', 32)->nullable(); // the area it was written for
            $t->string('setting', 16)->nullable(); // township | rural | city | coastal
            $t->jsonb('title');
            $t->jsonb('intro');
            $t->unsignedTinyInteger('minutes')->default(3);
            $t->string('status', 16)->default('draft'); // draft | published | rejected | withdrawn
            $t->string('source', 8)->default('ai'); // ai | hq | builtin
            $t->jsonb('checks')->nullable();
            $t->unsignedInteger('version')->default(1);
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            $t->index(['world', 'status']);
        });

        Schema::create('discovery_items', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('discovery_activity_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('position');
            $t->string('kind', 8)->default('choice'); // choice | ability
            $t->jsonb('prompt');
            $t->unsignedTinyInteger('difficulty')->nullable();
            $t->foreignId('discovery_image_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::create('discovery_options', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('discovery_item_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('position');
            $t->jsonb('label');
            $t->string('icon', 16)->nullable(); // built-in illustration (emoji)
            $t->foreignId('discovery_image_id')->nullable()->constrained()->nullOnDelete();
            $t->jsonb('signals'); // [{area, kind, value}]
            $t->boolean('correct')->default(false);
        });

        Schema::create('discovery_activity_versions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('discovery_activity_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('number');
            $t->jsonb('body');
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('created_at');
        });

        Schema::create('discovery_attempts', function (Blueprint $t): void {
            $t->id();
            $t->uuid()->unique();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('discovery_activity_id')->constrained()->cascadeOnDelete();
            $t->timestamp('started_at');
            $t->timestamp('finished_at')->nullable();
            $t->index(['learner_profile_id', 'discovery_activity_id']);
        });

        Schema::create('discovery_responses', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('discovery_attempt_id')->constrained()->cascadeOnDelete();
            $t->foreignId('discovery_item_id')->constrained()->cascadeOnDelete();
            $t->foreignId('discovery_option_id')->constrained()->cascadeOnDelete();
            $t->boolean('correct')->nullable();
            $t->timestamp('created_at');
            $t->unique(['discovery_attempt_id', 'discovery_item_id']);
        });
    }

    public function down(): void
    {
        foreach (['discovery_responses', 'discovery_attempts', 'discovery_activity_versions', 'discovery_options', 'discovery_items', 'discovery_activities', 'discovery_images'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
