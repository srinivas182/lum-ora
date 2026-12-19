<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Career library (Sprint 8B, spec §4.2; S8-1, S8-5). Careers come from the
 * DHET National List of Occupations in High Demand 2024 (OFO 2021 codes);
 * text is written and fact-checked automatically. Every record keeps its
 * sources and the date it was last checked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('careers', function (Blueprint $t): void {
            $t->string('ofo_code', 12)->nullable()->unique();
            $t->jsonb('name')->nullable(); // {en, zu}
            $t->jsonb('about')->nullable(); // {en, zu}: one or two sentences
            $t->jsonb('day')->nullable(); // {en, zu}: "a day in this job"
            $t->jsonb('skills')->nullable(); // {en: [...], zu: [...]}
            $t->unsignedTinyInteger('nqf_min')->nullable();
            $t->unsignedTinyInteger('nqf_max')->nullable();
            $t->jsonb('sources')->nullable(); // [{label, url}]
            $t->date('checked_at')->nullable();
            $t->string('source_type', 8)->default('seed'); // seed | ai | hq
            $t->jsonb('checks')->nullable();
            $t->string('helper_icon', 16)->nullable(); // "People who help us" (ages 1–7)
        });

        Schema::create('career_areas', function (Blueprint $t): void {
            $t->foreignId('career_id')->constrained()->cascadeOnDelete();
            $t->string('area', 32);
            $t->decimal('weight', 3, 2);
            $t->primary(['career_id', 'area']);
        });

        Schema::create('career_subjects', function (Blueprint $t): void {
            $t->foreignId('career_id')->constrained()->cascadeOnDelete();
            $t->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $t->string('need', 8); // required | helpful
            $t->primary(['career_id', 'subject_id']);
        });

        Schema::create('career_paths', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('career_id')->constrained()->cascadeOnDelete();
            $t->string('route', 16); // university | uot | tvet | learnership | apprenticeship | short_course
            $t->unsignedTinyInteger('nqf');
            $t->jsonb('description'); // {en, zu}
            $t->string('duration', 40)->nullable();
            $t->unsignedTinyInteger('position')->default(1);
        });

        Schema::create('saved_careers', function (Blueprint $t): void {
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('career_id')->constrained()->cascadeOnDelete();
            $t->timestamp('created_at');
            $t->primary(['learner_profile_id', 'career_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_careers');
        Schema::dropIfExists('career_paths');
        Schema::dropIfExists('career_subjects');
        Schema::dropIfExists('career_areas');
        Schema::table('careers', fn (Blueprint $t) => $t->dropColumn(['ofo_code', 'name', 'about', 'day', 'skills', 'nqf_min', 'nqf_max', 'sources', 'checked_at', 'source_type', 'checks', 'helper_icon']));
    }
};
