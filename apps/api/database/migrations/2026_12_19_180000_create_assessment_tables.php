<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Question bank tags, test blueprints and topic checks / tests (Sprint 4C). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('content_items', function (Blueprint $table) {
            $table->string('interaction', 16)->nullable()->after('difficulty');
            $table->json('skills')->nullable()->after('interaction');
            $table->string('bloom', 8)->nullable()->after('skills')->comment('recall, apply, reason');
            $table->unsignedSmallInteger('estimated_seconds')->nullable()->after('bloom');
            $table->boolean('calculator')->default(false)->after('estimated_seconds');
            $table->string('stem_key', 191)->nullable()->after('calculator')->comment('normalised stem for the duplicate check');
            $table->index(['topic_id', 'language', 'interaction']);
            $table->index(['topic_id', 'stem_key']);
        });

        Schema::create('test_blueprints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->nullable()->constrained()->cascadeOnDelete()->comment('null: the default for every topic');
            $table->string('kind', 8)->comment('check, test');
            $table->json('bands')->comment('{"easy": n, "medium": n, "hard": n}: difficulty 1–2, 3, 4–5');
            $table->unsignedTinyInteger('minutes');
            $table->boolean('calculator')->default(false);
            $table->unsignedTinyInteger('pass_percent')->default(70);
            $table->timestamps();
            $table->unique(['topic_id', 'kind']);
        });

        DB::table('test_blueprints')->insert([
            ['topic_id' => null, 'kind' => 'check', 'bands' => json_encode(['easy' => 2, 'medium' => 2, 'hard' => 1]), 'minutes' => 6, 'calculator' => false, 'pass_percent' => 70, 'created_at' => now(), 'updated_at' => now()],
            ['topic_id' => null, 'kind' => 'test', 'bands' => json_encode(['easy' => 3, 'medium' => 5, 'hard' => 4]), 'minutes' => 20, 'calculator' => false, 'pass_percent' => 85, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Schema::create('assessment_attempts', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->foreignId('test_blueprint_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 8);
            $table->string('language', 8);
            $table->string('status', 12)->default('in_progress')->comment('in_progress, done');
            $table->json('items')->comment('content item ids in order');
            $table->unsignedTinyInteger('position')->default(0);
            $table->decimal('score', 5, 2)->nullable()->comment('percent, partial credit counted');
            $table->json('result')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['learner_profile_id', 'topic_id', 'kind']);
            $table->index(['learner_profile_id', 'status']);
        });

        Schema::table('assessment_responses', function (Blueprint $table) {
            $table->foreign('assessment_attempt_id')->references('id')->on('assessment_attempts')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('assessment_responses', fn (Blueprint $table) => $table->dropForeign(['assessment_attempt_id']));
        Schema::dropIfExists('assessment_attempts');
        Schema::dropIfExists('test_blueprints');
        Schema::table('content_items', function (Blueprint $table) {
            $table->dropIndex(['topic_id', 'language', 'interaction']);
            $table->dropIndex(['topic_id', 'stem_key']);
            $table->dropColumn(['interaction', 'skills', 'bloom', 'estimated_seconds', 'calculator', 'stem_key']);
        });
    }
};
