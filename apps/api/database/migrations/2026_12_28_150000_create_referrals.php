<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sprint 24B: referral codes, campaigns and rewards (S24-5, S24-6, S24-8). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('code', 24)->unique();
            $table->string('name', 120);
            $table->string('source', 16)->comment('radio, school, whatsapp, sponsor, social, other');
            $table->string('reward_plan', 16)->nullable()->comment('premium or platinum; null = tracking only');
            $table->unsignedSmallInteger('reward_days')->default(0);
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->unsignedInteger('max_uses')->nullable();
            $table->string('status', 10)->default('active');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('referral_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('code', 24)->unique();
            $table->boolean('changed')->default(false);
            $table->timestamps();
        });
        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('referred_user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->foreignId('referrer_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('campaign_id')->nullable()->constrained()->nullOnDelete();
            $table->string('code', 24);
            $table->string('status', 10)->default('joined')->comment('joined, rewarded, void');
            $table->string('void_reason', 40)->nullable();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->json('grants')->nullable()->comment('subscription ids given as rewards');
            $table->timestamp('converted_at')->nullable();
            $table->timestamps();
            $table->index(['referrer_user_id', 'status']);
            $table->index(['campaign_id', 'status']);
        });
        DB::table('notification_types')->insertOrIgnore([
            'key' => 'referral', 'audience' => 'parent', 'label' => 'Referrals',
            'description' => 'When a family you invited joins and your reward is ready.',
            'channels' => json_encode(['in_app', 'push', 'email']), 'defaults' => json_encode(['in_app', 'push']),
            'urgent' => false, 'can_opt_out' => true, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('notification_types')->where('key', 'referral')->delete();
        Schema::dropIfExists('referrals');
        Schema::dropIfExists('referral_codes');
        Schema::dropIfExists('campaigns');
    }
};
