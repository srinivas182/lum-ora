<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Onboarding progress, goals and the placement check (Sprint 3C). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learner_profiles', function (Blueprint $table) {
            $table->json('onboarding')->nullable()->comment('steps done and in-progress answers');
        });

        Schema::create('learner_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->string('goal_key', 32);
            $table->string('text', 200)->nullable();
            $table->timestamps();
            $table->unique(['learner_profile_id', 'goal_key']);
        });

        Schema::create('placement_sessions', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grade_id')->constrained()->cascadeOnDelete();
            $table->string('language', 8);
            $table->string('status', 12)->default('in_progress')->comment('in_progress, done, abandoned');
            $table->json('state');
            $table->foreignId('start_topic_id')->nullable()->constrained('topics')->nullOnDelete();
            $table->foreignId('secure_topic_id')->nullable()->constrained('topics')->nullOnDelete();
            $table->json('gaps')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['learner_profile_id', 'subject_id', 'status']);
        });

        Schema::create('placement_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('placement_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->smallInteger('level');
            $table->unsignedTinyInteger('difficulty');
            $table->json('answer');
            $table->boolean('correct');
            $table->unsignedInteger('ms')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('placement_answers');
        Schema::dropIfExists('placement_sessions');
        Schema::dropIfExists('learner_goals');
        Schema::table('learner_profiles', fn (Blueprint $table) => $table->dropColumn('onboarding'));
    }
};
