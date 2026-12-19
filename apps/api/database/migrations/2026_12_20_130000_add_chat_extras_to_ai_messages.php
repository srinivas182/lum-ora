<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 6A: tap-to-answer choices for young learners, Studio tools, and thumbs up/down on replies. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_messages', function (Blueprint $table): void {
            $table->json('extras')->nullable()->after('sources')->comment('choices (Sunny Clay), tool (Studio)');
            $table->string('feedback', 8)->nullable()->after('flags')->comment('up, down');
            $table->string('feedback_reason', 40)->nullable()->after('feedback');
        });
    }

    public function down(): void
    {
        Schema::table('ai_messages', fn (Blueprint $table) => $table->dropColumn(['extras', 'feedback', 'feedback_reason']));
    }
};
