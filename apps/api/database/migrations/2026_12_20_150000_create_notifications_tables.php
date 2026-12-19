<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 6C: one notifications service for push (apps and website),
 * WhatsApp, e-mail, SMS and in-app messages, with preferences, quiet hours
 * and a daily cap for learners.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_types', function (Blueprint $table): void {
            $table->string('key', 40)->primary();
            $table->string('audience', 8)->comment('parent, learner');
            $table->string('label', 80);
            $table->string('description', 255);
            $table->json('channels')->comment('channels this type may use, in order of preference');
            $table->json('defaults')->comment('channels on by default');
            $table->boolean('urgent')->default(false)->comment('ignores quiet hours and caps (safety)');
            $table->boolean('can_opt_out')->default(true);
            $table->json('templates')->nullable()->comment('WhatsApp template per language, with status');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        $now = now();
        $types = [
            ['lesson_reminder', 'learner', 'Learning reminder', 'A gentle nudge on days with no learning yet. Never after quiet hours start.', ['push'], ['push'], false, true],
            ['new_badge', 'learner', 'New badge', 'Shown in Lumora when a badge is earned.', ['in_app'], ['in_app'], false, true],
            ['chats_private', 'learner', 'Chats now private', 'On turning 14: Lum AI chats become private.', ['in_app'], ['in_app'], false, false],
            ['safety_alert', 'parent', 'Safety alert', 'When something your child wrote to Lumi suggests they may need support.', ['push', 'whatsapp', 'sms', 'email'], ['push', 'whatsapp', 'sms', 'email'], true, false],
            ['weekly_summary', 'parent', 'Weekly summary', 'Sunday evening: learning days, one win and one topic to help with.', ['whatsapp', 'email', 'sms'], ['whatsapp'], false, true],
            ['approval_request', 'parent', 'Approvals', 'When your child asks to change subjects or plan.', ['push', 'email', 'in_app'], ['push', 'in_app'], false, true],
            ['payment_receipt', 'parent', 'Receipts', 'A receipt after each payment.', ['whatsapp', 'email'], ['email'], false, true],
            ['payment_reminder', 'parent', 'Payment reminders', 'Before a renewal or when a payment fails.', ['push', 'whatsapp', 'email', 'sms'], ['email', 'push'], false, true],
            ['chats_private_parent', 'parent', 'Teen privacy', 'When a child turns 14 and their Lum AI chats become private.', ['in_app', 'email'], ['in_app'], false, false],
        ];
        foreach ($types as [$key, $audience, $label, $description, $channels, $defaults, $urgent, $optOut]) {
            DB::table('notification_types')->insert(['key' => $key, 'audience' => $audience, 'label' => $label, 'description' => $description,
                'channels' => json_encode($channels), 'defaults' => json_encode($defaults), 'urgent' => $urgent, 'can_opt_out' => $optOut, 'created_at' => $now, 'updated_at' => $now]);
        }

        Schema::create('notification_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('learner_profile_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('channel', 12);
            $table->boolean('enabled');
            $table->timestamps();
            $table->unique(['user_id', 'learner_profile_id', 'type', 'channel']);
        });

        Schema::create('notifications', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('learner_profile_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('type', 40)->index();
            $table->string('channel', 12);
            $table->string('title', 120);
            $table->text('body');
            $table->json('data')->nullable()->comment('url, template parameters');
            $table->string('status', 12)->comment('queued, held, sent, failed, skipped');
            $table->string('reason', 60)->nullable()->comment('why held, skipped or failed');
            $table->timestamp('send_after')->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'channel', 'read_at']);
            $table->index(['learner_profile_id', 'created_at']);
        });

        Schema::create('push_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('learner_profile_id')->nullable()->constrained()->nullOnDelete()->comment('child profile in use on a family device');
            $table->string('platform', 8)->comment('ios, android, web');
            $table->string('token_hash', 64)->unique();
            $table->text('token')->comment('Expo push token, or the Web Push endpoint');
            $table->json('keys')->nullable()->comment('Web Push p256dh and auth');
            $table->timestamp('last_seen_at');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('quiet_start', 5)->default('20:00');
            $table->string('quiet_end', 5)->default('07:00');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['quiet_start', 'quiet_end']));
        Schema::dropIfExists('push_tokens');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notification_types');
    }
};
