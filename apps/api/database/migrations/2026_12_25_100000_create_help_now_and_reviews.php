<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sprint 18A: Help Now (on-duty teachers, instant matching) and verified ratings and reviews. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teacher_profiles', function (Blueprint $t): void {
            $t->timestamp('on_duty_until')->nullable()->index();
        });
        Schema::table('learner_profiles', function (Blueprint $t): void {
            $t->boolean('help_now_allowed')->default(false)->comment('Parent switch for under-13s (S18-1)');
        });
        Schema::table('lessons', function (Blueprint $t): void {
            $t->string('kind', 10)->default('lesson')->after('uuid')->comment('lesson, help_now');
        });
        Schema::create('help_requests', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('subject_id')->constrained();
            $t->string('question', 1000);
            $t->text('lum_summary')->nullable();
            $t->string('status', 10)->default('open')->index()->comment('open, matched, expired, cancelled');
            $t->foreignId('lesson_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamp('expires_at');
            $t->timestamp('matched_at')->nullable();
            $t->timestamps();
        });
        Schema::create('lesson_reviews', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('lesson_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('teacher_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('by_role', 8)->comment('learner, parent');
            $t->unsignedTinyInteger('rating');
            $t->string('comment', 500)->nullable();
            $t->string('status', 10)->default('pending')->index()->comment('pending, approved, rejected');
            $t->string('moderation', 20)->nullable();
            $t->string('reply', 500)->nullable();
            $t->timestamp('replied_at')->nullable();
            $t->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->index(['teacher_profile_id', 'status']);
        });
        DB::table('notification_types')->insertOrIgnore([
            'key' => 'help_request', 'audience' => 'teacher', 'label' => 'Help Now requests',
            'description' => 'A learner needs help now in a subject you teach (only while you are on duty).',
            'channels' => json_encode(['in_app', 'push']), 'defaults' => json_encode(['in_app', 'push']),
            'urgent' => true, 'can_opt_out' => false, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('notification_types')->where('key', 'help_request')->delete();
        Schema::dropIfExists('lesson_reviews');
        Schema::dropIfExists('help_requests');
        Schema::table('lessons', fn (Blueprint $t) => $t->dropColumn('kind'));
        Schema::table('learner_profiles', fn (Blueprint $t) => $t->dropColumn('help_now_allowed'));
        Schema::table('teacher_profiles', fn (Blueprint $t) => $t->dropColumn('on_duty_until'));
    }
};
