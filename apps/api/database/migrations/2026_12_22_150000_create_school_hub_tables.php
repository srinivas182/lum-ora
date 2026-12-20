<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * School Hub setup (Sprint 10D, spec §4.4; S10-6, S10-7). Schools never
 * create learners: a parent (or a teen with their own login) links the
 * existing profile to a class with a code, with consent. One active school
 * per learner (partial unique index); leaving keeps all the learner's data.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('schools', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('name', 160);
            $t->string('emis_number', 20)->nullable()->unique();
            $t->string('province', 4)->nullable();
            $t->string('district', 120)->nullable();
            $t->unsignedInteger('seats');
            $t->date('licence_ends_on');
            $t->string('status', 12)->default('active'); // active, suspended
            $t->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('school_users', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('role', 20); // school_admin, school_educator
            $t->timestamp('removed_at')->nullable();
            $t->timestamps();
            $t->unique(['school_id', 'user_id']);
        });

        Schema::create('school_invitations', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('email', 191);
            $t->string('role', 20);
            $t->string('token_hash', 64)->unique();
            $t->foreignId('invited_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('expires_at');
            $t->timestamp('accepted_at')->nullable();
            $t->foreignId('accepted_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
            $t->index(['school_id', 'email']);
        });

        Schema::create('school_classes', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->foreignId('grade_id')->nullable()->constrained()->nullOnDelete();
            $t->char('code', 6)->unique();
            $t->foreignId('educator_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('archived_at')->nullable();
            $t->timestamps();
        });

        Schema::create('school_learners', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->foreignId('school_class_id')->constrained()->cascadeOnDelete();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('consented_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('joined_at');
            $t->timestamp('left_at')->nullable();
            $t->string('left_reason', 20)->nullable(); // family, consent_withdrawn, school, moved
            $t->timestamps();
            $t->index(['school_id', 'left_at']);
        });
        // One active school per learner (history rows keep left_at).
        DB::statement('CREATE UNIQUE INDEX school_learners_one_active ON school_learners (learner_profile_id) WHERE left_at IS NULL');

        DB::table('notification_types')->insert(['key' => 'school_linked', 'audience' => 'parent', 'label' => 'School links', 'description' => 'When your child joins or leaves a school class in School Hub.',
            'channels' => json_encode(['in_app', 'email']), 'defaults' => json_encode(['in_app', 'email']), 'urgent' => false, 'can_opt_out' => false, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('notification_types')->where('key', 'school_linked')->delete();
        foreach (['school_learners', 'school_classes', 'school_invitations', 'school_users', 'schools'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
