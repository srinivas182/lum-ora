<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Third-party provider settings managed from HQ → Integrations. Credentials
 * are encrypted with the app key (never stored in plain text, never in .env).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_settings', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 40)->unique();
            $table->string('category', 24)->index();
            $table->text('credentials')->nullable();
            $table->boolean('enabled')->default(false);
            $table->boolean('is_primary')->default(false);
            $table->string('mode', 8)->default('test')->comment('test or live');
            $table->timestamp('last_tested_at')->nullable();
            $table->boolean('last_test_ok')->nullable();
            $table->string('last_test_message', 500)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_settings');
    }
};
