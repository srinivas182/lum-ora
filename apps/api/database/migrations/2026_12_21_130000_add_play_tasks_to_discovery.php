<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 8A: play tasks in discovery. Sort items have groups and each answer
 * a group; order items use the answers' positions as the right order. Both
 * carry the strength signals on the item, and a learner's answer is a
 * response (placements or an order) rather than one option.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('discovery_items', function (Blueprint $t): void {
            $t->jsonb('groups')->nullable(); // sort: [{en, zu}, …]
            $t->jsonb('signals')->nullable(); // sort/order: [{area, kind, value}]
        });
        Schema::table('discovery_options', function (Blueprint $t): void {
            $t->unsignedTinyInteger('group')->nullable();
        });
        Schema::table('discovery_responses', function (Blueprint $t): void {
            $t->foreignId('discovery_option_id')->nullable()->change();
            $t->jsonb('response')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('discovery_responses', fn (Blueprint $t) => $t->dropColumn('response'));
        Schema::table('discovery_options', fn (Blueprint $t) => $t->dropColumn('group'));
        Schema::table('discovery_items', fn (Blueprint $t) => $t->dropColumn(['groups', 'signals']));
    }
};
