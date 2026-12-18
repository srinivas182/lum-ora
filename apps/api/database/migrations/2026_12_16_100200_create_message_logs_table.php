<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Delivery log for WhatsApp, SMS and email. Never stores the message body or
 * the full destination. Feeds provider health in HQ. Pruned after 180 days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_logs', function (Blueprint $table) {
            $table->id();
            $table->string('category', 16);
            $table->string('provider_key', 32)->index();
            $table->string('purpose', 24);
            $table->string('destination_masked', 64);
            $table->string('status', 16)->default('queued')->index();
            $table->string('provider_message_id', 191)->nullable()->index();
            $table->string('error', 500)->nullable();
            $table->foreignId('fallback_of_id')->nullable()->constrained('message_logs')->nullOnDelete();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->index(['provider_key', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_logs');
    }
};
