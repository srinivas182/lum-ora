<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Teacher onboarding and vetting (Sprint 16B, S16-5): the teacher's profile
 * and rate, their encrypted documents (ID, qualification, SACE, police
 * clearance), the demo lesson and HQ's review of each.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_profiles', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('status', 20)->default('draft')->index();
            $t->string('display_name', 120)->nullable();
            $t->string('bio', 1200)->nullable();
            $t->jsonb('subjects')->nullable();
            $t->jsonb('grades')->nullable();
            $t->jsonb('languages')->nullable();
            $t->string('province', 4)->nullable();
            $t->unsignedSmallInteger('hourly_rate')->nullable();
            $t->string('sace_number', 20)->nullable();
            $t->string('demo_url')->nullable();
            $t->string('demo_notes', 500)->nullable();
            $t->jsonb('demo_scores')->nullable();
            $t->string('demo_review_note', 1000)->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('decision_note', 1000)->nullable();
            $t->timestamps();
        });
        Schema::create('teacher_documents', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('teacher_profile_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 24);
            $t->string('path');
            $t->string('original_name', 191);
            $t->string('mime', 80);
            $t->unsignedInteger('size');
            $t->string('status', 12)->default('pending');
            $t->string('note', 500)->nullable();
            $t->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
            $t->unique(['teacher_profile_id', 'kind']);
        });
        DB::table('notification_types')->insertOrIgnore([
            'key' => 'teacher_application', 'audience' => 'teacher', 'label' => 'Teacher application',
            'description' => 'Updates on your application to teach on Lumora: received, changes needed, approved.',
            'channels' => json_encode(['in_app', 'email', 'whatsapp']), 'defaults' => json_encode(['in_app', 'email']),
            'urgent' => false, 'can_opt_out' => false, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('notification_types')->where('key', 'teacher_application')->delete();
        Schema::dropIfExists('teacher_documents');
        Schema::dropIfExists('teacher_profiles');
    }
};
