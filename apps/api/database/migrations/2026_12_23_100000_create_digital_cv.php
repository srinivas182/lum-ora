<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Digital CV (Sprint 16A): the learner's own sections, and expiring share links. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learner_cvs', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('learner_profile_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('display_name', 120)->nullable();
            $t->string('headline', 140)->nullable();
            $t->string('about', 800)->nullable();
            $t->jsonb('activities')->nullable();
            $t->string('contact_email', 191)->nullable();
            $t->jsonb('sections')->nullable();
            $t->timestamps();
        });
        Schema::create('cv_share_links', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->char('token_hash', 64)->unique();
            $t->string('token_hint', 8);
            $t->timestamp('expires_at');
            $t->timestamp('revoked_at')->nullable();
            $t->unsignedInteger('views')->default(0);
            $t->timestamp('last_viewed_at')->nullable();
            $t->timestamps();
        });
        DB::table('notification_types')->insertOrIgnore([
            'key' => 'cv_shared', 'audience' => 'parent', 'label' => 'CV share links',
            'description' => 'When your child creates a link to share their CV.',
            'channels' => json_encode(['in_app', 'push', 'email']), 'defaults' => json_encode(['in_app', 'push']),
            'urgent' => false, 'can_opt_out' => true, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('notification_types')->where('key', 'cv_shared')->delete();
        Schema::dropIfExists('cv_share_links');
        Schema::dropIfExists('learner_cvs');
    }
};
