<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One row per AI call: purpose, provider, model, tokens and cost (Sprint 3; reported in HQ from Sprint 5). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_usage', function (Blueprint $table) {
            $table->id();
            $table->string('purpose', 40)->index();
            $table->string('provider', 16);
            $table->string('model', 60);
            $table->foreignId('learner_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('input_tokens');
            $table->unsignedInteger('output_tokens');
            $table->unsignedBigInteger('cost_micro_usd');
            $table->timestamp('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage');
    }
};
