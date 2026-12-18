<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Avatar items (Sprint 2C). Items are earned or given, never bought: there is
 * deliberately no price column, and billing never touches these tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('avatar_items', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('slot', 16)->index();
            $table->string('name', 60);
            $table->string('unlock_rule', 16)->comment('starter, milestone or hq_grant');
            $table->string('min_world', 8)->nullable()->comment('Youngest world that can wear it');
            $table->string('milestone', 40)->nullable()->index();
            $table->string('hint', 120)->nullable()->comment('"Earn this by…" text');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('learner_avatar_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('avatar_item_id')->constrained()->cascadeOnDelete();
            $table->string('source', 16)->comment('milestone or hq_grant');
            $table->foreignId('granted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 160)->nullable();
            $table->timestamp('earned_at');
            $table->unique(['learner_profile_id', 'avatar_item_id']);
        });

        Schema::table('learner_profiles', function (Blueprint $table) {
            $table->string('avatar_world', 8)->nullable()->after('avatar')->comment('World the avatar was last shown in (for "your avatar grew up")');
            $table->timestamp('avatar_updated_at')->nullable()->after('avatar_world');
        });
    }

    public function down(): void
    {
        Schema::table('learner_profiles', function (Blueprint $table) {
            $table->dropColumn(['avatar_world', 'avatar_updated_at']);
        });
        Schema::dropIfExists('learner_avatar_items');
        Schema::dropIfExists('avatar_items');
    }
};
