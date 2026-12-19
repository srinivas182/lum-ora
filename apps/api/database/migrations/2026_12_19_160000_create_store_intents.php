<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** In-app purchase intents (Sprint 3D): tie a store purchase to one child and plan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_intents', function (Blueprint $table) {
            $table->id();
            $table->uuid('token')->unique()->comment('Apple appAccountToken / Google obfuscatedAccountId');
            $table->string('store', 8);
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->foreignId('payer_user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_intents');
    }
};
