<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 23B: family plans (one subscription, up to 3 children). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->json('family_prices')->nullable()->comment('{"2": cents, "3": cents} (VAT-inclusive, monthly); null = no family plan');
        });
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->unsignedTinyInteger('family_seats')->nullable()->comment('Family plan: children paid for (2 or 3); null = one learner');
        });
        Schema::create('family_plan_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->timestamp('added_at');
            $table->timestamp('removed_at')->nullable();
            $table->index(['learner_profile_id', 'removed_at']);
            $table->index(['subscription_id', 'removed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('family_plan_members');
        Schema::table('subscriptions', fn (Blueprint $table) => $table->dropColumn('family_seats'));
        Schema::table('plans', fn (Blueprint $table) => $table->dropColumn('family_prices'));
    }
};
