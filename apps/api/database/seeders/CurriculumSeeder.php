<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Grade;
use App\Models\Phase;
use App\Models\Subject;
use Illuminate\Database\Seeder;

/**
 * Curriculum structure for every grade: Early Years (National Curriculum
 * Framework, birth to four) and Grades R–12 (CAPS). Idempotent: safe to run
 * on every deploy. Topics are authored later in the Content Studio.
 */
final class CurriculumSeeder extends Seeder
{
    /** South Africa's 12 official languages (code => name). */
    public const LANGUAGES = [
        'en' => 'English', 'af' => 'Afrikaans', 'zu' => 'isiZulu', 'xh' => 'isiXhosa', 'nr' => 'isiNdebele',
        'nso' => 'Sepedi', 'st' => 'Sesotho', 'tn' => 'Setswana', 'ss' => 'siSwati', 've' => 'Tshivenda',
        'ts' => 'Xitsonga', 'sasl' => 'South African Sign Language',
    ];

    private const PHASES = [
        ['early_years', 'Early Years', ['EY1' => ['Early Years 1', 1], 'EY2' => ['Early Years 2', 2], 'EY3' => ['Early Years 3', 3], 'EY4' => ['Early Years 4', 4]]],
        ['foundation', 'Foundation Phase', ['R' => ['Grade R', 5], '1' => ['Grade 1', 6], '2' => ['Grade 2', 7], '3' => ['Grade 3', 8]]],
        ['intermediate', 'Intermediate Phase', ['4' => ['Grade 4', 9], '5' => ['Grade 5', 10], '6' => ['Grade 6', 11]]],
        ['senior', 'Senior Phase', ['7' => ['Grade 7', 12], '8' => ['Grade 8', 13], '9' => ['Grade 9', 14]]],
        ['fet', 'Further Education and Training', ['10' => ['Grade 10', 15], '11' => ['Grade 11', 16], '12' => ['Grade 12', 17]]],
    ];

    /** Early Learning and Development Areas (NCF). */
    private const EARLY = [
        'ELDA_WELLBEING' => 'Well-being', 'ELDA_IDENTITY' => 'Identity and Belonging', 'ELDA_COMMUNICATION' => 'Communication',
        'ELDA_MATHS' => 'Exploring Mathematics', 'ELDA_CREATIVITY' => 'Creativity', 'ELDA_WORLD' => 'Knowledge and Understanding of the World',
    ];

    /** Non-language subjects per phase: code => [name, compulsory]. */
    private const CORE = [
        'foundation' => ['MATH' => ['Mathematics', true], 'LIFE_SKILLS' => ['Life Skills', true]],
        'intermediate' => ['MATH' => ['Mathematics', true], 'NST' => ['Natural Sciences and Technology', true], 'SOC_SCI' => ['Social Sciences', true], 'LIFE_SKILLS' => ['Life Skills', true]],
        'senior' => ['MATH' => ['Mathematics', true], 'NAT_SCI' => ['Natural Sciences', true], 'SOC_SCI' => ['Social Sciences', true], 'TECH' => ['Technology', true], 'EMS' => ['Economic and Management Sciences', true], 'LO' => ['Life Orientation', true], 'CREATIVE_ARTS' => ['Creative Arts', true]],
        'fet' => [
            'MATH' => ['Mathematics', false], 'MATH_LIT' => ['Mathematical Literacy', false], 'TECH_MATH' => ['Technical Mathematics', false], 'LO' => ['Life Orientation', true],
            'PHYS_SCI' => ['Physical Sciences', false], 'LIFE_SCI' => ['Life Sciences', false], 'TECH_SCI' => ['Technical Sciences', false], 'ACCOUNTING' => ['Accounting', false],
            'BUSINESS' => ['Business Studies', false], 'ECONOMICS' => ['Economics', false], 'GEOGRAPHY' => ['Geography', false], 'HISTORY' => ['History', false],
            'AGRI_SCI' => ['Agricultural Sciences', false], 'AGRI_TECH' => ['Agricultural Technology', false], 'AGRI_MGMT' => ['Agricultural Management Practices', false],
            'CAT' => ['Computer Applications Technology', false], 'IT' => ['Information Technology', false], 'EGD' => ['Engineering Graphics and Design', false],
            'CIVIL_TECH' => ['Civil Technology', false], 'ELEC_TECH' => ['Electrical Technology', false], 'MECH_TECH' => ['Mechanical Technology', false],
            'TOURISM' => ['Tourism', false], 'CONSUMER' => ['Consumer Studies', false], 'HOSPITALITY' => ['Hospitality Studies', false],
            'DRAMATIC_ARTS' => ['Dramatic Arts', false], 'VISUAL_ARTS' => ['Visual Arts', false], 'MUSIC' => ['Music', false], 'DANCE' => ['Dance Studies', false],
            'DESIGN' => ['Design', false], 'RELIGION' => ['Religion Studies', false], 'MARINE_SCI' => ['Marine Sciences', false], 'MARITIME_ECON' => ['Maritime Economics', false],
            'NAUTICAL_SCI' => ['Nautical Science', false], 'SPORT_SCI' => ['Sport and Exercise Science', false],
        ],
    ];

    public function run(): void
    {
        foreach (self::PHASES as $sortPhase => [$code, $name, $grades]) {
            $phase = Phase::updateOrCreate(['code' => $code], ['name' => $name, 'sort' => $sortPhase + 1]);
            foreach ($grades as $gradeCode => [$gradeName, $age]) {
                Grade::updateOrCreate(['code' => (string) $gradeCode], ['phase_id' => $phase->id, 'name' => $gradeName, 'typical_age' => $age, 'sort' => $age]);
            }
        }

        foreach (self::EARLY as $code => $name) {
            $subject = $this->subject($code, $name, 'early_learning');
            $this->attach($subject, ['EY1', 'EY2', 'EY3', 'EY4'], true, 1, 'fixed');
        }

        $languageSubjects = $this->languageSubjects();
        $phaseGrades = ['foundation' => ['R', '1', '2', '3'], 'intermediate' => ['4', '5', '6'], 'senior' => ['7', '8', '9'], 'fet' => ['10', '11', '12']];

        foreach ($phaseGrades as $phase => $grades) {
            foreach ($languageSubjects as $subject) {
                // A learner takes one Home Language and (from Grade 1) one First Additional Language.
                $fal = $subject->language_level === 'FAL';
                $this->attach($subject, $fal ? array_values(array_diff($grades, ['R'])) : $grades, false, 4, $fal ? 'additional_language' : 'home_language');
            }
            foreach (self::CORE[$phase] as $code => [$name, $compulsory]) {
                $isMaths = $phase === 'fet' && in_array($code, ['MATH', 'MATH_LIT', 'TECH_MATH'], true);
                $kind = $phase === 'fet' && ! $compulsory && ! $isMaths ? 'elective' : 'core';
                $selection = $isMaths ? 'maths' : ($kind === 'elective' ? 'elective' : 'fixed');
                $this->attach($this->subject($code, $name, $kind), $grades, $compulsory, 4, $selection);
            }
        }

        // Grade R takes no First Additional Language (cleans up earlier seeds).
        $gradeR = Grade::query()->where('code', 'R')->first();
        $gradeR?->subjects()->detach(Subject::query()->where('language_level', 'FAL')->pluck('id'));
    }

    /** @return list<Subject> */
    private function languageSubjects(): array
    {
        $subjects = [];
        foreach (self::LANGUAGES as $code => $name) {
            $levels = $code === 'sasl' ? ['HL' => 'Home Language'] : ['HL' => 'Home Language', 'FAL' => 'First Additional Language'];
            foreach ($levels as $level => $levelName) {
                $subjects[] = Subject::updateOrCreate(
                    ['code' => strtoupper($code).'_'.$level],
                    ['name' => "{$name} {$levelName}", 'kind' => 'language', 'language' => $code, 'language_level' => $level, 'is_active' => true],
                );
            }
        }

        return $subjects;
    }

    private function subject(string $code, string $name, string $kind): Subject
    {
        return Subject::updateOrCreate(['code' => $code], ['name' => $name, 'kind' => $kind, 'is_active' => true]);
    }

    /** @param  list<string>  $gradeCodes */
    private function attach(Subject $subject, array $gradeCodes, bool $compulsory, int $terms = 4, string $selection = 'fixed'): void
    {
        $ids = Grade::query()->whereIn('code', $gradeCodes)->pluck('id');
        $subject->grades()->syncWithoutDetaching(
            $ids->mapWithKeys(fn (int $id): array => [$id => ['is_compulsory' => $compulsory, 'terms' => $terms, 'selection' => $selection]])->all(),
        );
    }
}
