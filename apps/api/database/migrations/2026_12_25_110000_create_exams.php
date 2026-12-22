<?php

declare(strict_types=1);

use Database\Seeders\ExamPaperSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 18B: term tests, timed tests and matric mock exams (paper outlines kept in HQ → Exams). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exam_papers', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $t->string('grade_code', 8)->default('12');
            $t->string('code', 8)->comment('P1, P2, P3');
            $t->string('title', 120);
            $t->unsignedSmallInteger('minutes');
            $t->unsignedSmallInteger('total_marks');
            $t->json('sections')->comment('[{title, marks, keywords: [topic title words]}]');
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['subject_id', 'grade_code', 'code']);
        });
        Schema::create('exam_attempts', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 8)->comment('term, timed, mock');
            $t->foreignId('subject_id')->constrained();
            $t->foreignId('exam_paper_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedTinyInteger('term')->nullable();
            $t->string('title', 160);
            $t->string('language', 8)->default('en');
            $t->unsignedSmallInteger('minutes');
            $t->json('items')->comment('[{id, marks, section, topic_id}] in order');
            $t->unsignedSmallInteger('position')->default(0);
            $t->string('status', 12)->default('in_progress')->index()->comment('in_progress, paused, done');
            $t->timestamp('started_at');
            $t->timestamp('deadline_at');
            $t->unsignedInteger('seconds_left_when_paused')->nullable();
            $t->boolean('paused_once')->default(false);
            $t->timestamp('finished_at')->nullable();
            $t->decimal('marks_got', 6, 2)->nullable();
            $t->unsignedSmallInteger('marks_total')->default(0);
            $t->decimal('score', 5, 2)->nullable();
            $t->json('result')->nullable();
            $t->timestamps();
            $t->index(['learner_profile_id', 'kind', 'status']);
        });
        Schema::table('assessment_responses', function (Blueprint $t): void {
            $t->unsignedBigInteger('exam_attempt_id')->nullable()->index();
        });
        (new ExamPaperSeeder)->run(); // no-op on an empty database; DatabaseSeeder runs it again
    }

    public function down(): void
    {
        Schema::table('assessment_responses', fn (Blueprint $t) => $t->dropColumn('exam_attempt_id'));
        Schema::dropIfExists('exam_attempts');
        Schema::dropIfExists('exam_papers');
    }
};
