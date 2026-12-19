<?php

declare(strict_types=1);

use App\Domain\Strengths\StrengthDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Strength Map engine (Sprint 7A, spec §4.1). Six areas (working names until
 * Lumora's wording, S7-1), evidence with weights and a 12-month half-life,
 * the subject-to-area map used by mastery, and monthly snapshots.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strength_areas', function (Blueprint $t): void {
            $t->id();
            $t->string('key', 32)->unique();
            $t->jsonb('name');
            $t->jsonb('description');
            $t->jsonb('explore');
            $t->string('icon', 16);
            $t->string('colour', 7);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('subject_strength_areas', function (Blueprint $t): void {
            $t->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $t->foreignId('strength_area_id')->constrained()->cascadeOnDelete();
            $t->decimal('weight', 3, 2)->default(1);
            $t->primary(['subject_id', 'strength_area_id']);
        });

        Schema::create('strength_evidence', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->foreignId('strength_area_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 8); // interest | ability
            $t->decimal('value', 4, 3); // −1 … +1
            $t->decimal('weight', 4, 3);
            $t->string('source', 16); // activity | mastery | spark_card | lum_ai_topic
            $t->string('source_ref', 64)->nullable();
            $t->string('note', 200);
            $t->timestamp('observed_at');
            $t->timestamps();
            $t->index(['learner_profile_id', 'strength_area_id']);
            $t->unique(['learner_profile_id', 'strength_area_id', 'kind', 'source', 'source_ref'], 'strength_evidence_once');
        });

        Schema::create('strength_snapshots', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('learner_profile_id')->constrained()->cascadeOnDelete();
            $t->date('month');
            $t->jsonb('areas');
            $t->timestamps();
            $t->unique(['learner_profile_id', 'month']);
        });

        $areas = [
            ['thinking', 'Thinking & solving', 'Ukucabanga nokuxazulula', 'Puzzles, patterns and working things out.', 'Izimfumbe, amaphethini nokuthola izimpendulo.', 'Try number puzzles, coding games or strategy games.', 'Zama izimfumbe zezinombolo, imidlalo yekhodi noma yamasu.', '🧩', '#5B6CFF'],
            ['making', 'Making & building', 'Ukwenza nokwakha', 'Building, fixing and making things work.', 'Ukwakha, ukulungisa nokwenza izinto zisebenze.', 'Try building with blocks, boxes or the Workbench.', 'Zama ukwakha ngamabhulokhi, amabhokisi noma iWorkbench.', '🛠️', '#FF7A59'],
            ['creating', 'Creating & expressing', 'Ukudala nokuveza', 'Drawing, music, stories and new ideas.', 'Ukudweba, umculo, izindaba nemibono emisha.', 'Try drawing, writing a story or making music.', 'Zama ukudweba, ukubhala indaba noma ukwenza umculo.', '🎨', '#E255A1'],
            ['people', 'People & caring', 'Abantu nokunakekela', 'Helping, listening and working with others.', 'Ukusiza, ukulalela nokusebenza nabanye.', 'Try helping a friend learn something or caring for a pet.', 'Zama ukusiza umngane afunde okuthile noma ukunakekela isilwane.', '🤝', '#2BB673'],
            ['nature', 'Nature & science', 'Imvelo nesayensi', 'Plants, animals, space and how the world works.', 'Izitshalo, izilwane, umkhathi nokuthi umhlaba usebenza kanjani.', 'Try a simple experiment or watching birds and insects.', 'Zama ukuhlola okulula noma ukubuka izinyoni nezinambuzane.', '🌿', '#1FA2B8'],
            ['leading', 'Leading & organising', 'Ukuhola nokuhlela', 'Planning, deciding and getting things done.', 'Ukuhlela, ukunquma nokwenza izinto zenzeke.', 'Try planning a family outing or running a small stall.', 'Zama ukuhlela uhambo lomndeni noma ukuqhuba isitolo esincane.', '🧭', '#F2B233'],
        ];
        $now = now();
        foreach ($areas as $i => [$key, $en, $zu, $dEn, $dZu, $xEn, $xZu, $icon, $colour]) {
            DB::table('strength_areas')->insert([
                'key' => $key, 'name' => json_encode(['en' => $en, 'zu' => $zu]), 'description' => json_encode(['en' => $dEn, 'zu' => $dZu]),
                'explore' => json_encode(['en' => $xEn, 'zu' => $xZu]), 'icon' => $icon, 'colour' => $colour, 'sort' => $i + 1, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // Subject → area map; also applied by the seeder once subjects exist.
        StrengthDefaults::applySubjectMap();
    }

    public function down(): void
    {
        Schema::dropIfExists('strength_snapshots');
        Schema::dropIfExists('strength_evidence');
        Schema::dropIfExists('subject_strength_areas');
        Schema::dropIfExists('strength_areas');
    }
};
