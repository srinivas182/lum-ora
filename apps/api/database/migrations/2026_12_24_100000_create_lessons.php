<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ask a Teacher (Sprint 17A, S17-1 to S17-3): teachers' weekly hours, lessons
 * and their money trail, and the family lesson wallet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_availability', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('teacher_profile_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('weekday')->comment('1 = Monday … 7 = Sunday (SAST)');
            $t->unsignedSmallInteger('start_minute');
            $t->unsignedSmallInteger('end_minute');
            $t->index('teacher_profile_id');
        });
        Schema::create('lessons', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('teacher_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('booked_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('payer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->foreignId('subject_id')->constrained();
            $t->timestamp('starts_at');
            $t->unsignedSmallInteger('minutes');
            $t->unsignedInteger('price_cents');
            $t->unsignedTinyInteger('commission_percent');
            $t->string('status', 20)->default('confirmed')->index()->comment('awaiting_parent, confirmed, completed, released, disputed, refunded, cancelled');
            $t->string('note', 500)->nullable();
            $t->text('lum_summary')->nullable();
            $t->string('approval_uuid', 36)->nullable();
            $t->timestamp('hold_expires_at')->nullable();
            $t->boolean('paid')->default(false);
            $t->foreignId('cancelled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('cancel_reason', 300)->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamp('learner_joined_at')->nullable();
            $t->timestamp('teacher_joined_at')->nullable();
            $t->timestamp('ended_at')->nullable();
            $t->string('room', 64)->nullable();
            $t->string('recording_url')->nullable();
            $t->timestamp('dispute_until')->nullable();
            $t->timestamp('disputed_at')->nullable();
            $t->string('dispute_reason', 1000)->nullable();
            $t->timestamp('released_at')->nullable();
            $t->timestamps();
            $t->index(['teacher_profile_id', 'starts_at']);
            $t->index(['learner_profile_id', 'starts_at']);
        });
        Schema::create('wallet_entries', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->integer('amount_cents');
            $t->string('kind', 12)->comment('topup, hold, refund, adjust');
            $t->foreignId('lesson_id')->nullable()->constrained()->nullOnDelete();
            $t->unsignedBigInteger('topup_id')->nullable();
            $t->string('note', 200)->nullable();
            $t->timestamp('created_at');
            $t->index(['user_id', 'created_at']);
        });
        DB::table('notification_types')->insertOrIgnore([
            'key' => 'lesson_update', 'audience' => 'any', 'label' => 'Lessons with teachers',
            'description' => 'Bookings, approvals, reminders, cancellations and recordings of lessons with Lumora teachers.',
            'channels' => json_encode(['in_app', 'push', 'email', 'whatsapp']), 'defaults' => json_encode(['in_app', 'push', 'email']),
            'urgent' => false, 'can_opt_out' => false, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('notification_types')->where('key', 'lesson_update')->delete();
        Schema::dropIfExists('wallet_entries');
        Schema::dropIfExists('lessons');
        Schema::dropIfExists('teacher_availability');
    }
};
