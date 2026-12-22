<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/** Sprint 19C: competitions, entries, judges and anonymised scoring. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competitions', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->jsonb('title');
            $t->jsonb('brief');
            $t->string('engine', 8)->comment('design, code');
            $t->foreignId('challenge_id')->nullable()->constrained()->nullOnDelete()->comment('the hidden canvas learners work on');
            $t->unsignedTinyInteger('age_from')->default(8);
            $t->unsignedTinyInteger('age_to')->default(18);
            $t->jsonb('grades')->nullable();
            $t->timestamp('opens_at');
            $t->timestamp('closes_at');
            $t->timestamp('judging_closes_at');
            $t->jsonb('prize');
            $t->jsonb('rules');
            $t->jsonb('rubric')->comment('[{key, label {en, zu}, weight}]');
            $t->string('status', 10)->default('draft')->index()->comment('draft, live, published');
            $t->timestamp('results_published_at')->nullable();
            $t->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
        Schema::create('competition_entries', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('competition_id')->constrained()->cascadeOnDelete();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->string('code', 8)->comment('anonymous code shown to judges');
            $t->jsonb('design')->nullable();
            $t->string('status', 16)->default('draft')->comment('draft, awaiting_parent, submitted, withdrawn');
            $t->string('approval_uuid', 36)->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->decimal('score', 5, 2)->nullable();
            $t->unsignedSmallInteger('rank')->nullable();
            $t->string('award', 12)->nullable()->comment('winner, runner_up, third, mention');
            $t->timestamps();
            $t->unique(['competition_id', 'learner_profile_id']);
            $t->unique(['competition_id', 'code']);
        });
        Schema::create('competition_judges', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('competition_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['competition_id', 'user_id']);
        });
        Schema::create('judge_scores', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('competition_entry_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->jsonb('scores')->nullable();
            $t->string('comment', 600)->nullable();
            $t->boolean('conflict')->default(false);
            $t->timestamp('submitted_at')->nullable();
            $t->timestamps();
            $t->unique(['competition_entry_id', 'user_id']);
        });
        DB::table('notification_types')->insertOrIgnore([
            'key' => 'competition', 'audience' => 'any', 'label' => 'Competitions',
            'description' => 'Entries, approvals, judging and results of Lumora competitions.',
            'channels' => json_encode(['in_app', 'push', 'email']), 'defaults' => json_encode(['in_app', 'push', 'email']),
            'urgent' => false, 'can_opt_out' => true, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Role::findOrCreate('judge', 'web');
    }

    public function down(): void
    {
        DB::table('notification_types')->where('key', 'competition')->delete();
        Schema::dropIfExists('judge_scores');
        Schema::dropIfExists('competition_judges');
        Schema::dropIfExists('competition_entries');
        Schema::dropIfExists('competitions');
    }
};
