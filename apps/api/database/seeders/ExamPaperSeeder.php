<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Subject;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Grade 12 matric mock outlines for launch (S18-3), modelled on the NSC
 * examination guidelines: time, total marks and marks per topic area.
 * Keywords match CAPS topic titles; HQ → Exams can change everything.
 */
final class ExamPaperSeeder extends Seeder
{
    /** @var array<string, list<array{0: string, 1: string, 2: int, 3: int, 4: list<array{0: string, 1: int, 2: list<string>}>}>> */
    private const PAPERS = [
        'MATH' => [
            ['P1', 'Mathematics Paper 1', 180, 150, [['Algebra, equations and inequalities', 25, ['algebra', 'equation', 'inequalit']], ['Number patterns and sequences', 25, ['pattern', 'sequence', 'series']], ['Finance, growth and decay', 15, ['finance', 'growth', 'decay', 'annuit']], ['Functions and graphs', 35, ['function', 'graph', 'inverse', 'logarithm']], ['Differential calculus', 35, ['calculus', 'derivative', 'differentia']], ['Probability', 15, ['probabilit', 'counting']]]],
            ['P2', 'Mathematics Paper 2', 180, 150, [['Statistics', 20, ['statistic', 'data', 'regression']], ['Analytical geometry', 40, ['analytical', 'coordinate']], ['Trigonometry', 50, ['trigonometr']], ['Euclidean geometry and measurement', 40, ['euclidean', 'geometry', 'measurement', 'circle']]]],
        ],
        'MATH_LIT' => [
            ['P1', 'Mathematical Literacy Paper 1', 180, 150, [['Finance', 50, ['financ', 'tariff', 'budget', 'interest']], ['Measurement', 40, ['measur', 'conversion']], ['Maps, plans and representations', 30, ['map', 'plan', 'scale']], ['Data handling and probability', 30, ['data', 'probabilit']]]],
            ['P2', 'Mathematical Literacy Paper 2', 180, 150, [['Finance', 50, ['financ', 'tax', 'inflation', 'exchange']], ['Measurement', 35, ['measur']], ['Maps, plans and representations', 35, ['map', 'plan']], ['Data handling and probability', 30, ['data', 'probabilit']]]],
        ],
        'PHYS_SCI' => [
            ['P1', 'Physical Sciences Paper 1 (Physics)', 180, 150, [['Mechanics', 63, ['momentum', 'newton', 'motion', 'work', 'energy', 'power', 'projectile']], ['Waves, sound and light', 17, ['doppler', 'wave', 'sound', 'light']], ['Electricity and magnetism', 55, ['electric', 'circuit', 'magnet', 'motor', 'generator']], ['Matter and materials', 15, ['photoelectric', 'spectra', 'matter']]]],
            ['P2', 'Physical Sciences Paper 2 (Chemistry)', 180, 150, [['Organic chemistry', 50, ['organic', 'hydrocarbon', 'polymer']], ['Reaction rates and equilibrium', 40, ['rate', 'equilibrium']], ['Acids and bases', 20, ['acid', 'base']], ['Electrochemistry and fertilisers', 40, ['electrochem', 'galvanic', 'electrolytic', 'fertili']]]],
        ],
        'LIFE_SCI' => [
            ['P1', 'Life Sciences Paper 1', 150, 150, [['Reproduction', 45, ['reproduction', 'meiosis']], ['Responding to the environment (humans)', 60, ['nervous', 'endocrine', 'homeostasis', 'eye', 'ear', 'responding']], ['Responding to the environment (plants)', 15, ['plant hormone', 'plants']], ['Human impact on the environment', 30, ['impact', 'environment']]]],
            ['P2', 'Life Sciences Paper 2', 150, 150, [['DNA and protein synthesis', 27, ['dna', 'rna', 'protein']], ['Meiosis', 23, ['meiosis']], ['Genetics and inheritance', 45, ['genetic', 'inheritance']], ['Evolution', 55, ['evolution', 'selection', 'human evolution']]]],
        ],
        'ACCOUNTING' => [
            ['P1', 'Accounting Paper 1', 120, 150, [['Financial statements', 60, ['financial statement', 'companies']], ['Analysis and interpretation', 35, ['analysis', 'interpretation']], ['Audits and ethics', 20, ['audit', 'ethic']], ['Reconciliations', 35, ['reconciliation', 'bank', 'debtors', 'creditors']]]],
            ['P2', 'Accounting Paper 2', 120, 150, [['Cost accounting', 40, ['cost', 'manufactur']], ['Budgeting', 40, ['budget', 'cash']], ['Inventory valuation', 35, ['inventor', 'stock']], ['Fixed assets', 35, ['asset']]]],
        ],
        'GEOGRAPHY' => [
            ['P1', 'Geography Paper 1', 180, 150, [['Climate and weather', 60, ['climate', 'weather', 'cyclone']], ['Geomorphology', 60, ['geomorphology', 'drainage', 'river', 'fluvial']], ['Rural and urban settlement', 15, ['settlement']], ['Economic geography of South Africa', 15, ['economic']]]],
            ['P2', 'Geography Paper 2 (map work)', 90, 75, [['Map calculations and interpretation', 50, ['map', 'mapwork', 'topographic']], ['Geographical information systems', 25, ['gis', 'information system']]]],
        ],
        'BUSINESS' => [
            ['P1', 'Business Studies Paper 1', 120, 150, [['Business environments', 60, ['environment', 'legislation']], ['Business operations', 90, ['operation', 'human resource', 'quality']]]],
            ['P2', 'Business Studies Paper 2', 120, 150, [['Business ventures', 75, ['venture', 'investment', 'insurance', 'presentation']], ['Business roles', 75, ['role', 'ethic', 'creative', 'team', 'conflict']]]],
        ],
    ];

    public function run(): void
    {
        foreach (self::PAPERS as $code => $papers) {
            $subjectId = Subject::query()->where('code', $code)->value('id');
            if ($subjectId === null) {
                continue;
            }
            foreach ($papers as [$paper, $title, $minutes, $marks, $sections]) {
                DB::table('exam_papers')->updateOrInsert(['subject_id' => $subjectId, 'grade_code' => '12', 'code' => $paper], [
                    'title' => $title, 'minutes' => $minutes, 'total_marks' => $marks,
                    'sections' => json_encode(array_map(fn (array $s): array => ['title' => $s[0], 'marks' => $s[1], 'keywords' => $s[2]], $sections)),
                    'active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }
}
