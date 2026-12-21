<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 17B (S17-3, S17-4): wallet top-ups through the gateways, teachers'
 * bank details (encrypted) and monthly payouts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_topups', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('gateway', 20);
            $t->unsignedInteger('amount_cents');
            $t->string('status', 10)->default('pending');
            $t->string('payment_reference', 120)->nullable();
            $t->foreignId('added_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
        });
        Schema::create('teacher_bank_accounts', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('teacher_profile_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('holder', 120);
            $t->string('bank', 60);
            $t->string('branch_code', 10);
            $t->string('account_type', 12);
            $t->text('account_number_encrypted');
            $t->string('last4', 4);
            $t->timestamps();
        });
        Schema::create('teacher_payouts', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('teacher_profile_id')->constrained()->cascadeOnDelete();
            $t->char('month', 7);
            $t->unsignedInteger('lessons');
            $t->unsignedInteger('gross_cents');
            $t->unsignedInteger('commission_cents');
            $t->unsignedInteger('net_cents');
            $t->string('status', 10)->default('pending');
            $t->string('bank_reference', 60)->nullable();
            $t->foreignId('paid_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('paid_at')->nullable();
            $t->timestamps();
            $t->unique(['teacher_profile_id', 'month']);
        });
        Schema::table('lessons', function (Blueprint $t): void {
            $t->foreignId('payout_id')->nullable()->constrained('teacher_payouts')->nullOnDelete();
            $t->string('resolution', 12)->nullable();
            $t->string('resolution_note', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('lessons', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('payout_id');
            $t->dropColumn(['resolution', 'resolution_note']);
        });
        Schema::dropIfExists('teacher_payouts');
        Schema::dropIfExists('teacher_bank_accounts');
        Schema::dropIfExists('wallet_topups');
    }
};
