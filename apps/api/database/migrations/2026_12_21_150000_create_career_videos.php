<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AI Career Video Studio v1 (Sprint 8D, spec §4.4; S8-4). One video per
 * career and age format (rising ≈60 s, future ≈90 s), reused by every
 * learner. Status: scripted → rendering → ready, or rejected / failed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('career_videos', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('career_id')->constrained()->cascadeOnDelete();
            $t->string('world', 8); // rising | future
            $t->string('status', 12)->default('scripted');
            $t->jsonb('script'); // {en, zu}
            $t->jsonb('checks')->nullable();
            $t->string('provider', 24)->nullable();
            $t->string('provider_video_id', 80)->nullable();
            $t->string('avatar_id', 80)->nullable();
            $t->string('video_path')->nullable();
            $t->string('poster_path')->nullable();
            $t->decimal('duration', 6, 1)->nullable();
            $t->string('error', 300)->nullable();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('render_started_at')->nullable();
            $t->timestamp('ready_at')->nullable();
            $t->timestamps();
            $t->unique(['career_id', 'world']);
            $t->index(['status', 'render_started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('career_videos');
    }
};
