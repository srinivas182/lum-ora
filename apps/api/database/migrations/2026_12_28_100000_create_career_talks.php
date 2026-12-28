<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 22A: live Career Talks (watch-only webinars) with registration,
 * reminders, moderated questions and recordings.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('career_talks', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('title', 160);
            $t->text('about');
            $t->string('speaker_name', 120);
            $t->string('speaker_title', 120)->nullable();
            $t->string('speaker_org', 120)->nullable();
            $t->jsonb('careers')->nullable();
            $t->unsignedTinyInteger('age_from')->default(10);
            $t->unsignedTinyInteger('age_to')->default(18);
            $t->timestamp('starts_at')->index();
            $t->unsignedSmallInteger('minutes')->default(45);
            $t->unsignedInteger('capacity')->default(500);
            $t->string('status', 12)->default('draft')->comment('draft, scheduled, ended, cancelled');
            $t->string('speaker_token_hash', 64)->nullable()->unique();
            $t->string('room', 80)->nullable();
            $t->timestamp('speaker_joined_at')->nullable();
            $t->unsignedInteger('peak_viewers')->default(0);
            $t->string('egress_id', 80)->nullable()->index();
            $t->string('recording_key')->nullable();
            $t->string('recording_status', 12)->nullable()->comment('recording, ready, failed');
            $t->boolean('recording_hidden')->default(false);
            $t->unsignedInteger('recording_views')->default(0);
            $t->boolean('reminded_day')->default(false);
            $t->boolean('reminded_soon')->default(false);
            $t->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('talk_registrations', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('career_talk_id')->constrained()->cascadeOnDelete();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->string('status', 16)->default('registered')->comment('awaiting_parent, registered, cancelled');
            $t->string('approval_uuid', 36)->nullable();
            $t->timestamp('joined_at')->nullable();
            $t->timestamps();
            $t->unique(['career_talk_id', 'learner_profile_id']);
        });
        Schema::create('talk_questions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('career_talk_id')->constrained()->cascadeOnDelete();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->string('text', 200);
            $t->string('status', 10)->default('pending')->comment('pending, approved, answered, rejected');
            $t->foreignId('moderated_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        DB::table('notification_types')->insertOrIgnore([
            'key' => 'career_talk', 'audience' => 'any', 'label' => 'Career Talks',
            'description' => 'Registrations and reminders for live Career Talks, and recordings.',
            'channels' => json_encode(['in_app', 'push', 'email']), 'defaults' => json_encode(['in_app', 'push', 'email']),
            'urgent' => false, 'can_opt_out' => true, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('notification_types')->where('key', 'career_talk')->delete();
        Schema::dropIfExists('talk_questions');
        Schema::dropIfExists('talk_registrations');
        Schema::dropIfExists('career_talks');
    }
};
