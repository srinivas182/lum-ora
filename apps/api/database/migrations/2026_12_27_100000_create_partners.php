<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Sprint 21A: partner organisations that host job shadowing and internships
 * (S21-1, S21-2), their supervisors and documents, and listings on the
 * existing `opportunities` table (S21-3, S21-4).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('name', 160);
            $t->string('type', 16)->comment('company, ngo, government, school');
            $t->string('registration_number', 40)->nullable();
            $t->string('province', 4)->nullable();
            $t->string('town', 80)->nullable();
            $t->string('website', 190)->nullable();
            $t->text('about')->nullable();
            $t->string('status', 20)->default('draft')->index()->comment('draft, submitted, changes_requested, approved, rejected, suspended');
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->string('decision_note', 1000)->nullable();
            $t->timestamps();
        });
        Schema::create('partner_users', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('role', 8)->default('staff')->comment('owner or staff');
            $t->timestamps();
        });
        Schema::create('partner_supervisors', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);
            $t->string('job_title', 120)->nullable();
            $t->string('work_phone', 20)->nullable()->comment('shared with the parent only when a place is offered');
            $t->string('status', 12)->default('pending')->comment('pending, approved, rejected');
            $t->timestamps();
        });
        Schema::create('partner_documents', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('partner_id')->constrained()->cascadeOnDelete();
            $t->foreignId('partner_supervisor_id')->nullable()->constrained()->cascadeOnDelete();
            $t->string('kind', 24)->comment('registration, address, safety_agreement, id_document, police_clearance');
            $t->string('path');
            $t->string('original_name', 191);
            $t->string('mime', 80);
            $t->unsignedInteger('size');
            $t->string('status', 12)->default('pending');
            $t->string('note', 500)->nullable();
            $t->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
        });
        Schema::table('opportunities', function (Blueprint $t): void {
            $t->uuid('uuid')->nullable()->unique();
            $t->foreignId('partner_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('partner_supervisor_id')->nullable()->constrained()->nullOnDelete();
            $t->text('description')->nullable();
            $t->jsonb('careers')->nullable();
            $t->unsignedTinyInteger('max_age')->nullable();
            $t->jsonb('grades')->nullable();
            $t->string('town', 80)->nullable();
            $t->boolean('virtual')->default(false);
            $t->string('address', 300)->nullable()->comment('shared with the parent only when a place is offered');
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->boolean('flexible')->default(false)->comment('any days in the school holidays');
            $t->unsignedTinyInteger('days')->nullable();
            $t->string('day_start', 5)->nullable();
            $t->string('day_end', 5)->nullable();
            $t->unsignedSmallInteger('places')->nullable();
            $t->string('bring', 500)->nullable();
            $t->string('review_note', 500)->nullable();
            $t->timestamp('published_at')->nullable();
        });
        DB::table('notification_types')->insertOrIgnore([
            'key' => 'partner', 'audience' => 'any', 'label' => 'Job shadowing and internships',
            'description' => 'Partner vetting, listings and applications for job shadowing and internships.',
            'channels' => json_encode(['in_app', 'push', 'email']), 'defaults' => json_encode(['in_app', 'push', 'email']),
            'urgent' => false, 'can_opt_out' => true, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Role::findOrCreate('host', 'web');
    }

    public function down(): void
    {
        Schema::table('opportunities', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('partner_supervisor_id');
            $t->dropConstrainedForeignId('partner_id');
            $t->dropColumn(['uuid', 'description', 'careers', 'max_age', 'grades', 'town', 'virtual', 'address', 'starts_on', 'ends_on', 'flexible', 'days', 'day_start', 'day_end', 'places', 'bring', 'review_note', 'published_at']);
        });
        DB::table('notification_types')->where('key', 'partner')->delete();
        Schema::dropIfExists('partner_documents');
        Schema::dropIfExists('partner_supervisors');
        Schema::dropIfExists('partner_users');
        Schema::dropIfExists('partners');
    }
};
