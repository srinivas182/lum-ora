<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * POPIA consent ledger. Rows are append-only: granting or withdrawing consent
 * always writes a new row, so the full history can be shown to the parent and
 * to the Information Regulator if asked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('guardian_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('purpose', 32)->comment('See App\Domain\Consent\ConsentPurpose');
            $table->string('policy_version', 16);
            $table->boolean('granted');
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('recorded_at')->useCurrent();
            $table->index(['learner_profile_id', 'purpose', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consents');
    }
};
