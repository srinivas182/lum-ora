<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 20A: mentors join the same way as teachers (S20-1). A profile is a
 * teacher's or a mentor's; mentors have a job, the strength areas and careers
 * they can talk about, and may volunteer (free sessions).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teacher_profiles', function (Blueprint $t): void {
            $t->string('kind', 10)->default('teacher')->index()->comment('teacher or mentor');
            $t->string('job_title', 120)->nullable();
            $t->string('organisation', 120)->nullable();
            $t->jsonb('areas')->nullable()->comment('Strength Map area keys (mentors)');
            $t->jsonb('careers')->nullable()->comment('career slugs (mentors)');
            $t->boolean('volunteer')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('teacher_profiles', function (Blueprint $t): void {
            $t->dropColumn(['kind', 'job_title', 'organisation', 'areas', 'careers', 'volunteer']);
        });
    }
};
