<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 20B: mentoring sessions are lessons of kind `mentoring` with a focus
 * instead of a subject; mentors (and teachers) write session notes afterwards.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $t): void {
            $t->foreignId('subject_id')->nullable()->change();
            $t->string('focus', 120)->nullable()->comment('mentoring: what the learner wants to talk about');
        });
        Schema::create('lesson_notes', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('lesson_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('author_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('summary');
            $t->text('next_steps')->nullable();
            $t->jsonb('links')->nullable()->comment('Lumora careers or skills: [{type, ref}]');
            $t->timestamp('editable_until');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_notes');
        Schema::table('lessons', fn (Blueprint $t) => $t->dropColumn('focus'));
    }
};
