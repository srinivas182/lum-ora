<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Personal plan (Sprint 3D, spec §5.3) and the school calendar it follows. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_terms', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('term');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestamps();
            $table->unique(['year', 'term']);
        });

        Schema::create('learner_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grade_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('term');
            $table->string('status', 10)->default('active')->comment('active, replaced');
            $table->string('reason', 40)->comment('onboarding, placement, subjects, grade, term, manual');
            $table->timestamps();
            $table->index(['learner_profile_id', 'status']);
        });

        Schema::create('plan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learner_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10)->comment('grade, catch_up');
            $table->unsignedSmallInteger('position');
            $table->string('reason', 200)->nullable();
            $table->foreignId('needed_for_topic_id')->nullable()->constrained('topics')->nullOnDelete();
            $table->boolean('needs_work')->default(false);
            $table->string('status', 8)->default('todo')->comment('todo, done');
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
            $table->unique(['learner_plan_id', 'topic_id']);
            $table->index(['learner_plan_id', 'subject_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_items');
        Schema::dropIfExists('learner_plans');
        Schema::dropIfExists('school_terms');
    }
};
