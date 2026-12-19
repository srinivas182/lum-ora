<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 5D: HQ chooses a primary and a fallback provider and model for each
 * kind of AI work. Without a row, the primary AI integration is used.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_routes', function (Blueprint $table): void {
            $table->string('purpose', 24)->primary()->comment('tutor, photo, content, review, curriculum');
            $table->string('primary_provider', 16)->nullable();
            $table->string('primary_model', 60)->nullable();
            $table->string('fallback_provider', 16)->nullable();
            $table->string('fallback_model', 60)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::table('ai_conversations', function (Blueprint $table): void {
            $table->timestamp('reviewed_at')->nullable()->after('flagged');
            $table->foreignId('reviewed_by')->nullable()->after('reviewed_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ai_conversations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn('reviewed_at');
        });
        Schema::dropIfExists('ai_routes');
    }
};
