<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 1: two-factor authentication for HQ staff, the parent PIN used by the
 * parent gate on shared devices, staff invitations and terms acceptance.
 * All columns are nullable, so the migration is backward compatible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable()->after('password');
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
            $table->string('parent_pin')->nullable()->after('two_factor_confirmed_at')->comment('Hashed 4-digit PIN for the parent gate');
            $table->foreignId('invited_by_user_id')->nullable()->after('parent_pin')->constrained('users')->nullOnDelete();
            $table->string('terms_version', 16)->nullable()->after('locale');
            $table->timestamp('terms_accepted_at')->nullable()->after('terms_version');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('invited_by_user_id');
            $table->dropColumn(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at', 'parent_pin', 'terms_version', 'terms_accepted_at']);
        });
    }
};
