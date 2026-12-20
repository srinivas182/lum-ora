<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Workbench\WorkbenchEngine;
use App\Models\Challenge;
use App\Models\Skill;
use App\Models\SkillLevel;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Launch Workbench content (Sprint 9): Engineering & Building with a bridges
 * level (the demo beam bridge) and a towers level. Every challenge's
 * reference solution must pass the engine, or seeding stops. Re-running
 * never overwrites a challenge HQ has edited (source `hq`).
 */
class WorkbenchSeeder extends Seeder
{
    public function run(WorkbenchEngine $engine): void
    {
        $skill = Skill::query()->firstOrCreate(['key' => 'engineering'], [
            'name' => ['en' => 'Engineering & Building', 'zu' => 'Ubunjiniyela Nokwakha'],
            'description' => ['en' => 'Design, build and test bridges and towers.', 'zu' => 'Klama, wakhe futhi uhlole amabhuloho nemibhoshongo.'],
            'icon' => '🏗️', 'colour' => '#F4B740', 'areas' => ['making' => 1.0, 'thinking' => 0.6], 'age_from' => 8, 'age_to' => 18, 'status' => 'published', 'sort' => 1,
        ]);
        $river = ['width' => 12, 'height' => 6, 'depth' => 3, 'ground' => [3, 3, 3, 0, 0, 0, 0, 0, 0, 3, 3, 3], 'road' => 3];
        $stream = ['width' => 8, 'height' => 5, 'depth' => 3, 'ground' => [2, 2, 2, 0, 0, 2, 2, 2], 'road' => 2];
        $field = ['width' => 6, 'height' => 9, 'depth' => 3, 'ground' => [0, 0, 0, 0, 0, 0]];
        $beam = fn (string $m, int $x, int $y, int $l = 4, int $d = 1): array => ['kind' => 'beam', 'material' => $m, 'length' => $l, 'depth' => $d, 'x' => $x, 'y' => $y, 'z' => 1];
        $pier = fn (string $m, int $x, int $l = 3, int $y = 0): array => ['kind' => 'pier', 'material' => $m, 'length' => $l, 'depth' => 1, 'x' => $x, 'y' => $y, 'z' => 1];
        $block = fn (int $x, int $y): array => ['kind' => 'block', 'material' => 'stone', 'length' => 1, 'depth' => 1, 'x' => $x, 'y' => $y, 'z' => 1];
        $brace = fn (int $x, int $y): array => ['kind' => 'brace', 'material' => 'wood', 'length' => 1, 'depth' => 1, 'x' => $x, 'y' => $y, 'z' => 1];
        $t = fn (string $en, string $zu): array => ['en' => $en, 'zu' => $zu];

        $levels = [
            1 => [$t('Bridges', 'Amabhuloho'), [
                ['Cross the stream', 'Wela umfudlana', 'The goats need to cross the stream. Build a bridge that holds them.', 'Izimbuzi zidinga ukuwela umfudlana. Yakha ibhuloho elizobathwala.', 6, $stream,
                    [['kind' => 'beam', 'materials' => ['wood', 'steel'], 'lengths' => [1, 2, 3, 4], 'depths' => [1, 2]]],
                    [['key' => 'reach'], ['key' => 'load', 'load' => 10]],
                    [[$t('Lay a beam from one bank to the other.', 'Beka umshayo kusukela osebeni olulodwa kuya kolunye.'), $t('Choose a beam long enough to rest on both banks.', 'Khetha umshayo omude ngokwanele ukuthi uhlale ezinseni zombili.'), ['key' => 'reach']],
                        [$t('Test it with the load.', 'Lihlole ngomthwalo.'), $t('A thin wooden beam bends. Try a deeper beam (2 high) or steel.', 'Umshayo omncane wokhuni uyagoba. Zama umshayo ojulile (ophakeme ngo-2) noma insimbi.'), ['key' => 'load', 'load' => 10]]],
                    [$beam('wood', 2, 2, 4, 2)]],
                ['Beam bridge across the river', 'Ibhuloho lemishayo ngaphesheya komfula', 'Trucks must cross the river. The gap is too long for one beam: plan your supports.', 'Amaloli kufanele awele umfula. Igebe lide kakhulu kumshayo owodwa: hlela izisekelo zakho.', 10, $river,
                    [['kind' => 'pier', 'materials' => ['wood', 'concrete'], 'lengths' => [1, 2, 3, 4]], ['kind' => 'beam', 'materials' => ['wood', 'steel'], 'lengths' => [1, 2, 3, 4], 'depths' => [1]], ['kind' => 'brace', 'materials' => ['wood']]],
                    [['key' => 'reach'], ['key' => 'load', 'load' => 10]],
                    [[$t('Stand piers in the river to hold the deck up.', 'Misa izinsika emfuleni ukuze zibambe indawo yokuhamba.'), $t('A pier must reach from the river bed up to the road.', 'Insika kufanele isuke phansi emfuleni ifike emgwaqweni.'), ['key' => 'placed', 'kind' => 'pier', 'min' => 1]],
                        [$t('Lay beams from bank to pier to bank.', 'Beka imishayo kusukela osebeni kuya enisikeni kuya osebeni.'), $t('Each beam must rest on a support at both ends.', 'Umshayo ngamunye kufanele uhlale esisekelweni emaphethelweni omabili.'), ['key' => 'reach']],
                        [$t('Test it with the load.', 'Lihlole ngomthwalo.'), $t('A span carries less the longer it is. Add a pier, use steel, or add braces under the ends.', 'Isikhala sithwala kancane uma sisede. Engeza insika, sebenzisa insimbi, noma engeza izisekelo ngaphansi kwemiphetho.'), ['key' => 'load', 'load' => 10]]],
                    [$pier('concrete', 5), $pier('concrete', 6), $beam('steel', 2, 3), $beam('steel', 6, 3)]],
                ['Bridge on a budget', 'Ibhuloho ngemali encane', 'The town has only 20 budget units. Build a bridge that still holds the trucks.', 'Idolobha linamayunithi angu-20 kuphela. Yakha ibhuloho elisazothwala amaloli.', 12, $river,
                    [['kind' => 'pier', 'materials' => ['wood', 'concrete'], 'lengths' => [1, 2, 3, 4]], ['kind' => 'beam', 'materials' => ['wood'], 'lengths' => [1, 2, 3, 4], 'depths' => [1]], ['kind' => 'brace', 'materials' => ['wood']]],
                    [['key' => 'reach'], ['key' => 'load', 'load' => 10], ['key' => 'limit', 'budget' => 20]],
                    [[$t('Build a bridge across the river.', 'Yakha ibhuloho ngaphesheya komfula.'), $t('Wood costs least. Concrete piers cost twice as much.', 'Ukhuni lubiza kancane. Izinsika zikakhonkolo zibiza kabili.'), ['key' => 'reach']],
                        [$t('Make it strong enough, within the budget.', 'Liqinise ngokwanele, ngaphakathi kwemali.'), $t('Braces under the ends of a span make it shorter, so a thin beam holds more.', 'Izisekelo ngaphansi kwemiphetho yesikhala ziyasifinyeza, ngakho umshayo omncane uthwala okwengeziwe.'), ['key' => 'load', 'load' => 10]]],
                    [$pier('wood', 5), $pier('wood', 6), $beam('wood', 2, 3), $beam('wood', 6, 3), $brace(3, 2), $brace(4, 2), $brace(7, 2), $brace(8, 2)]],
            ]],
            2 => [$t('Towers', 'Imibhoshongo'), [
                ['Tall tower', 'Umbhoshongo omude', 'Build a lookout tower 6 blocks high that does not fall over.', 'Yakha umbhoshongo wokubuka ophakeme ngamabhulokhi angu-6 ongawi.', 6, $field,
                    [['kind' => 'block', 'materials' => ['stone']], ['kind' => 'beam', 'materials' => ['wood'], 'lengths' => [1, 2, 3, 4], 'depths' => [1]]],
                    [['key' => 'stability', 'height' => 6]],
                    [[$t('Stack blocks up from the ground.', 'Fundela amabhulokhi kusukela phansi.'), $t('Every block needs something under it.', 'Ibhulokhi ngalinye lidinga okuthile ngaphansi kwalo.'), ['key' => 'placed', 'kind' => 'block', 'min' => 3]],
                        [$t('Reach 6 high and test it.', 'Finyelela ekuphakameni okungu-6 bese uyahlola.'), $t('Keep the weight over the base, or it will topple.', 'Gcina isisindo ngaphezu kwesisekelo, kungenjalo uzowa.'), ['key' => 'stability', 'height' => 6]]],
                    array_map(fn (int $y): array => $block(2, $y), range(0, 5))],
                ['Fewest parts', 'Izingxenye ezimbalwa', 'Build a tower 6 high with no more than 3 parts.', 'Yakha umbhoshongo ophakeme ngo-6 ngezingxenye ezingekho ngaphezu kwezi-3.', 8, $field,
                    [['kind' => 'block', 'materials' => ['stone']], ['kind' => 'pier', 'materials' => ['wood'], 'lengths' => [1, 2, 3, 4]]],
                    [['key' => 'stability', 'height' => 6], ['key' => 'limit', 'parts' => 3]],
                    [[$t('Plan a tower with long parts.', 'Hlela umbhoshongo ngezingxenye ezinde.'), $t('A pier can be up to 4 high.', 'Insika ingaphakama kufike ku-4.'), ['key' => 'placed', 'kind' => 'pier', 'min' => 1]],
                        [$t('Reach 6 high with 3 parts or fewer.', 'Finyelela ku-6 ngezingxenye ezi-3 noma ngaphansi.'), $t('Stand one pier on top of another.', 'Misa insika eyodwa phezu kwenye.'), ['key' => 'limit', 'parts' => 3]]],
                    [$pier('wood', 2, 4), $pier('wood', 2, 2, 4)]],
            ]],
        ];

        foreach ($levels as $number => [$name, $challenges]) {
            $level = SkillLevel::query()->firstOrCreate(['skill_id' => $skill->id, 'number' => $number], ['name' => $name]);
            foreach ($challenges as $i => [$en, $zu, $briefEn, $briefZu, $minutes, $scene, $parts, $tests, $steps, $solution]) {
                $result = $engine->run($scene, $solution, $tests, $parts);
                if (! $result['passed']) {
                    throw new RuntimeException("Workbench seed “{$en}”: the reference solution does not pass.");
                }
                $existing = Challenge::query()->where('skill_level_id', $level->id)->where('title->en', $en)->first();
                if ($existing !== null && $existing->source === 'hq') {
                    continue;
                }
                Challenge::query()->updateOrCreate(['skill_level_id' => $level->id, 'title->en' => $en], [
                    'skill_level_id' => $level->id, 'position' => $i + 1, 'title' => $t($en, $zu), 'brief' => $t($briefEn, $briefZu), 'scene' => $scene, 'parts' => $parts, 'tests' => $tests,
                    'steps' => array_map(fn (array $s): array => ['text' => $s[0], 'hint' => $s[1], 'check' => $s[2]], $steps), 'start' => [], 'solution' => $solution, 'minutes' => $minutes, 'status' => 'published',
                ]);
            }
        }
    }
}
