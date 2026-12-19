<?php

declare(strict_types=1);

namespace App\Domain\Strengths;

use Illuminate\Support\Facades\DB;

/**
 * Default subject → strength area map (Sprint 7A, §4.1 "Mastery mapping").
 * Idempotent: rows HQ has already set are left alone, so HQ edits survive
 * every deploy.
 */
final class StrengthDefaults
{
    /** @var array<string, array<string, float>> */
    public const SUBJECT_MAP = [
        'thinking' => ['MATH' => 1.0, 'TECH_MATH' => 1.0, 'ELDA_MATHS' => 1.0, 'MATH_LIT' => 0.7, 'IT' => 0.6, 'ACCOUNTING' => 0.6, 'PHYS_SCI' => 0.5, 'EGD' => 0.4, 'ECONOMICS' => 0.4],
        'making' => ['TECH' => 1.0, 'CIVIL_TECH' => 1.0, 'ELEC_TECH' => 1.0, 'MECH_TECH' => 1.0, 'EGD' => 0.8, 'AGRI_TECH' => 0.8, 'NST' => 0.5, 'CAT' => 0.5, 'IT' => 0.5, 'CONSUMER' => 0.4, 'HOSPITALITY' => 0.4],
        'creating' => ['CREATIVE_ARTS' => 1.0, 'VISUAL_ARTS' => 1.0, 'MUSIC' => 1.0, 'DANCE' => 1.0, 'DRAMATIC_ARTS' => 1.0, 'DESIGN' => 1.0, 'ELDA_CREATIVITY' => 1.0],
        'people' => ['LO' => 0.8, 'LIFE_SKILLS' => 0.8, 'ELDA_IDENTITY' => 0.8, 'ELDA_WELLBEING' => 0.8, 'ELDA_COMMUNICATION' => 0.6, 'RELIGION' => 0.6, 'HOSPITALITY' => 0.6, 'SASL_HL' => 0.6, 'HISTORY' => 0.5, 'SOC_SCI' => 0.5, 'SPORT_SCI' => 0.5, 'CONSUMER' => 0.4],
        'nature' => ['NAT_SCI' => 1.0, 'LIFE_SCI' => 1.0, 'AGRI_SCI' => 1.0, 'MARINE_SCI' => 1.0, 'ELDA_WORLD' => 1.0, 'NST' => 0.8, 'PHYS_SCI' => 0.8, 'TECH_SCI' => 0.8, 'GEOGRAPHY' => 0.7, 'AGRI_MGMT' => 0.6, 'NAUTICAL_SCI' => 0.6, 'SPORT_SCI' => 0.4],
        'leading' => ['BUSINESS' => 1.0, 'EMS' => 1.0, 'ECONOMICS' => 0.8, 'TOURISM' => 0.7, 'MARITIME_ECON' => 0.7, 'ACCOUNTING' => 0.5, 'AGRI_MGMT' => 0.5, 'LO' => 0.3, 'HISTORY' => 0.3],
    ];

    public static function applySubjectMap(): int
    {
        $areas = DB::table('strength_areas')->pluck('id', 'key');
        $subjects = DB::table('subjects')->pluck('id', 'code');
        $rows = [];
        foreach (self::SUBJECT_MAP as $area => $codes) {
            foreach ($codes as $code => $weight) {
                if (isset($subjects[$code], $areas[$area])) {
                    $rows[] = ['subject_id' => $subjects[$code], 'strength_area_id' => $areas[$area], 'weight' => $weight];
                }
            }
        }
        // Home languages feed creating and people; additional languages feed people.
        foreach ($subjects as $code => $id) {
            $code = (string) $code;
            if (str_ends_with($code, '_HL') && $code !== 'SASL_HL' && isset($areas['creating'], $areas['people'])) {
                $rows[] = ['subject_id' => $id, 'strength_area_id' => $areas['creating'], 'weight' => 0.5];
                $rows[] = ['subject_id' => $id, 'strength_area_id' => $areas['people'], 'weight' => 0.3];
            } elseif (str_ends_with($code, '_FAL') && isset($areas['people'])) {
                $rows[] = ['subject_id' => $id, 'strength_area_id' => $areas['people'], 'weight' => 0.4];
            }
        }

        return $rows === [] ? 0 : DB::table('subject_strength_areas')->insertOrIgnore($rows);
    }
}
