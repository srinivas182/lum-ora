<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 1B: consent wording per policy version, who changed each consent and
 * from where, data export requests (POPIA access right), parent invitations
 * started by teens, and the School/Teacher waitlist.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consent_texts', function (Blueprint $table) {
            $table->id();
            $table->string('policy_version', 16);
            $table->string('purpose', 32);
            $table->string('locale', 8)->default('en');
            $table->string('title', 160);
            $table->text('body');
            $table->boolean('is_draft')->default(true)->comment('Draft until Lumora legal review signs it off');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['policy_version', 'purpose', 'locale']);
        });

        Schema::table('consents', function (Blueprint $table) {
            $table->foreignId('changed_by_user_id')->nullable()->after('guardian_user_id')->constrained('users')->nullOnDelete();
            $table->string('channel', 16)->default('web')->after('granted')->comment('web, app or support');
            $table->string('source', 16)->default('sign_up')->after('channel')->comment('sign_up, centre, re_consent, close');
        });

        Schema::create('data_export_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('status', 16)->default('queued')->comment('queued, ready, expired, failed');
            $table->string('file_path')->nullable();
            $table->timestamp('ready_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('parent_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('token_hash', 64)->unique();
            $table->string('teen_first_name', 80);
            $table->date('teen_date_of_birth');
            $table->text('teen_contact')->nullable()->comment('Encrypted phone or email the teen gave');
            $table->text('parent_destination')->comment('Encrypted phone or email of the parent');
            $table->string('parent_destination_masked', 64);
            $table->foreignId('accepted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('learner_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('expires_at');
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });

        Schema::create('waitlist_entries', function (Blueprint $table) {
            $table->id();
            $table->string('role', 16)->comment('school or teacher');
            $table->string('email', 191);
            $table->string('name', 120)->nullable();
            $table->string('organisation', 160)->nullable();
            $table->timestamps();
            $table->unique(['role', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('waitlist_entries');
        Schema::dropIfExists('parent_invitations');
        Schema::dropIfExists('data_export_requests');
        Schema::table('consents', function (Blueprint $table) {
            $table->dropConstrainedForeignId('changed_by_user_id');
            $table->dropColumn(['channel', 'source']);
        });
        Schema::dropIfExists('consent_texts');
    }
};
