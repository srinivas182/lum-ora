<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Make & show evidence (Sprint 10B, S10-3, S10-4): photos, short videos and
 * voice notes on private storage. Nothing is shown to anyone but the learner
 * until every automatic check has passed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('challenge_evidence', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('challenge_attempt_id')->constrained()->cascadeOnDelete();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 8); // photo | video | voice
            $t->string('path');
            $t->string('poster_path')->nullable();
            $t->string('mime', 40);
            $t->unsignedInteger('bytes');
            $t->decimal('duration', 6, 1)->nullable();
            $t->string('status', 10)->default('checking'); // checking | passed | failed
            $t->jsonb('reason')->nullable(); // {en, zu}: a kind reason when it failed
            $t->jsonb('checks')->nullable();
            $t->text('transcript')->nullable();
            $t->timestamps();
            $t->index(['challenge_attempt_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('challenge_evidence');
    }
};
