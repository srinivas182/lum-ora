<?php

declare(strict_types=1);

namespace App\Domain\Careers;

/**
 * Deterministic starting links for each career (Sprint 8B, S8-1, S8-5), keyed
 * on the OFO 2021 code: the longest matching prefix wins.
 *
 * - Strength areas with weights (how central each area is to the work).
 * - School subjects that are required or helpful (FET subject codes).
 * - Typical study routes with NQF levels (shown as "typical"; learners are
 *   told to confirm with the institution). University programmes and APS
 *   come in Sprints 13–14.
 *
 * The automatic writer and fact-checker can refine these per career; HQ can
 * edit them.
 */
final class CareerRules
{
    /** @var array<int|string, array<string, float>> keys are OFO prefixes (PHP turns numeric ones into ints) */
    public const AREAS = [
        '214' => ['making' => 1.0, 'thinking' => 0.7], '215' => ['making' => 1.0, 'thinking' => 0.7],
        '2143' => ['nature' => 0.8, 'making' => 0.7], '2145' => ['making' => 0.8, 'thinking' => 0.6, 'nature' => 0.5], '2146' => ['making' => 0.8, 'thinking' => 0.6, 'nature' => 0.5],
        '2149' => ['making' => 0.8, 'nature' => 0.6], '311' => ['making' => 1.0, 'thinking' => 0.5], '312' => ['making' => 0.8, 'leading' => 0.6],
        '3118' => ['making' => 0.8, 'creating' => 0.6], '3111' => ['nature' => 0.8, 'making' => 0.6], '3119' => ['nature' => 0.7, 'making' => 0.7],
        '221' => ['people' => 1.0, 'nature' => 0.7], '222' => ['people' => 1.0, 'nature' => 0.6], '2251' => ['nature' => 1.0, 'people' => 0.5],
        '2262' => ['nature' => 0.8, 'people' => 0.7], '2263' => ['nature' => 0.7, 'leading' => 0.6], '2264' => ['people' => 1.0, 'nature' => 0.6],
        '2634' => ['people' => 1.0, 'thinking' => 0.5], '321' => ['people' => 0.7, 'nature' => 0.6, 'making' => 0.5], '322' => ['people' => 1.0, 'nature' => 0.5], '532' => ['people' => 1.0],
        '132' => ['leading' => 1.0, 'making' => 0.6], '1311' => ['leading' => 0.8, 'nature' => 0.9], '121' => ['leading' => 1.0, 'thinking' => 0.7],
        '1331' => ['leading' => 1.0, 'thinking' => 0.6], '1342' => ['leading' => 1.0, 'people' => 0.7], '1345' => ['leading' => 1.0, 'people' => 0.7],
        '25' => ['thinking' => 1.0, 'making' => 0.6], '2356' => ['people' => 0.7, 'thinking' => 0.7], '2622' => ['leading' => 0.7, 'thinking' => 0.6],
        '23' => ['people' => 1.0, 'leading' => 0.5, 'creating' => 0.3], '242' => ['people' => 0.8, 'leading' => 0.6], '2422' => ['thinking' => 0.9, 'leading' => 0.6],
        '64' => ['making' => 1.0], '65' => ['making' => 1.0, 'thinking' => 0.3], '67' => ['making' => 1.0, 'thinking' => 0.4], '68' => ['making' => 0.8, 'creating' => 0.5],
        '681' => ['making' => 0.6, 'creating' => 0.6], '683' => ['creating' => 0.8, 'making' => 0.8], '3434' => ['creating' => 0.8, 'making' => 0.6], '6113' => ['nature' => 1.0, 'making' => 0.6],
        '213' => ['nature' => 1.0, 'thinking' => 0.6], '2132' => ['nature' => 1.0, 'leading' => 0.3], '7341' => ['making' => 0.9, 'nature' => 0.5],
        '241' => ['thinking' => 0.9, 'leading' => 0.6], '2121' => ['thinking' => 1.0], '331' => ['thinking' => 0.7, 'people' => 0.5, 'leading' => 0.4], '332' => ['people' => 0.8, 'leading' => 0.5],
        '211' => ['nature' => 1.0, 'thinking' => 0.7], '2133' => ['nature' => 1.0, 'thinking' => 0.5],
        '216' => ['creating' => 1.0, 'making' => 0.5], '2161' => ['creating' => 0.9, 'making' => 0.8, 'thinking' => 0.5], '2164' => ['leading' => 0.7, 'thinking' => 0.7, 'creating' => 0.5], '2165' => ['thinking' => 0.8, 'nature' => 0.5, 'making' => 0.5],
        '264' => ['creating' => 0.9, 'people' => 0.6], '3432' => ['creating' => 1.0, 'making' => 0.5], '3521' => ['creating' => 1.0, 'making' => 0.5], '3513' => ['thinking' => 0.8, 'nature' => 0.6], '2632' => ['people' => 0.7, 'creating' => 0.6],
    ];

    /** @var array<int|string, array<string, string>> OFO prefix => subject code => required|helpful */
    public const SUBJECTS = [
        '214' => ['MATH' => 'required', 'PHYS_SCI' => 'required', 'EGD' => 'helpful'], '215' => ['MATH' => 'required', 'PHYS_SCI' => 'required', 'EGD' => 'helpful'],
        '311' => ['MATH' => 'required', 'PHYS_SCI' => 'helpful', 'EGD' => 'helpful'], '312' => ['MATH' => 'required', 'PHYS_SCI' => 'helpful'], '3118' => ['MATH' => 'required', 'EGD' => 'helpful'],
        '221' => ['MATH' => 'required', 'PHYS_SCI' => 'required', 'LIFE_SCI' => 'required'], '2251' => ['MATH' => 'required', 'PHYS_SCI' => 'required', 'LIFE_SCI' => 'required'],
        '2262' => ['MATH' => 'required', 'PHYS_SCI' => 'required', 'LIFE_SCI' => 'helpful'], '2264' => ['MATH' => 'required', 'PHYS_SCI' => 'required', 'LIFE_SCI' => 'required'],
        '222' => ['LIFE_SCI' => 'required', 'MATH' => 'helpful', 'PHYS_SCI' => 'helpful'], '322' => ['LIFE_SCI' => 'helpful'], '532' => ['LIFE_SCI' => 'helpful'],
        '321' => ['MATH' => 'required', 'PHYS_SCI' => 'required', 'LIFE_SCI' => 'helpful'], '2263' => ['LIFE_SCI' => 'required', 'PHYS_SCI' => 'helpful'], '2634' => ['LIFE_SCI' => 'helpful', 'EN_HL' => 'helpful'],
        '25' => ['MATH' => 'required', 'IT' => 'helpful', 'CAT' => 'helpful'], '133' => ['MATH' => 'required', 'IT' => 'helpful'], '2356' => ['IT' => 'helpful', 'CAT' => 'helpful'],
        '23' => ['EN_HL' => 'helpful'], '242' => ['EN_HL' => 'helpful', 'BUSINESS' => 'helpful'], '1345' => ['EN_HL' => 'helpful'],
        '64' => ['MATH_LIT' => 'helpful', 'CIVIL_TECH' => 'helpful'], '65' => ['MATH' => 'helpful', 'MECH_TECH' => 'helpful', 'EGD' => 'helpful'], '653' => ['MATH' => 'helpful', 'MECH_TECH' => 'helpful'],
        '67' => ['MATH' => 'helpful', 'ELEC_TECH' => 'helpful', 'PHYS_SCI' => 'helpful'], '681' => ['HOSPITALITY' => 'helpful', 'CONSUMER' => 'helpful'], '683' => ['CONSUMER' => 'helpful', 'DESIGN' => 'helpful'],
        '3434' => ['HOSPITALITY' => 'helpful', 'CONSUMER' => 'helpful'], '6113' => ['AGRI_SCI' => 'helpful', 'LIFE_SCI' => 'helpful'],
        '213' => ['MATH' => 'required', 'LIFE_SCI' => 'required', 'PHYS_SCI' => 'helpful'], '2132' => ['MATH' => 'required', 'LIFE_SCI' => 'required', 'AGRI_SCI' => 'helpful'],
        '1311' => ['AGRI_SCI' => 'helpful', 'BUSINESS' => 'helpful'], '7341' => ['AGRI_TECH' => 'helpful'], '3119' => ['PHYS_SCI' => 'helpful', 'LIFE_SCI' => 'helpful'],
        '241' => ['MATH' => 'required', 'ACCOUNTING' => 'helpful', 'ECONOMICS' => 'helpful'], '121' => ['MATH' => 'required', 'ACCOUNTING' => 'helpful', 'BUSINESS' => 'helpful'],
        '2422' => ['MATH' => 'required', 'ACCOUNTING' => 'helpful'], '2121' => ['MATH' => 'required', 'PHYS_SCI' => 'helpful'], '331' => ['MATH' => 'helpful', 'ACCOUNTING' => 'helpful'], '332' => ['BUSINESS' => 'helpful'],
        '211' => ['MATH' => 'required', 'PHYS_SCI' => 'required'], '2133' => ['MATH' => 'required', 'LIFE_SCI' => 'required', 'GEOGRAPHY' => 'helpful'], '3111' => ['MATH' => 'required', 'PHYS_SCI' => 'required'],
        '216' => ['VISUAL_ARTS' => 'helpful', 'DESIGN' => 'helpful'], '2161' => ['MATH' => 'required', 'PHYS_SCI' => 'helpful', 'EGD' => 'helpful'], '2164' => ['MATH' => 'required', 'GEOGRAPHY' => 'helpful'],
        '2165' => ['MATH' => 'required', 'PHYS_SCI' => 'helpful', 'GEOGRAPHY' => 'helpful'], '2166' => ['VISUAL_ARTS' => 'helpful', 'IT' => 'helpful', 'DESIGN' => 'helpful'],
        '264' => ['EN_HL' => 'required'], '3432' => ['DESIGN' => 'helpful', 'VISUAL_ARTS' => 'helpful'], '3521' => ['VISUAL_ARTS' => 'helpful', 'DRAMATIC_ARTS' => 'helpful'], '3513' => ['MATH' => 'required', 'GEOGRAPHY' => 'helpful'],
        '2632' => ['HISTORY' => 'helpful', 'EN_HL' => 'helpful'],
    ];

    /**
     * Typical routes by OFO major group (first digit), with professional-degree exceptions.
     *
     * @return list<array{0: string, 1: int, 2: string, 3: string}>
     */
    public static function paths(string $ofo, string $title): array
    {
        $professional8 = ['214', '215', '221', '2251', '2262', '2264'];
        if (str_contains($title, 'Technologist')) {
            return [['uot', 7, 'Bachelor of Engineering Technology at a university of technology', '3 years'], ['tvet', 6, 'Start with a Diploma at a university of technology or TVET college, then build up', '3 years']];
        }
        if (self::prefix($ofo, ['2634']) !== null) {
            return [['university', 7, 'A bachelor’s degree in psychology, then honours', '4 years'], ['university', 9, 'A master’s in clinical psychology and an internship', '2–3 years more']];
        }
        if (self::prefix($ofo, $professional8) !== null) {
            return [['university', 8, 'A professional degree at a university', '4–6 years']];
        }
        if (self::prefix($ofo, ['222']) !== null) {
            return [['university', 8, 'Bachelor of Nursing and Midwifery at a university or nursing college', '4 years'], ['tvet', 6, 'Diploma in Nursing at a nursing college', '3 years']];
        }

        return match ($ofo[0]) {
            '1' => [['university', 7, 'A degree in the field, then years of work experience', '3–4 years'], ['learnership', 5, 'Grow into the role through workplace learning and short management courses', 'varies']],
            '2' => [['university', 7, 'A bachelor’s degree at a university', '3–4 years'], ['uot', 6, 'A diploma at a university of technology, then further study', '3 years']],
            '3' => [['uot', 6, 'A diploma at a university of technology or TVET college', '3 years'], ['learnership', 5, 'A learnership with an employer, with a Higher Certificate', '1–2 years']],
            '5' => [['short_course', 3, 'A short course or learnership with a care provider', '6–12 months']],
            '6' => [['tvet', 4, 'N1–N3 or NC(V) at a TVET college', '1–3 years'], ['apprenticeship', 4, 'An apprenticeship with an employer, ending in a trade test', '3–4 years']],
            default => [['learnership', 3, 'A learnership with an employer', '1 year']],
        };
    }

    /** @return array<string, float> */
    public static function areas(string $ofo): array
    {
        $key = self::prefix($ofo, array_keys(self::AREAS));

        return $key === null ? ['thinking' => 0.5] : self::AREAS[$key];
    }

    /** @return array<string, string> */
    public static function subjects(string $ofo): array
    {
        $key = self::prefix($ofo, array_keys(self::SUBJECTS));

        return $key === null ? [] : self::SUBJECTS[$key];
    }

    /** @param  list<string|int>  $prefixes */
    private static function prefix(string $ofo, array $prefixes): ?string
    {
        $best = null;
        foreach ($prefixes as $p) {
            $p = (string) $p;
            if (str_starts_with($ofo, $p) && ($best === null || strlen($p) > strlen($best))) {
                $best = $p;
            }
        }

        return $best;
    }
}
