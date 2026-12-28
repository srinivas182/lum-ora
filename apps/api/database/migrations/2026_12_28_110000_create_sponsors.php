<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sprint 22B: sponsors, and sponsorships of Career Talks and competitions with invoices. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sponsors', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->string('name', 160);
            $t->string('logo_path')->nullable();
            $t->string('website', 190)->nullable();
            $t->string('contact_name', 120)->nullable();
            $t->string('contact_email', 190)->nullable();
            $t->string('vat_number', 20)->nullable();
            $t->string('address', 300)->nullable();
            $t->string('status', 10)->default('active')->comment('active, inactive');
            $t->timestamps();
        });
        Schema::create('sponsorships', function (Blueprint $t): void {
            $t->id();
            $t->uuid('uuid')->unique();
            $t->foreignId('sponsor_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 12)->comment('talk or competition');
            $t->unsignedBigInteger('ref_id');
            $t->unsignedInteger('amount_cents')->comment('including VAT when Lumora is VAT-registered');
            $t->unsignedInteger('vat_cents')->default(0);
            $t->string('description', 200);
            $t->string('status', 10)->default('draft')->comment('draft, invoiced, paid, cancelled');
            $t->string('invoice_number', 20)->nullable()->unique();
            $t->timestamp('invoiced_at')->nullable();
            $t->date('due_on')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index(['kind', 'ref_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sponsorships');
        Schema::dropIfExists('sponsors');
    }
};
