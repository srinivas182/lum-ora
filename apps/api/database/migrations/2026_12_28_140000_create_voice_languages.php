<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Sprint 24A: voice languages go live only after testing (S24-1..3), plus reviewer flags (S24-4). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('voice_languages', function (Blueprint $table) {
            $table->id();
            $table->string('language', 4)->unique();
            $table->string('stage', 8)->default('off')->comment('off, testing, live');
            $table->json('checks')->nullable()->comment('read_aloud, voice_input, lum_reply, glossary → {by, at}');
            $table->text('notes')->nullable();
            $table->foreignId('live_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('live_at')->nullable();
            $table->timestamps();
        });
        foreach (['xh', 'af', 'st'] as $code) {
            DB::table('voice_languages')->insert(['language' => $code, 'stage' => 'off', 'created_at' => now(), 'updated_at' => now()]);
        }
        Schema::create('voice_language_testers', function (Blueprint $table) {
            $table->id();
            $table->string('language', 4);
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['language', 'learner_profile_id']);
        });
        Schema::create('language_flags', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('language', 4);
            $table->string('kind', 12)->comment('phrase, glossary, lum, screen');
            $table->string('text', 300);
            $table->string('suggestion', 300)->nullable();
            $table->string('status', 10)->default('open');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['language', 'status']);
        });
        Schema::table('learner_profiles', function (Blueprint $table) {
            $table->string('voice_language', 4)->nullable()->comment('Sprint 24A: chosen voice language; null = follow the screen language');
        });
    }

    public function down(): void
    {
        Schema::table('learner_profiles', fn (Blueprint $table) => $table->dropColumn('voice_language'));
        Schema::dropIfExists('language_flags');
        Schema::dropIfExists('voice_language_testers');
        Schema::dropIfExists('voice_languages');
    }
};
