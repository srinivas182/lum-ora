<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Workbench\LabEngine;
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
    public function run(WorkbenchEngine $engine, LabEngine $labs): void
    {
        $this->labs($labs);
        $this->makes();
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

    /**
     * Sprint 10A: Science & Nature with five launch labs. Each reference
     * solution (fair trials and the right answer) must pass the lab engine.
     */
    private function labs(LabEngine $engine): void
    {
        $t = fn (string $en, string $zu): array => ['en' => $en, 'zu' => $zu];
        $skill = Skill::query()->firstOrCreate(['key' => 'science'], [
            'name' => $t('Science & Nature', 'Isayensi Nemvelo'),
            'description' => $t('Run experiments, measure and explain what you see.', 'Yenza izivivinyo, ukale futhi uchaze okubonayo.'),
            'icon' => '🔬', 'colour' => '#3FA36B', 'areas' => ['nature' => 1.0, 'thinking' => 0.6], 'age_from' => 8, 'age_to' => 18, 'status' => 'published', 'sort' => 2,
        ]);
        $var = fn (string $key, int|float $min, int|float $max, int|float $step, string $unit, int|float $start): array => compact('key', 'min', 'max', 'step', 'unit', 'start');
        $trial = fn (array $inputs): array => ['inputs' => $inputs];
        $steps = fn (array $first, array $second, array $third): array => [
            ['text' => $first[0], 'hint' => $first[1], 'check' => ['key' => 'trials', 'min' => 1]],
            ['text' => $second[0], 'hint' => $second[1], 'check' => ['key' => 'trials', 'min' => 3]],
            ['text' => $third[0], 'hint' => $third[1], 'check' => null],
        ];
        $fair = $t('Change one thing at a time, so you know what made the difference.', 'Shintsha into eyodwa ngesikhathi, ukuze wazi ukuthi yini eyenze umehluko.');
        $levels = [
            1 => [$t('Experiments', 'Izivivinyo'), [
                ['What makes a swing slower?', 'Yini eyenza ijika lihambe kancane?', 'Test a pendulum. Change the string length or the weight and time one swing.', 'Hlola i-pendulum. Shintsha ubude bentambo noma isisindo bese ubala isikhathi sokujika okukodwa.',
                    ['model' => 'pendulum', 'variables' => [$var('length', 10, 200, 10, 'cm', 50), $var('mass', 50, 500, 50, 'g', 100)]], 3,
                    [$t('Which change makes the pendulum swing more slowly?', 'Yiluphi ushintsho olwenza i-pendulum ijike kancane?'), [$t('A longer string', 'Intambo ende'), $t('A heavier weight', 'Isisindo esisindayo'), $t('Neither changes it', 'Akukho okuyishintshayo')], 0],
                    $steps([$t('Run your first swing.', 'Qala ukujikisa kokuqala.'), $t('Move a slider, then press Run.', 'Hambisa isilayida, bese ucindezela u-Run.')], [$t('Run at least 3 fair tests.', 'Yenza okungenani izivivinyo ezi-3 ezinobulungiswa.'), $fair], [$t('Answer the question from your results.', 'Phendula umbuzo usebenzisa imiphumela yakho.'), $t('Compare two rows where only one thing changed.', 'Qhathanisa imigqa emibili lapho kushintshe khona into eyodwa kuphela.')]),
                    [$trial(['length' => 50, 'mass' => 100]), $trial(['length' => 150, 'mass' => 100]), $trial(['length' => 150, 'mass' => 400])], 0],
                ['Help the bean plant grow', 'Siza isitshalo sikabhontshisi sikhule', 'Grow a bean plant for 10 days. Change its light and water and measure how much it grows.', 'Tshala ubhontshisi izinsuku eziyi-10. Shintsha ukukhanya namanzi bese ukala ukuthi ukhula kangakanani.',
                    ['model' => 'plant', 'variables' => [$var('light', 0, 16, 2, 'h', 8), $var('water', 0, 200, 25, 'ml', 50)]], 4,
                    [$t('How much water grows the tallest plant?', 'Mangakanani amanzi akhulisa isitshalo eside kakhulu?'), [$t('Very little', 'Amancane kakhulu'), $t('A medium amount', 'Ngokulinganayo'), $t('As much as possible', 'Amaningi ngangokunokwenzeka')], 1],
                    $steps([$t('Grow your first plant.', 'Khulisa isitshalo sakho sokuqala.'), $t('Pick light and water, then press Run.', 'Khetha ukukhanya namanzi, bese ucindezela u-Run.')], [$t('Keep the light the same and try different amounts of water.', 'Gcina ukukhanya kufana bese uzama amanzi ahlukene.'), $fair], [$t('Answer the question from your results.', 'Phendula umbuzo usebenzisa imiphumela yakho.'), $t('Look for the water amount with the biggest growth.', 'Bheka inani lamanzi elinokukhula okukhulu kakhulu.')]),
                    [$trial(['light' => 8, 'water' => 25]), $trial(['light' => 8, 'water' => 100]), $trial(['light' => 8, 'water' => 175]), $trial(['light' => 8, 'water' => 200])], 1],
                ['Sugar race', 'Umjaho kashukela', 'Find the fastest way to dissolve a spoon of sugar.', 'Thola indlela esheshayo yokuncibilikisa isipuni sikashukela.',
                    ['model' => 'dissolve', 'variables' => [$var('temperature', 10, 90, 10, '°C', 20), $var('stirs', 0, 60, 10, '/min', 0)]], 3,
                    [$t('Which dissolves sugar fastest?', 'Yini encibilikisa ushukela ngokushesha?'), [$t('Cold water, no stirring', 'Amanzi abandayo, ungavuseli'), $t('Hot water and stirring', 'Amanzi ashisayo nokuvuselela'), $t('Cold water and stirring', 'Amanzi abandayo nokuvuselela')], 1],
                    $steps([$t('Time your first spoon of sugar.', 'Bala isikhathi sesipuni sokuqala sikashukela.'), $t('Choose a temperature and stirring, then press Run.', 'Khetha ukushisa nokuvuselela, bese ucindezela u-Run.')], [$t('Run 3 fair tests.', 'Yenza izivivinyo ezi-3 ezinobulungiswa.'), $fair], [$t('Answer the question from your results.', 'Phendula umbuzo usebenzisa imiphumela yakho.'), $t('A shorter time means faster.', 'Isikhathi esifushane sisho ukushesha.')]),
                    [$trial(['temperature' => 20, 'stirs' => 0]), $trial(['temperature' => 80, 'stirs' => 0]), $trial(['temperature' => 80, 'stirs' => 40])], 1],
            ]],
            2 => [$t('Measure it', 'Kukale'), [
                ['Shadow detective', 'Umseshi wesithunzi', 'Measure a stick’s shadow as the sun moves across the sky.', 'Kala isithunzi sentonga njengoba ilanga lihamba esibhakabhakeni.',
                    ['model' => 'shadow', 'variables' => [$var('height', 20, 200, 20, 'cm', 100), $var('angle', 10, 80, 10, '°', 40)]], 3,
                    [$t('When is a shadow longest?', 'Sinini isithunzi side kakhulu?'), [$t('When the sun is low in the sky', 'Uma ilanga liphansi esibhakabhakeni'), $t('When the sun is high in the sky', 'Uma ilanga liphezulu esibhakabhakeni'), $t('Shadows never change', 'Izithunzi azishintshi')], 0],
                    $steps([$t('Measure your first shadow.', 'Kala isithunzi sakho sokuqala.'), $t('Set the stick and the sun, then press Run.', 'Setha intonga nelanga, bese ucindezela u-Run.')], [$t('Keep the stick the same and move the sun.', 'Gcina intonga ifana bese uhambisa ilanga.'), $fair], [$t('Answer the question from your results.', 'Phendula umbuzo usebenzisa imiphumela yakho.'), $t('A low sun has a small angle.', 'Ilanga eliphansi linekhona elincane.')]),
                    [$trial(['height' => 100, 'angle' => 20]), $trial(['height' => 100, 'angle' => 50]), $trial(['height' => 100, 'angle' => 80])], 0],
                ['Sink or float', 'Iyacwila noma iyantanta', 'Find out why some things float and others sink.', 'Thola ukuthi kungani ezinye izinto zintanta kanti ezinye ziyacwila.',
                    ['model' => 'float', 'variables' => [$var('mass', 20, 400, 20, 'g', 100), $var('volume', 20, 400, 20, 'cm³', 200)]], 4,
                    [$t('What makes something float?', 'Yini eyenza into intante?'), [$t('Being light', 'Ukuba lula'), $t('Being big', 'Ukuba kukhulu'), $t('Little mass for its size (density under 1 g/cm³)', 'Isisindo esincane ngokwesayizi yayo (ukuminyana okungaphansi kuka-1 g/cm³)')], 2],
                    $steps([$t('Test your first object.', 'Hlola into yakho yokuqala.'), $t('Set the mass and size, then press Run.', 'Setha isisindo nesayizi, bese ucindezela u-Run.')], [$t('Find a light object that sinks and a heavy one that floats.', 'Thola into elula ecwilayo nenzima entantayo.'), $t('Try a small, heavy object, then a big, light one.', 'Zama into encane esindayo, bese kuba enkulu elula.')], [$t('Answer the question from your results.', 'Phendula umbuzo usebenzisa imiphumela yakho.'), $t('Look at the density column.', 'Bheka ikholomu yokuminyana.')]),
                    [$trial(['mass' => 40, 'volume' => 20]), $trial(['mass' => 300, 'volume' => 400]), $trial(['mass' => 100, 'volume' => 200]), $trial(['mass' => 100, 'volume' => 60])], 2],
            ]],
        ];

        foreach ($levels as $number => [$name, $labs]) {
            $level = SkillLevel::query()->firstOrCreate(['skill_id' => $skill->id, 'number' => $number], ['name' => $name]);
            foreach ($labs as $i => [$en, $zu, $briefEn, $briefZu, $scene, $min, [$question, $options, $correct], $labSteps, $trials, $answer]) {
                $tests = [['key' => 'trials', 'min' => $min, 'one_change' => $min === 3], ['key' => 'answer', 'question' => $question, 'options' => $options, 'correct' => $correct]];
                $solution = ['trials' => $trials, 'answer' => $answer];
                if (! $engine->check($scene, $solution, $tests)['passed']) {
                    throw new RuntimeException("Lab seed “{$en}”: the reference solution does not pass.");
                }
                $existing = Challenge::query()->where('skill_level_id', $level->id)->where('title->en', $en)->first();
                if ($existing !== null && $existing->source === 'hq') {
                    continue;
                }
                Challenge::query()->updateOrCreate(['skill_level_id' => $level->id, 'title->en' => $en], [
                    'skill_level_id' => $level->id, 'engine' => 'lab', 'position' => $i + 1, 'title' => $t($en, $zu), 'brief' => $t($briefEn, $briefZu), 'scene' => $scene, 'parts' => [], 'tests' => $tests,
                    'steps' => $labSteps, 'start' => [], 'solution' => $solution, 'minutes' => 8, 'status' => 'published',
                ]);
            }
        }
    }

    /** Sprint 10B: Creative Making with five Make & show challenges (no reference solution: the learner's own evidence is checked). */
    private function makes(): void
    {
        $t = fn (string $en, string $zu): array => ['en' => $en, 'zu' => $zu];
        $skill = Skill::query()->firstOrCreate(['key' => 'creative'], [
            'name' => $t('Creative Making', 'Ukwakha Ngobuciko'),
            'description' => $t('Make real things at home and show what you made.', 'Yenza izinto zangempela ekhaya bese ubonisa okwenzile.'),
            'icon' => '🎨', 'colour' => '#E86A92', 'areas' => ['creating' => 1.0, 'making' => 0.6], 'age_from' => 8, 'age_to' => 18, 'status' => 'published', 'sort' => 3,
        ]);
        $photoStep = [$t('Take a clear photo of what you made.', 'Thatha isithombe esicacile sento oyenzile.'), $t('Show only your make: no faces, names or school badges.', 'Bonisa into oyenzile kuphela: ungabonisi ubuso, amagama noma izimpawu zesikole.')];
        $reflectStep = [$t('Say what you made and what you would change next time.', 'Chaza ukuthi wenzeni nokuthi yini ongayishintsha ngokuzayo.'), $t('A few sentences is perfect. What was hard? What worked?', 'Imisho embalwa yanele. Yini ebinzima? Yini esebenzile?')];
        $levels = [
            1 => [$t('Make it', 'Kwenze'), [
                ['Paper bridge', 'Ibhuloho lephepha', 'Fold one sheet of paper into a bridge between two books. How many coins can it hold?', 'Goqa iphepha elilodwa libe yibhuloho phakathi kwezincwadi ezimbili. Lingathwala izinhlamvu zemali ezingaki?',
                    [$t('One sheet of paper', 'Iphepha elilodwa'), $t('Two books', 'Izincwadi ezimbili'), $t('A few coins', 'Izinhlamvu zemali ezimbalwa')], $t('No sharp tools needed.', 'Azidingeki amathuluzi abukhali.'), ['photo'],
                    [$t('Fold your paper: try pleats, a tube or a U shape.', 'Goqa iphepha lakho: zama ukugoqa kabili, ishubhu noma isimo esingu-U.'), $t('Folds make paper stiffer, just like the deep beam in the Workbench.', 'Ukugoqa kwenza iphepha liqine, njengomshayo ojulile e-Workbench.')]],
                ['Recycled robot', 'Irobhothi lezinto ezisetshenzisiwe', 'Build a robot sculpture from boxes, bottle tops and other things you would throw away.', 'Yakha umfanekiso werobhothi ngamabhokisi, iziqongo zamabhodlela nezinye izinto obungazilahla.',
                    [$t('Empty boxes', 'Amabhokisi angenalutho'), $t('Bottle tops', 'Iziqongo zamabhodlela'), $t('Glue or tape', 'Iglue noma itheyiphu')], $t('Ask an adult before you use scissors.', 'Cela umuntu omdala ngaphambi kokusebenzisa isikele.'), ['photo'],
                    [$t('Plan your robot: what is it for?', 'Hlela irobhothi lakho: lenzelweni?'), $t('A robot that sorts rubbish? Waters plants? You decide.', 'Irobhothi elihlunga udoti? Elinisela izitshalo? Nguwe onquma.')]],
                ['Clean-up poster', 'Iphosta yokuhlanza', 'Design a poster that invites your street to a clean-up day.', 'Klama iphosta emema umgwaqo wakho osukwini lokuhlanza.',
                    [$t('Paper', 'Iphepha'), $t('Pens, pencils or crayons', 'Amapeni, amapensela noma amakhrayoni')], $t('Leave out real names, addresses and phone numbers.', 'Ungafaki amagama angempela, amakheli nezinombolo zocingo.'), ['photo'],
                    [$t('Choose a big, clear message.', 'Khetha umlayezo omkhulu, ocacile.'), $t('Few words, big letters and one strong picture work best.', 'Amagama ambalwa, izinhlamvu ezinkulu nesithombe esisodwa esinamandla kusebenza kahle.')]],
            ]],
            2 => [$t('Show it', 'Kubonise'), [
                ['Musical shaker', 'Isinkenqe somculo', 'Make a shaker and share a photo of it, or a short voice note of how it sounds.', 'Yenza isinkenqe bese wabelana ngesithombe saso, noma ngenothi lezwi elifushane lomsindo waso.',
                    [$t('An empty bottle or tin with a lid', 'Ibhodlela elingenalutho noma ithini elinesivalo'), $t('Dry beans, rice or small stones', 'Ubhontshisi owomile, irayisi noma amatshe amancane')], $t('Close the lid tightly so nothing spills.', 'Vala isivalo siqine ukuze kungachitheki lutho.'), ['photo', 'voice'],
                    [$t('Try different fillings: which sounds best?', 'Zama okokugcwalisa okuhlukene: yikuphi okuzwakala kangcono?'), $t('Big beans sound deeper than rice.', 'Ubhontshisi omkhulu uzwakala ujulile kunerayisi.')]],
                ['Stop-motion story', 'Indaba ye-stop-motion', 'Make a 30-second stop-motion story with toys or clay: move them a little, take a photo, repeat.', 'Yenza indaba ye-stop-motion yemizuzwana engama-30 ngamathoyizi noma ngobumba: wahambise kancane, uthathe isithombe, uphinde.',
                    [$t('Toys, clay or paper cut-outs', 'Amathoyizi, ubumba noma amaphepha asikiwe'), $t('A phone that takes video', 'Ifoni ethatha ividiyo')], $t('Keep people’s faces out of the video.', 'Gcina ubuso babantu bungabonakali kuvidiyo.'), ['video', 'photo'],
                    [$t('Plan three scenes: a start, a problem and an ending.', 'Hlela izigcawu ezintathu: ukuqala, inkinga nokuphela.'), $t('Small moves between frames look smoother.', 'Ukunyakaza okuncane phakathi kwezithombe kubukeka kushelela.')]],
            ]],
        ];
        foreach ($levels as $number => [$name, $makes]) {
            $level = SkillLevel::query()->firstOrCreate(['skill_id' => $skill->id, 'number' => $number], ['name' => $name]);
            foreach ($makes as $i => [$en, $zu, $briefEn, $briefZu, $materials, $safety, $kinds, $plan]) {
                $existing = Challenge::query()->where('skill_level_id', $level->id)->where('title->en', $en)->first();
                if ($existing !== null && $existing->source === 'hq') {
                    continue;
                }
                Challenge::query()->updateOrCreate(['skill_level_id' => $level->id, 'title->en' => $en], [
                    'skill_level_id' => $level->id, 'engine' => 'make', 'position' => $i + 1, 'title' => $t($en, $zu), 'brief' => $t($briefEn, $briefZu),
                    'scene' => ['make' => $t($briefEn, $briefZu), 'materials' => $materials, 'safety' => $safety, 'evidence' => ['kinds' => $kinds]], 'parts' => [],
                    'tests' => [['key' => 'evidence', 'min' => 1], ['key' => 'reflection', 'min_words' => 8]],
                    'steps' => [['text' => $plan[0], 'hint' => $plan[1], 'check' => null], ['text' => $photoStep[0], 'hint' => $photoStep[1], 'check' => ['key' => 'evidence', 'min' => 1]], ['text' => $reflectStep[0], 'hint' => $reflectStep[1], 'check' => ['key' => 'reflection', 'min_words' => 8]]],
                    'start' => [], 'solution' => null, 'minutes' => 30, 'status' => 'published',
                ]);
            }
        }
    }
}
