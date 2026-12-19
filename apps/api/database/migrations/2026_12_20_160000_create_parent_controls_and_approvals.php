<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 6D: parent controls per child (daily learning time, bedtime, Lum AI
 * on/off), approvals for changes a teen asks for, and "how to help at home"
 * tips for weak topics.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learner_profiles', function (Blueprint $table): void {
            $table->unsignedSmallInteger('daily_minutes')->nullable()->after('weekly_goal')->comment('learning-time limit; null = no limit');
            $table->string('bedtime', 5)->nullable()->after('daily_minutes')->comment('HH:MM SAST; learning rests until 05:00');
            $table->boolean('lum_enabled')->default(true)->after('bedtime');
        });
        Schema::create('approvals', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 16)->comment('subjects, plan');
            $table->json('payload');
            $table->string('status', 12)->default('pending')->comment('pending, approved, declined, cancelled');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['learner_profile_id', 'status']);
        });
        Schema::create('home_tips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('language', 8);
            $table->text('tip');
            $table->string('source', 12)->comment('ai, lesson');
            $table->timestamps();
            $table->unique(['topic_id', 'language']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_tips');
        Schema::dropIfExists('approvals');
        Schema::table('learner_profiles', fn (Blueprint $table) => $table->dropColumn(['daily_minutes', 'bedtime', 'lum_enabled']));
    }
};
