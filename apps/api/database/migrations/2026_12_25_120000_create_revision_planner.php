<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 18C: exam dates and the revision plan built from weak areas. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_dates', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('subject_id')->constrained();
            $t->string('label', 60)->nullable()->comment('Paper 1, final exam');
            $t->date('date');
            $t->string('source', 8)->default('learner')->comment('learner, school');
            $t->timestamps();
            $t->index(['learner_profile_id', 'date']);
        });
        Schema::create('revision_sessions', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('exam_date_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('subject_id')->constrained();
            $t->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $t->date('date');
            $t->unsignedTinyInteger('minutes');
            $t->string('round', 8)->default('first')->comment('first, again, last');
            $t->string('reason', 160)->nullable();
            $t->string('status', 8)->default('planned')->comment('planned, done, skipped');
            $t->boolean('moved')->default(false);
            $t->timestamps();
            $t->index(['learner_profile_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revision_sessions');
        Schema::dropIfExists('exam_dates');
    }
};
