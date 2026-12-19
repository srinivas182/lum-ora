<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Content model and automatic content engine (Sprint 3B, S3-9, S3-10):
 * explanations, worked examples and a question bank per topic, difficulty
 * and language; every version, check and report is kept.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_assets', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('kind', 8)->comment('image, audio');
            $table->string('disk', 16)->default('local');
            $table->string('path', 191);
            $table->string('mime', 60);
            $table->string('alt_text', 300)->nullable();
            $table->string('licence', 60)->default('lumora');
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedInteger('bytes')->default(0);
            $table->string('low_data_variant_path', 191)->nullable();
            $table->timestamps();
        });

        Schema::create('content_items', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16)->comment('explanation, worked_example, practice_item');
            $table->unsignedTinyInteger('difficulty')->nullable()->comment('1–5, practice items');
            $table->string('language', 8)->default('en');
            $table->string('status', 12)->default('draft')->comment('draft, checking, published, withdrawn, archived');
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->unsignedBigInteger('published_version_id')->nullable();
            $table->string('source', 8)->default('ai');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->unsignedSmallInteger('reports_count')->default(0);
            $table->foreignId('translated_from_id')->nullable()->constrained('content_items')->nullOnDelete();
            $table->foreignId('replaces_id')->nullable()->constrained('content_items')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['topic_id', 'language', 'type', 'status']);
            $table->index(['topic_id', 'language', 'difficulty', 'status']);
        });

        Schema::create('content_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('number');
            $table->json('body');
            $table->text('prompt')->nullable();
            $table->string('provider', 16)->nullable();
            $table->string('model', 60)->nullable();
            $table->unsignedBigInteger('cost_micro_usd')->default(0);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
            $table->unique(['content_item_id', 'number']);
        });

        Schema::table('content_items', function (Blueprint $table) {
            $table->foreign('current_version_id')->references('id')->on('content_versions')->nullOnDelete();
            $table->foreign('published_version_id')->references('id')->on('content_versions')->nullOnDelete();
        });

        Schema::create('content_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_version_id')->constrained()->cascadeOnDelete();
            $table->string('check', 16)->comment('schema, maths_verify, moderation, ai_review');
            $table->string('result', 4)->comment('pass, fail');
            $table->json('details')->nullable();
            $table->string('model', 60)->nullable();
            $table->timestamp('created_at');
            $table->index(['content_version_id', 'check']);
        });

        Schema::create('content_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_version_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('learner_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reported_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason', 24)->comment('wrong_answer, confusing, typo, inappropriate, other');
            $table->string('details', 500)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolution', 16)->nullable()->comment('regenerated, kept');
            $table->timestamps();
            $table->unique(['content_item_id', 'learner_profile_id']);
        });

        Schema::create('content_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('language', 8);
            $table->string('status', 12)->default('queued')->comment('queued, running, done, paused, failed');
            $table->unsignedSmallInteger('requested')->default(0);
            $table->unsignedSmallInteger('published')->default(0);
            $table->unsignedSmallInteger('failed')->default(0);
            $table->string('note', 300)->nullable();
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_jobs');
        Schema::dropIfExists('content_reports');
        Schema::dropIfExists('content_checks');
        Schema::table('content_items', function (Blueprint $table) {
            $table->dropForeign(['current_version_id']);
            $table->dropForeign(['published_version_id']);
        });
        Schema::dropIfExists('content_versions');
        Schema::dropIfExists('content_items');
        Schema::dropIfExists('media_assets');
    }
};
