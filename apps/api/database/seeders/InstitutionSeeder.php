<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Universities\UniversityData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The 26 public universities of South Africa (Sprint 13A, S13-1): names,
 * provinces and websites only. APS rules start as the common default and are
 * marked unverified until HQ checks them against each prospectus. No
 * programmes are seeded: HQ enters or imports them from the source.
 */
class InstitutionSeeder extends Seeder
{
    /** @var list<array{0: string, 1: string, 2: string, 3: string, 4: string}> slug, name, short name, province, website */
    public const UNIVERSITIES = [
        ['uct', 'University of Cape Town', 'UCT', 'WC', 'https://www.uct.ac.za'],
        ['wits', 'University of the Witwatersrand', 'Wits', 'GP', 'https://www.wits.ac.za'],
        ['sun', 'Stellenbosch University', 'SU', 'WC', 'https://www.sun.ac.za'],
        ['up', 'University of Pretoria', 'UP', 'GP', 'https://www.up.ac.za'],
        ['uj', 'University of Johannesburg', 'UJ', 'GP', 'https://www.uj.ac.za'],
        ['ukzn', 'University of KwaZulu-Natal', 'UKZN', 'KZN', 'https://www.ukzn.ac.za'],
        ['ru', 'Rhodes University', 'RU', 'EC', 'https://www.ru.ac.za'],
        ['uwc', 'University of the Western Cape', 'UWC', 'WC', 'https://www.uwc.ac.za'],
        ['nwu', 'North-West University', 'NWU', 'NW', 'https://www.nwu.ac.za'],
        ['ufs', 'University of the Free State', 'UFS', 'FS', 'https://www.ufs.ac.za'],
        ['nmu', 'Nelson Mandela University', 'NMU', 'EC', 'https://www.mandela.ac.za'],
        ['unisa', 'University of South Africa', 'UNISA', 'GP', 'https://www.unisa.ac.za'],
        ['ul', 'University of Limpopo', 'UL', 'LP', 'https://www.ul.ac.za'],
        ['univen', 'University of Venda', 'Univen', 'LP', 'https://www.univen.ac.za'],
        ['ufh', 'University of Fort Hare', 'UFH', 'EC', 'https://www.ufh.ac.za'],
        ['unizulu', 'University of Zululand', 'UniZulu', 'KZN', 'https://www.unizulu.ac.za'],
        ['wsu', 'Walter Sisulu University', 'WSU', 'EC', 'https://www.wsu.ac.za'],
        ['smu', 'Sefako Makgatho Health Sciences University', 'SMU', 'GP', 'https://www.smu.ac.za'],
        ['spu', 'Sol Plaatje University', 'SPU', 'NC', 'https://www.spu.ac.za'],
        ['ump', 'University of Mpumalanga', 'UMP', 'MP', 'https://www.ump.ac.za'],
        ['cput', 'Cape Peninsula University of Technology', 'CPUT', 'WC', 'https://www.cput.ac.za'],
        ['dut', 'Durban University of Technology', 'DUT', 'KZN', 'https://www.dut.ac.za'],
        ['tut', 'Tshwane University of Technology', 'TUT', 'GP', 'https://www.tut.ac.za'],
        ['cut', 'Central University of Technology', 'CUT', 'FS', 'https://www.cut.ac.za'],
        ['vut', 'Vaal University of Technology', 'VUT', 'GP', 'https://www.vut.ac.za'],
        ['mut', 'Mangosuthu University of Technology', 'MUT', 'KZN', 'https://www.mut.ac.za'],
    ];

    public function run(): void
    {
        foreach (self::UNIVERSITIES as [$slug, $name, $short, $province, $website]) {
            $type = in_array($slug, ['cput', 'dut', 'tut', 'cut', 'vut', 'mut'], true) ? 'university_of_technology' : 'university';
            $existing = DB::table('institutions')->where('slug', $slug)->first();
            $values = ['name' => $name, 'short_name' => $short, 'type' => $type, 'province' => $province, 'website' => $website, 'updated_at' => now()];
            if ($existing === null) {
                DB::table('institutions')->insert($values + ['slug' => $slug, 'aps_rules' => json_encode(UniversityData::DEFAULT_APS_RULES), 'active' => true, 'created_at' => now()]);
            } else {
                DB::table('institutions')->where('id', $existing->id)->update($values);
            }
        }
    }
}
