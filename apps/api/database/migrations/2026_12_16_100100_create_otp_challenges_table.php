<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One-time-code challenges (WhatsApp, SMS, email). Codes and verification
 * tokens are stored only as keyed hashes; the destination is encrypted and
 * looked up through a keyed hash. Rows are pruned after 30 days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('otp_challenges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('destination_hash', 64);
            $table->text('destination')->comment('Encrypted E.164 phone or email');
            $table->string('destination_masked', 64);
            $table->string('purpose', 24);
            $table->string('channel', 16);
            $table->string('code_hash', 64)->nullable()->comment('Null for silent challenges (unknown sign-in)');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedTinyInteger('max_attempts')->default(5);
            $table->unsignedTinyInteger('send_count')->default(0);
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->string('verification_token_hash', 64)->nullable()->unique();
            $table->timestamp('verification_expires_at')->nullable();
            $table->timestamp('verification_used_at')->nullable();
            $table->unsignedBigInteger('last_message_log_id')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            $table->index(['destination_hash', 'purpose', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_challenges');
    }
};
