<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 21B: applications for job shadowing and internships (S21-5, S21-6). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('opportunity_applications', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('opportunity_id')->constrained()->cascadeOnDelete();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->text('motivation');
            $t->jsonb('cv')->nullable()->comment('CV as sent, without contact details');
            $t->string('status', 16)->default('awaiting_parent')->index()
                ->comment('awaiting_parent, sent, shortlisted, offered, accepted, declined, not_selected, withdrawn');
            $t->string('approval_uuid', 36)->nullable();
            $t->string('host_note', 1000)->nullable();
            $t->string('offer_note', 1000)->nullable()->comment('practical details from the host, for the parent');
            $t->timestamp('sent_at')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamps();
            $t->unique(['opportunity_id', 'learner_profile_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opportunity_applications');
    }
};
