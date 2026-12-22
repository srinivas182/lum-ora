<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Workbench\Code\CodeEngine;
use App\Models\Challenge;
use App\Models\Skill;
use App\Models\SkillLevel;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Sprint 19A: the Coding & Tech skill, 3 levels of 3 code-lab challenges.
 * Every reference solution must pass the code engine or seeding stops.
 * Challenges HQ has edited (source = hq) are left alone.
 */
final class CodingSkillSeeder extends Seeder
{
    public function run(): void
    {
        $engine = new CodeEngine;
        $t = fn (string $en, string $zu): array => ['en' => $en, 'zu' => $zu];
        $skill = Skill::query()->firstOrCreate(['key' => 'coding'], [
            'name' => $t('Coding & Tech', 'Ukubhala Ikhodi Nobuchwepheshe'),
            'description' => $t('Write real code: guide a robot, then build small programs.', 'Bhala ikhodi yangempela: qondisa irobhothi, bese wakha izinhlelo ezincane.'),
            'icon' => '💻', 'colour' => '#3B82F6', 'areas' => ['thinking' => 1.0, 'making' => 0.6], 'age_from' => 8, 'age_to' => 18, 'status' => 'published', 'sort' => 4,
        ]);
        $line = fn (int $w): array => ['width' => $w, 'height' => 1, 'start' => ['x' => 0, 'y' => 0, 'dir' => 'E'], 'goal' => ['x' => $w - 1, 'y' => 0]];
        $robot = fn (array ...$worlds): array => ['kind' => 'robot', 'worlds' => $worlds];
        $output = ['kind' => 'output'];
        $step = fn (string $en, string $zu, string $hEn, string $hZu, ?array $check = null): array => ['text' => $t($en, $zu), 'hint' => $t($hEn, $hZu), 'check' => $check];

        $levels = [
            1 => [$t('Robot paths', 'Izindlela zerobhothi'), [
                ['First steps', 'Izinyathelo zokuqala', 'Get the robot to the star. Each move() takes one step forward.', 'Yisa irobhothi enkanyezini. I-move() ngayinye ithatha isinyathelo esisodwa phambili.', 8,
                    $robot($line(6)), [['key' => 'goal']], "move()\nmove()\nmove()\nmove()\nmove()",
                    [$step('Type move() and press Run.', 'Bhala move() bese ucindezela u-Run.', 'Each move() is one square.', 'I-move() ngayinye iyisikwele esisodwa.'), $step('Keep going until the robot reaches the star.', 'Qhubeka kuze kube yilapho irobhothi lifika enkanyezini.', 'Count the squares to the star: 5.', 'Bala izikwele eziya enkanyezini: 5.', ['key' => 'goal'])]],
                ['Round the corner', 'Jikela ekhoneni', 'The star is round a corner. Use turn_right() to face the right way.', 'Inkanyezi isekhoneni. Sebenzisa i-turn_right() ukuze ubheke ngendlela efanele.', 10,
                    $robot(['width' => 4, 'height' => 4, 'start' => ['x' => 0, 'y' => 0, 'dir' => 'E'], 'goal' => ['x' => 3, 'y' => 3]]), [['key' => 'goal']],
                    "move()\nmove()\nmove()\nturn_right()\nmove()\nmove()\nmove()",
                    [$step('Move to the end of the top row.', 'Hamba uye ekugcineni komugqa ophezulu.', 'Three moves.', 'Ukuhamba kathathu.'), $step('Turn right, then move down to the star.', 'Jika kwesokudla, bese wehla uye enkanyezini.', 'The robot turns where it stands.', 'Irobhothi lijika lapho limi khona.', ['key' => 'goal'])]],
                ['Loop it', 'Kwenze kuphindaphindeke', 'Reach the star in 3 lines or fewer. A loop repeats lines for you.', 'Fika enkanyezini ngemigqa emi-3 noma ngaphansi. I-loop ikuphindela imigqa.', 10,
                    $robot($line(8)), [['key' => 'goal'], ['key' => 'uses', 'what' => 'loop'], ['key' => 'max_lines', 'lines' => 3]], "repeat (7) {\n  move()\n}",
                    [$step('Write repeat (7) { … } and put move() inside.', 'Bhala repeat (7) { … } bese ufaka move() ngaphakathi.', 'Lines inside the { } run 7 times.', 'Imigqa engaphakathi kwe-{ } isebenza izikhathi ezi-7.', ['key' => 'uses', 'what' => 'loop']), $step('Run it and check it reaches the star.', 'Yiqhube bese uhlola ukuthi ifika enkanyezini.', 'How many squares to the star?', 'Zingaki izikwele eziya enkanyezini?', ['key' => 'goal'])]],
            ]],
            2 => [$t('Loops and conditions', 'Ama-loop nezimo'), [
                ['Paint the path', 'Pende indlela', 'Paint every square of the path yellow with paint(), using a loop.', 'Pende isikwele ngasinye sendlela ngombala ophuzi nge-paint(), usebenzisa i-loop.', 10,
                    $robot($line(5)), [['key' => 'painted', 'cells' => [[0, 0], [1, 0], [2, 0], [3, 0], [4, 0]]], ['key' => 'uses', 'what' => 'loop']], "repeat (4) {\n  paint()\n  move()\n}\npaint()",
                    [$step('Paint, then move, inside a loop.', 'Pende, bese uhamba, ngaphakathi kwe-loop.', 'paint() colours the square the robot is on.', 'I-paint() ipenda isikwele irobhothi elikuso.', ['key' => 'uses', 'what' => 'loop']), $step('Don’t forget the last square.', 'Ungakhohlwa isikwele sokugcina.', 'After the loop, paint once more.', 'Ngemva kwe-loop, pende futhi kanye.', ['key' => 'painted', 'cells' => [[0, 0], [1, 0], [2, 0], [3, 0], [4, 0]]])]],
                ['Find the wall', 'Thola udonga', 'One program, two worlds: walk until a wall is ahead. A fixed number of moves won’t work in both.', 'Uhlelo olulodwa, imihlaba emibili: hamba kuze kube nodonga phambili. Inani elingaguquki lokuhamba ngeke lisebenze kuyo yomibili.', 12,
                    $robot(['width' => 6, 'height' => 3, 'walls' => [[3, 1]], 'start' => ['x' => 0, 'y' => 1, 'dir' => 'E'], 'goal' => ['x' => 2, 'y' => 1]], ['width' => 6, 'height' => 3, 'walls' => [[5, 1]], 'start' => ['x' => 0, 'y' => 1, 'dir' => 'E'], 'goal' => ['x' => 4, 'y' => 1]]),
                    [['key' => 'goal'], ['key' => 'uses', 'what' => 'loop']], "while (not wall_ahead()) {\n  move()\n}",
                    [$step('Use while (not wall_ahead()) { … }.', 'Sebenzisa while (not wall_ahead()) { … }.', 'while keeps going as long as the test is true.', 'I-while iqhubeka inqobo nje uma uvivinyo luyiqiniso.', ['key' => 'uses', 'what' => 'loop']), $step('Run it: it must work in both worlds.', 'Yiqhube: kumele isebenze kuyo yomibili imihlaba.', 'The robot stops in front of the wall.', 'Irobhothi lima phambi kodonga.', ['key' => 'goal'])]],
                ['Square dance', 'Umdanso wesikwele', 'Paint the edge of the square and end where you started, in 7 lines or fewer.', 'Pende umphetho wesikwele bese uphelela lapho uqale khona, ngemigqa eyi-7 noma ngaphansi.', 15,
                    $robot(['width' => 4, 'height' => 4, 'start' => ['x' => 0, 'y' => 0, 'dir' => 'E'], 'goal' => ['x' => 0, 'y' => 0]]),
                    [['key' => 'painted', 'cells' => [[0, 0], [1, 0], [2, 0], [3, 0], [3, 1], [3, 2], [3, 3], [2, 3], [1, 3], [0, 3], [0, 2], [0, 1]]], ['key' => 'goal'], ['key' => 'uses', 'what' => 'loop'], ['key' => 'max_lines', 'lines' => 7]],
                    "repeat (4) {\n  repeat (3) {\n    paint()\n    move()\n  }\n  turn_right()\n}",
                    [$step('One side is: paint and move, 3 times.', 'Uhlangothi olulodwa: pende uhambe, kathathu.', 'Put that loop inside another loop.', 'Faka leyo loop ngaphakathi kwenye loop.', ['key' => 'uses', 'what' => 'loop']), $step('Turn after each side, 4 sides in all.', 'Jika ngemva kohlangothi ngalunye, izinhlangothi ezi-4 sezizonke.', 'A loop inside a loop is called nesting.', 'I-loop ngaphakathi kwenye ibizwa ngokuthi i-nesting.', ['key' => 'max_lines', 'lines' => 7])]],
            ]],
            3 => [$t('Variables and programs', 'Okuguquguqukayo nezinhlelo'), [
                ['Times table', 'Ithebula lokuphindaphinda', 'Show the 7 times table from 1 to 5, like “7 x 1 = 7”.', 'Bonisa ithebula lika-7 kusukela ku-1 kuya ku-5, njengo-“7 x 1 = 7”.', 12,
                    $output, [['key' => 'output', 'lines' => ['7 x 1 = 7', '7 x 2 = 14', '7 x 3 = 21', '7 x 4 = 28', '7 x 5 = 35']], ['key' => 'uses', 'what' => 'loop'], ['key' => 'uses', 'what' => 'variable']],
                    "let i = 1\nwhile (i <= 5) {\n  say(\"7 x \" + i + \" = \" + 7 * i)\n  i += 1\n}",
                    [$step('Make a counter: let i = 1', 'Yenza isibali: let i = 1', 'A variable is a named box for a value.', 'Okuguquguqukayo kuyibhokisi elinegama lenani.', ['key' => 'uses', 'what' => 'variable']), $step('Loop while i <= 5, say the line, then add 1 to i.', 'Phinda nxa i <= 5, sho umugqa, bese wengeza u-1 ku-i.', 'Join text and numbers with +.', 'Hlanganisa umbhalo nezinombolo nge-+.', ['key' => 'output', 'lines' => ['7 x 1 = 7', '7 x 2 = 14', '7 x 3 = 21', '7 x 4 = 28', '7 x 5 = 35']])]],
                ['Even or odd', 'Inombolo elinganayo noma engalingani', 'For the numbers 1 to 6, say whether each is even or odd, like “1 odd”.', 'Ezinombolweni kusukela ku-1 kuya ku-6, sho ukuthi ngayinye ilingana noma ayilingani, njengo-“1 odd”.', 12,
                    $output, [['key' => 'output', 'lines' => ['1 odd', '2 even', '3 odd', '4 even', '5 odd', '6 even']], ['key' => 'uses', 'what' => 'if'], ['key' => 'uses', 'what' => 'loop']],
                    "let n = 1\nwhile (n <= 6) {\n  if (n % 2 == 0) {\n    say(n, \"even\")\n  } else {\n    say(n, \"odd\")\n  }\n  n += 1\n}",
                    [$step('n % 2 gives the remainder after dividing by 2.', 'n % 2 inika insalela ngemva kokuhlukanisa ngo-2.', 'Even numbers leave 0.', 'Izinombolo ezilinganayo zishiya u-0.', ['key' => 'uses', 'what' => 'if']), $step('Use if … else inside a loop from 1 to 6.', 'Sebenzisa if … else ngaphakathi kwe-loop kusukela ku-1 kuya ku-6.', 'say(n, "even") puts a space between them.', 'say(n, "even") ifaka isikhala phakathi kwazo.', ['key' => 'output', 'lines' => ['1 odd', '2 even', '3 odd', '4 even', '5 odd', '6 even']])]],
                ['Savings plan', 'Uhlelo lokonga', 'Write a function total(weeks) that works out savings of R50 a week, then say total(4) and total(10).', 'Bhala umsebenzi total(weeks) obala ukonga u-R50 ngesonto, bese usho total(4) kanye ne-total(10).', 15,
                    $output, [['key' => 'output', 'lines' => ['R200', 'R500']], ['key' => 'uses', 'what' => 'function']],
                    "function total(weeks) {\n  return weeks * 50\n}\nsay(\"R\" + total(4))\nsay(\"R\" + total(10))",
                    [$step('Write function total(weeks) { return … }', 'Bhala function total(weeks) { return … }', 'A function is a recipe you can use again.', 'Umsebenzi uyiresiphi ongayisebenzisa futhi.', ['key' => 'uses', 'what' => 'function']), $step('Say "R" + total(4) and "R" + total(10).', 'Sho "R" + total(4) kanye ne-"R" + total(10).', '4 weeks × R50 = R200.', 'Amasonto ama-4 × R50 = R200.', ['key' => 'output', 'lines' => ['R200', 'R500']])]],
            ]],
        ];

        foreach ($levels as $number => [$name, $challenges]) {
            $level = SkillLevel::query()->firstOrCreate(['skill_id' => $skill->id, 'number' => $number], ['name' => $name]);
            foreach ($challenges as $i => [$en, $zu, $briefEn, $briefZu, $minutes, $scene, $tests, $solution, $steps]) {
                if (! $engine->check($scene, $solution, $tests)['passed']) {
                    throw new RuntimeException("Coding seed “{$en}”: the reference solution does not pass.");
                }
                $existing = Challenge::query()->where('skill_level_id', $level->id)->where('title->en', $en)->first();
                if ($existing !== null && $existing->source === 'hq') {
                    continue;
                }
                Challenge::query()->updateOrCreate(['skill_level_id' => $level->id, 'title->en' => $en], [
                    'skill_level_id' => $level->id, 'position' => $i + 1, 'title' => $t($en, $zu), 'brief' => $t($briefEn, $briefZu), 'scene' => $scene, 'parts' => [], 'tests' => $tests,
                    'steps' => $steps, 'start' => ['code' => ''], 'solution' => ['code' => $solution], 'minutes' => $minutes, 'status' => 'published', 'engine' => 'code',
                ]);
            }
        }
    }
}
