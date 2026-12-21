<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bursary finder (Sprint 15, S15-1 to S15-4): verified listings with filters,
 * learners' saved bursaries, and the reminders sent for them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bursaries', function (Blueprint $t): void {
            $t->string('slug', 120)->nullable()->unique();
            $t->string('description', 1000)->nullable();
            $t->jsonb('provinces')->nullable();
            $t->jsonb('levels')->nullable();
            $t->jsonb('covers')->nullable();
            $t->boolean('rolling')->default(false);
            $t->string('source_url')->nullable();
            $t->timestamp('verified_at')->nullable();
            $t->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('notes', 500)->nullable();
        });
        Schema::create('bursary_saves', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('bursary_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['learner_profile_id', 'bursary_id']);
        });
        Schema::create('bursary_reminders', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('bursary_id')->constrained()->cascadeOnDelete();
            $t->string('stage', 8);
            $t->timestamp('sent_at');
            $t->unique(['learner_profile_id', 'bursary_id', 'stage']);
        });
        DB::table('notification_types')->insertOrIgnore([
            'key' => 'bursary_deadline', 'audience' => 'learner', 'label' => 'Bursary reminders',
            'description' => 'For bursaries you saved: when applications open, and 14 days and 3 days before they close.',
            'channels' => json_encode(['in_app', 'push', 'whatsapp']), 'defaults' => json_encode(['in_app', 'push', 'whatsapp']),
            'urgent' => false, 'can_opt_out' => true, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('notification_types')->where('key', 'bursary_deadline')->delete();
        Schema::dropIfExists('bursary_reminders');
        Schema::dropIfExists('bursary_saves');
        Schema::table('bursaries', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('verified_by_user_id');
            $t->dropColumn(['slug', 'description', 'provinces', 'levels', 'covers', 'rolling', 'source_url', 'verified_at', 'notes']);
        });
    }
};
