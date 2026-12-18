<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Curriculum Map (Sprint 3A): subject choice rules per grade, versioned topic
 * lists per subject and grade, outcomes, prerequisites across grades, and the
 * subjects each learner takes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $table) {
            $table->string('caps_code', 24)->nullable()->after('code');
            $table->unsignedSmallInteger('sort')->default(100)->after('is_active');
            $table->string('colour', 7)->nullable()->after('sort');
            $table->string('icon', 24)->nullable()->after('colour');
        });

        Schema::table('grade_subject', function (Blueprint $table) {
            $table->string('selection', 24)->default('fixed')->comment('fixed, home_language, additional_language, maths, elective');
        });

        Schema::create('curriculum_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grade_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->string('label', 80);
            $table->string('status', 12)->default('draft')->comment('draft, active, retired, failed');
            $table->string('source', 12)->comment('dbe_pdf, csv, manual');
            $table->string('source_file', 191)->nullable();
            $table->json('checks')->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('activated_at')->nullable();
            $table->timestamps();
            $table->index(['grade_id', 'subject_id', 'status']);
        });

        Schema::table('topics', function (Blueprint $table) {
            $table->foreignId('curriculum_version_id')->nullable()->after('subject_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('weeks')->nullable()->after('sequence');
            $table->unsignedSmallInteger('weight')->default(1)->after('weeks');
            $table->dropUnique(['grade_id', 'subject_id', 'term', 'sequence']);
            $table->unique(['curriculum_version_id', 'term', 'sequence']);
        });

        Schema::create('outcomes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('code', 24)->nullable();
            $table->text('statement');
            $table->unsignedSmallInteger('sort')->default(0);
        });

        Schema::create('topic_prerequisites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requires_topic_id')->constrained('topics')->cascadeOnDelete();
            $table->string('strength', 10)->default('essential')->comment('essential, helpful');
            $table->unique(['topic_id', 'requires_topic_id']);
        });

        Schema::create('learner_subjects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->foreignId('grade_id')->constrained()->cascadeOnDelete();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('chosen_at');
            $table->unique(['learner_profile_id', 'subject_id', 'grade_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learner_subjects');
        Schema::dropIfExists('topic_prerequisites');
        Schema::dropIfExists('outcomes');
        Schema::table('topics', function (Blueprint $table) {
            $table->dropUnique(['curriculum_version_id', 'term', 'sequence']);
            $table->dropConstrainedForeignId('curriculum_version_id');
            $table->dropColumn(['weeks', 'weight']);
            $table->unique(['grade_id', 'subject_id', 'term', 'sequence']);
        });
        Schema::dropIfExists('curriculum_versions');
        Schema::table('grade_subject', fn (Blueprint $table) => $table->dropColumn('selection'));
        Schema::table('subjects', fn (Blueprint $table) => $table->dropColumn(['caps_code', 'sort', 'colour', 'icon']));
    }
};
