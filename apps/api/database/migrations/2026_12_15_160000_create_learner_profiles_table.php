<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A learner is a child profile owned by a guardian. Young learners (Little
 * Builders) never have their own login; older learners may be linked to a
 * user account of their own from Sprint 1.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learner_profiles', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('guardian_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $table->string('first_name', 80);
            $table->string('display_name', 80)->nullable();
            $table->date('date_of_birth');
            $table->foreignId('grade_id')->nullable()->constrained('grades')->nullOnDelete();
            $table->string('home_language', 8)->default('en');
            $table->string('province', 4)->nullable()->comment('ISO 3166-2:ZA subdivision, e.g. GP, KZN');
            $table->json('avatar')->nullable()->comment('Avatar builder choices and earned items');
            $table->string('status', 16)->default('active')->index();
            $table->timestamp('onboarded_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learner_profiles');
    }
};
