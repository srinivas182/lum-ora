<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 5C: Lum AI. Published content is split into searchable chunks so
 * answers come from Lumora's own lessons; conversations and messages are
 * kept 12 months (and in the POPIA export).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_chunks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('content_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->constrained()->cascadeOnDelete();
            $table->string('language', 8);
            $table->string('kind', 24)->comment('explanation, worked_example, practice_solution');
            $table->text('text');
            $table->timestamps();
            $table->index(['topic_id', 'language']);
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE content_chunks ADD COLUMN search tsvector GENERATED ALWAYS AS (to_tsvector('simple', text)) STORED");
            DB::statement('CREATE INDEX content_chunks_search_idx ON content_chunks USING GIN (search)');
        }

        Schema::create('ai_conversations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $table->string('context_type', 16)->default('free')->comment('free, item, topic');
            $table->string('context_ref', 64)->nullable()->comment('content item uuid for item help');
            $table->boolean('saved')->default(false);
            $table->boolean('flagged')->default(false);
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
            $table->index(['learner_profile_id', 'last_message_at']);
        });

        Schema::create('ai_messages', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('ai_conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $table->string('role', 12)->comment('learner, lumi');
            $table->text('text');
            $table->string('input', 8)->default('text')->comment('text, voice, photo');
            $table->string('image_path', 191)->nullable();
            $table->unsignedTinyInteger('rung')->nullable()->comment('hint ladder 1-4 for item help');
            $table->json('sources')->nullable();
            $table->json('flags')->nullable();
            $table->string('provider', 32)->nullable();
            $table->string('model', 64)->nullable();
            $table->unsignedInteger('tokens_in')->default(0);
            $table->unsignedInteger('tokens_out')->default(0);
            $table->unsignedBigInteger('cost_micro_usd')->default(0);
            $table->timestamp('created_at');
            $table->index(['learner_profile_id', 'role', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
        Schema::dropIfExists('content_chunks');
    }
};
