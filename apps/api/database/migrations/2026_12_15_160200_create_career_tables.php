<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * South African career guidance data (Phase 2, Sprints 13–19): careers,
 * institutions and their programmes, subject and APS requirements, bursaries
 * and opportunities (internships, job shadowing, learnerships). Built from
 * publicly available sources and maintained in the HQ console.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('careers', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('title', 160);
            $table->text('summary')->nullable();
            $table->json('strengths')->nullable()->comment('Strength Map tags this career matches');
            $table->string('demand', 16)->nullable()->comment('scarce, growing, stable');
            $table->string('status', 16)->default('draft')->index();
            $table->timestamps();
        });

        Schema::create('institutions', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('name', 160);
            $table->string('type', 24)->comment('university, university_of_technology, tvet, private');
            $table->string('province', 4)->nullable();
            $table->string('website')->nullable();
            $table->json('aps_method')->nullable()->comment('How this institution calculates APS');
            $table->timestamps();
        });

        Schema::create('programmes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('institution_id')->constrained()->cascadeOnDelete();
            $table->string('name', 200);
            $table->string('qualification', 32)->comment('degree, diploma, higher_certificate, nc_v');
            $table->unsignedTinyInteger('nqf_level')->nullable();
            $table->unsignedTinyInteger('min_aps')->nullable();
            $table->unsignedTinyInteger('duration_years')->nullable();
            $table->string('source_url')->nullable();
            $table->unsignedSmallInteger('requirements_year')->nullable()->comment('Admission year the requirements apply to');
            $table->timestamps();
        });

        Schema::create('programme_subject_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('programme_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('min_level')->comment('NSC achievement level 1–7');
            $table->unique(['programme_id', 'subject_id']);
        });

        Schema::create('career_programme', function (Blueprint $table) {
            $table->foreignId('career_id')->constrained()->cascadeOnDelete();
            $table->foreignId('programme_id')->constrained()->cascadeOnDelete();
            $table->primary(['career_id', 'programme_id']);
        });

        Schema::create('bursaries', function (Blueprint $table) {
            $table->id();
            $table->string('name', 200);
            $table->string('provider', 160);
            $table->json('fields')->nullable()->comment('Study fields covered');
            $table->text('requirements')->nullable();
            $table->date('opens_on')->nullable();
            $table->date('closes_on')->nullable()->index();
            $table->string('url')->nullable();
            $table->string('status', 16)->default('draft')->index();
            $table->timestamps();
        });

        Schema::create('opportunities', function (Blueprint $table) {
            $table->id();
            $table->string('type', 24)->comment('internship, job_shadowing, learnership, competition');
            $table->string('title', 200);
            $table->string('organisation', 160);
            $table->string('province', 4)->nullable();
            $table->unsignedTinyInteger('min_age')->nullable();
            $table->date('closes_on')->nullable()->index();
            $table->string('url')->nullable();
            $table->string('status', 16)->default('draft')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['opportunities', 'bursaries', 'career_programme', 'programme_subject_requirements', 'programmes', 'institutions', 'careers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
