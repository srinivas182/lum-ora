<?php

declare(strict_types=1);

use Database\Seeders\InstitutionSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * University requirements database (Sprint 13A, S13-1, S13-2): APS counting
 * rules per institution, programme verification (who and when), status, an
 * APS for Mathematical Literacy, and "one of" subject groups.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $t): void {
            $t->string('short_name', 24)->nullable();
            $t->jsonb('aps_rules')->nullable();
            $t->timestamp('aps_rules_verified_at')->nullable();
            $t->boolean('active')->default(true);
        });
        Schema::table('programmes', function (Blueprint $t): void {
            $t->string('faculty', 160)->nullable();
            // Points scales differ: up to about 50 on level scales, up to 600 for percentage scores (UCT).
            $t->unsignedSmallInteger('min_aps')->nullable()->change();
            $t->unsignedSmallInteger('aps_maths_lit')->nullable();
            $t->string('status', 12)->default('draft');
            $t->timestamp('verified_at')->nullable();
            $t->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('notes', 500)->nullable();
            $t->index(['status', 'verified_at']);
        });
        Schema::table('programme_subject_requirements', function (Blueprint $t): void {
            $t->char('alt_group', 1)->nullable();
            $t->dropUnique(['programme_id', 'subject_id']);
            $t->unique(['programme_id', 'subject_id', 'alt_group']);
        });
        (new InstitutionSeeder)->run();
    }

    public function down(): void
    {
        Schema::table('programme_subject_requirements', function (Blueprint $t): void {
            $t->dropUnique(['programme_id', 'subject_id', 'alt_group']);
            $t->dropColumn('alt_group');
            $t->unique(['programme_id', 'subject_id']);
        });
        Schema::table('programmes', function (Blueprint $t): void {
            $t->dropConstrainedForeignId('verified_by_user_id');
            $t->dropColumn(['faculty', 'aps_maths_lit', 'status', 'verified_at', 'notes']);
        });
        Schema::table('institutions', fn (Blueprint $t) => $t->dropColumn(['short_name', 'aps_rules', 'aps_rules_verified_at', 'active']));
    }
};
