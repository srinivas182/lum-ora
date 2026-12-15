<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lumora's own curriculum, aligned to CAPS (Grades R–12) and the National
 * Curriculum Framework for early years. Topics are authored in the Content
 * Studio (Sprints 3–5); only the structure is seeded in Sprint 0.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('phases', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name', 80);
            $table->unsignedTinyInteger('sort');
            $table->timestamps();
        });

        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('phase_id')->constrained()->restrictOnDelete();
            $table->string('code', 8)->unique()->comment('EY1–EY4, R, 1–12');
            $table->string('name', 60);
            $table->unsignedTinyInteger('typical_age')->comment('Age at the start of the year');
            $table->unsignedTinyInteger('sort')->unique();
            $table->timestamps();
        });

        Schema::create('subjects', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name', 120);
            $table->string('kind', 16)->default('core')->comment('core, language, elective, early_learning');
            $table->string('language', 8)->nullable()->comment('Language code for language subjects');
            $table->string('language_level', 4)->nullable()->comment('HL, FAL or SAL');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('grade_subject', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grade_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->boolean('is_compulsory')->default(true);
            $table->unsignedTinyInteger('terms')->default(4);
            $table->unique(['grade_id', 'subject_id']);
        });

        Schema::create('topics', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('grade_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('term')->comment('1–4');
            $table->unsignedSmallInteger('sequence');
            $table->string('title', 160);
            $table->text('summary')->nullable();
            $table->string('caps_reference', 120)->nullable();
            $table->string('status', 16)->default('draft')->index()->comment('draft, in_review, published, archived');
            $table->timestamps();
            $table->unique(['grade_id', 'subject_id', 'term', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('topics');
        Schema::dropIfExists('grade_subject');
        Schema::dropIfExists('subjects');
        Schema::dropIfExists('grades');
        Schema::dropIfExists('phases');
    }
};
