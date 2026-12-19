<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Topic mastery, its history, and badges (Sprint 4D, S4-1, S4-2). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('topic_mastery', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('level', 12)->comment('practising, confident, mastered');
            $table->json('evidence')->nullable();
            $table->timestamp('confident_at')->nullable();
            $table->timestamp('mastered_at')->nullable();
            $table->timestamp('last_practised_at')->nullable();
            $table->boolean('review_due')->default(false);
            $table->timestamps();
            $table->unique(['learner_profile_id', 'topic_id']);
        });

        Schema::create('mastery_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('from', 12)->nullable();
            $table->string('to', 12);
            $table->string('reason', 120);
            $table->timestamp('created_at');
            $table->index(['learner_profile_id', 'created_at']);
        });

        Schema::create('badges', function (Blueprint $table) {
            $table->id();
            $table->string('key', 32)->unique();
            $table->string('name', 60);
            $table->string('description', 200);
            $table->string('icon', 8);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('learner_badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('badge_id')->constrained()->cascadeOnDelete();
            $table->json('context')->nullable();
            $table->timestamp('earned_at');
            $table->timestamp('seen_at')->nullable();
            $table->unique(['learner_profile_id', 'badge_id']);
        });

        // Placeholder names until Lumora signs off the wording (Sprint 4, "Needed from Lumora"); editable in HQ → Settings.
        $now = now();
        DB::table('badges')->insert([
            ['key' => 'first_session', 'name' => 'First steps', 'description' => 'Finished your first coaching session.', 'icon' => '👣', 'sort' => 1, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'first_mastered', 'name' => 'Topic master', 'description' => 'Mastered your first topic.', 'icon' => '🏅', 'sort' => 2, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'five_mastered', 'name' => 'Five strong', 'description' => 'Mastered five topics.', 'icon' => '🖐️', 'sort' => 3, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'term_complete', 'name' => 'Term champion', 'description' => 'Mastered every topic of a subject for a term.', 'icon' => '🏆', 'sort' => 4, 'active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('learner_badges');
        Schema::dropIfExists('badges');
        Schema::dropIfExists('mastery_events');
        Schema::dropIfExists('topic_mastery');
    }
};
