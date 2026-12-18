<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gateway details a subscription needs later: PayFast token, Paystack email
 * token / customer / card authorisation codes, the plan it replaces, and
 * which reminders were sent. Never card numbers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->json('gateway_meta')->nullable()->after('gateway_reference');
        });
        // Room for "partially_refunded".
        Schema::table('payments', function (Blueprint $table) {
            $table->string('status', 24)->change();
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn('gateway_meta');
        });
        Schema::table('payments', function (Blueprint $table) {
            $table->string('status', 16)->change();
        });
    }
};
