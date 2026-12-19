<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sprint 6B (S6-5): subject terms with their isiZulu explanation, generated
 * by one model and confirmed by a second. Lum AI keeps the English term and
 * puts the isiZulu beside it ("numerator — inombolo engenhla").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('glossary_terms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $table->string('term', 80)->comment('English subject term');
            $table->string('language', 8);
            $table->string('translation', 160);
            $table->string('source', 16)->default('ai')->comment('ai, regenerated');
            $table->json('checks')->nullable()->comment('the two models and their verdicts');
            $table->string('status', 12)->default('active')->comment('active, withdrawn');
            $table->unsignedSmallInteger('reports')->default(0);
            $table->timestamps();
            $table->unique(['subject_id', 'term', 'language']);
        });
        Schema::table('subjects', function (Blueprint $table): void {
            $table->boolean('keep_english_terms')->default(true)->comment('Lum AI keeps subject terms in English beside the home-language explanation');
        });
    }

    public function down(): void
    {
        Schema::table('subjects', fn (Blueprint $table) => $table->dropColumn('keep_english_terms'));
        Schema::dropIfExists('glossary_terms');
    }
};
