<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Learner marks for the APS calculator (Sprint 14A, S14-2): latest and aimed-for percentages per subject. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learner_marks', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('current')->nullable();
            $t->unsignedTinyInteger('target')->nullable();
            $t->timestamps();
            $t->unique(['learner_profile_id', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learner_marks');
    }
};
