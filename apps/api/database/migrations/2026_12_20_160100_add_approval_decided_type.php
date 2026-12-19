<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Sprint 6D: the learner hears back (in Lumora) when a parent answers their request. */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('notification_types')->insertOrIgnore(['key' => 'approval_decided', 'audience' => 'learner', 'label' => 'Request answered', 'description' => 'When your grown-up answers a request to change subjects or plan.',
            'channels' => json_encode(['in_app', 'push']), 'defaults' => json_encode(['in_app', 'push']), 'urgent' => false, 'can_opt_out' => true, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('notification_types')->where('key', 'approval_decided')->delete();
    }
};
