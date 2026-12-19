<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Spark Cards for parents of children aged 1–7 (Sprint 7D, spec §4.4).
 * Three cards a week per child; "yes" becomes Strength Map evidence. The
 * weekly WhatsApp question uses quick-reply buttons.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spark_cards', function (Blueprint $t): void {
            $t->id();
            $t->uuid()->unique();
            $t->string('area', 32);
            $t->string('icon', 16);
            $t->jsonb('prompt'); // {"en": "This week, did {name} …?", "zu": …}
            $t->jsonb('noticed'); // {"en": "Built with blocks", …} for "Sparks we've noticed"
            $t->unsignedTinyInteger('min_age')->default(1);
            $t->unsignedTinyInteger('max_age')->default(7);
            $t->string('status', 16)->default('published'); // published | rejected | withdrawn
            $t->string('source', 8)->default('builtin'); // builtin | ai | hq
            $t->jsonb('checks')->nullable();
            $t->timestamps();
        });

        Schema::create('spark_answers', function (Blueprint $t): void {
            $t->id();
            $t->uuid()->unique();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('spark_card_id')->constrained()->cascadeOnDelete();
            $t->date('week'); // Monday, SAST
            $t->string('answer', 8)->nullable(); // yes | no | not_sure; null = waiting
            $t->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $t->string('channel', 16)->nullable(); // app | web | whatsapp
            $t->timestamp('answered_at')->nullable();
            $t->timestamps();
            $t->unique(['learner_profile_id', 'spark_card_id', 'week']);
        });

        DB::table('notification_types')->insertOrIgnore([
            'key' => 'spark_question', 'audience' => 'parent', 'label' => 'Spark Card question (ages 1–7)',
            'description' => 'One quick question on Sunday about what your young child enjoyed this week. Tap Yes or Not this week.',
            'channels' => json_encode(['in_app', 'push', 'whatsapp']), 'defaults' => json_encode(['in_app', 'whatsapp']),
            'urgent' => false, 'can_opt_out' => true, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('notification_types')->where('key', 'spark_question')->delete();
        Schema::dropIfExists('spark_answers');
        Schema::dropIfExists('spark_cards');
    }
};
