<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Coaching sessions (Sprint 4A, S4-5) and every answer a learner gives in a
 * coaching session or a test (4C adds the test attempts).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coach_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('language', 8);
            $table->string('status', 12)->default('in_progress')->comment('in_progress, done');
            $table->string('source', 8)->default('online')->comment('online, offline');
            $table->unsignedTinyInteger('level_start');
            $table->unsignedTinyInteger('level_end');
            $table->boolean('explanation_seen')->default(false);
            $table->json('state');
            $table->json('summary')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['learner_profile_id', 'topic_id', 'status']);
        });

        Schema::create('assessment_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('coach_session_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('assessment_attempt_id')->nullable()->index();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_version_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('difficulty');
            $table->json('response');
            $table->boolean('correct');
            $table->decimal('partial', 4, 3)->default(0);
            $table->string('misconception', 300)->nullable();
            $table->json('skills')->nullable();
            $table->unsignedInteger('ms')->nullable();
            $table->timestamp('answered_at');
            $table->index(['learner_profile_id', 'topic_id', 'answered_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_responses');
        Schema::dropIfExists('coach_sessions');
    }
};
