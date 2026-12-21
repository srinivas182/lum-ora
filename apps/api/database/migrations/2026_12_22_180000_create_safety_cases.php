<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trust & Safety centre (Sprint 11D, S11-6): one queue for everything a
 * person or a check flagged. Cases hold metadata only (never a 14+ learner's
 * words); the source stays where it is. Every change is in the audit log.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('safety_cases', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('source', 24); // content_report, lum_flag, lum_wording, evidence
            $t->unsignedBigInteger('source_id');
            $t->string('category', 32);
            $t->string('summary', 300);
            $t->foreignId('learner_profile_id')->nullable()->constrained()->nullOnDelete();
            $t->string('priority', 8)->default('normal'); // urgent, normal
            $t->string('status', 12)->default('open'); // open, in_review, resolved, dismissed
            $t->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->jsonb('notes')->nullable();
            $t->timestamp('opened_at');
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->unique(['source', 'source_id']);
            $t->index(['status', 'priority']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('safety_cases');
    }
};
