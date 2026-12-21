<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 17C: the live lesson room's recording (LiveKit Egress to the Lumora storage bucket). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $t): void {
            $t->string('egress_id', 64)->nullable()->after('room');
            $t->string('recording_key')->nullable()->after('egress_id');
            $t->string('recording_status', 12)->nullable()->after('recording_key')->comment('recording, ready, failed');
        });
    }

    public function down(): void
    {
        Schema::table('lessons', function (Blueprint $t): void {
            $t->dropColumn(['egress_id', 'recording_key', 'recording_status']);
        });
    }
};
