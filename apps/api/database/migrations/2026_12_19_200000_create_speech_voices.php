<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Read-aloud voice per language (Sprint 4D, S4-4): the device's own voice unless HQ picks Azure or Google. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('speech_voices', function (Blueprint $table) {
            $table->string('language', 8)->primary();
            $table->string('source', 8)->default('device')->comment('device, azure, google');
            $table->string('voice', 80)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('speech_voices');
    }
};
