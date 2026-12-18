<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 2: plans, per-learner subscriptions, payments and verified gateway
 * events. Amounts are ZAR cents, VAT-inclusive.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('key', 16)->unique()->comment('standard, premium, platinum');
            $table->string('name', 40);
            $table->string('description', 240);
            $table->unsignedInteger('price_cents')->default(0)->comment('Price for new subscriptions (ZAR, VAT-inclusive)');
            $table->unsignedInteger('pending_price_cents')->nullable()->comment('Price existing subscribers move to after notice');
            $table->timestamp('pending_price_effective_at')->nullable();
            $table->string('interval', 8)->default('month');
            $table->boolean('is_free')->default(false);
            $table->boolean('active')->default(true);
            $table->unsignedTinyInteger('sort')->default(0);
            $table->json('entitlements')->comment('Feature key → bool or number (null = unlimited); see EntitlementCatalog');
            $table->string('apple_product_id', 120)->nullable();
            $table->string('google_product_id', 120)->nullable();
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->string('source', 16)->comment('web, apple, google, hq_grant');
            $table->string('gateway', 24)->nullable()->comment('payfast, paystack, apple, google');
            $table->string('gateway_reference', 191)->nullable()->index()->comment('Gateway subscription token / code');
            $table->string('status', 16)->comment('pending, active, past_due, cancelled, expired');
            $table->unsignedInteger('price_cents')->default(0)->comment('Price this subscriber pays per period');
            $table->timestamp('current_period_start')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->foreignId('downgrade_to_plan_id')->nullable()->constrained('plans')->nullOnDelete();
            $table->timestamp('grace_until')->nullable();
            $table->string('grant_reason', 240)->nullable();
            $table->foreignId('granted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['learner_profile_id', 'status']);
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount_cents');
            $table->unsignedInteger('vat_cents')->default(0);
            $table->unsignedInteger('refunded_cents')->default(0);
            $table->string('status', 16)->comment('paid, failed, refunded, partially_refunded');
            $table->string('gateway', 24);
            $table->string('gateway_payment_id', 191)->nullable()->index();
            $table->string('receipt_number', 32)->nullable()->unique();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        Schema::create('billing_events', function (Blueprint $table) {
            $table->id();
            $table->string('gateway', 24);
            $table->string('event_key', 191)->comment('Idempotency key from the gateway');
            $table->string('type', 64);
            $table->json('payload')->comment('Verified payload (no card numbers are ever sent by the gateways)');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
            $table->unique(['gateway', 'event_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_events');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plans');
    }
};
