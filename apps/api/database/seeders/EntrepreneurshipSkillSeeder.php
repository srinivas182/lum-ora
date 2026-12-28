<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Workbench\VentureEngine;
use App\Models\Challenge;
use App\Models\Skill;
use App\Models\SkillLevel;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Sprint 23A: the Entrepreneurship skill (S23-6), 3 levels of 3 venture
 * challenges. Every reference plan must pass the venture engine or seeding
 * stops. Challenges HQ has edited (source = hq) are left alone.
 */
final class EntrepreneurshipSkillSeeder extends Seeder
{
    public function run(): void
    {
        $engine = new VentureEngine;
        $t = fn (string $en, string $zu): array => ['en' => $en, 'zu' => $zu];
        $skill = Skill::query()->firstOrCreate(['key' => 'entrepreneurship'], [
            'name' => $t('Entrepreneurship', 'Ubusomabhizinisi'),
            'description' => $t('Spot a problem, find your customers, set a price and pitch your idea.', 'Bona inkinga, thola amakhasimende akho, beka intengo bese wethula umqondo wakho.'),
            'icon' => '💡', 'colour' => '#F59E0B', 'areas' => ['leading' => 1.0, 'thinking' => 0.6, 'people' => 0.6], 'age_from' => 8, 'age_to' => 18, 'status' => 'published', 'sort' => 6,
        ]);
        $step = fn (string $en, string $zu, string $hEn, string $hZu, ?array $check = null): array => ['text' => $t($en, $zu), 'hint' => $t($hEn, $hZu), 'check' => $check];
        $idea = ['name' => 'Vetkoek Van', 'problem' => 'Many learners come to school without breakfast', 'solution' => 'Sell warm vetkoek at the school gate before 7:30'];
        $who = ['who' => 'Learners and teachers at my school', 'where' => 'At the gate in the morning', 'notes' => [
            ['person' => 'A Grade 6 learner', 'said' => 'I would buy one if it costs less than R10'],
            ['person' => 'My aunt', 'said' => 'Parents like food that is fresh and filling'],
            ['person' => 'The caretaker', 'said' => 'Teachers want something with mince inside'],
        ]];
        $price = ['cost' => 4, 'price' => 7, 'fixed' => 50, 'units' => 60];
        $pitch = 'Hungry before school? Vetkoek Van sells warm vetkoek at the gate every morning, for only seven rand. Learners told us they want something cheap and filling, and teachers asked for mince, so we have both. Each vetkoek costs four rand to make, so we make a profit and can grow. Come early, they go fast!';
        $plan = fn (array $over = []): array => array_replace(VentureEngine::blank(), $over);
        $sections = fn (string ...$s): array => ['sections' => $s];

        $levels = [
            1 => [$t('Ideas and customers', 'Imiqondo namakhasimende'), [
                ['Spot a problem', 'Bona inkinga', 'Think of a problem people near you have. Give your business a name and say how it solves the problem.', 'Cabanga ngenkinga abantu abaseduze nawe abanayo. Nikeza ibhizinisi lakho igama bese usho ukuthi lixazulula kanjani inkinga.', 8,
                    $sections('idea'), [['key' => 'idea']], $plan(['idea' => $idea]),
                    [$step('Write the problem: who has it, and when?', 'Bhala inkinga: ubani onayo, futhi nini?', 'Look around: at school, at home, on the street.', 'Bheka nxazonke: esikoleni, ekhaya, emgwaqweni.'), $step('Write your solution and a short name.', 'Bhala isixazululo sakho negama elifushane.', 'A good name says what you do.', 'Igama elihle lisho ukuthi wenzani.', ['key' => 'idea'])]],
                ['Who is it for?', 'Ingeyabani?', 'Every business needs customers. Say exactly who will buy from you and where you will find them.', 'Wonke amabhizinisi adinga amakhasimende. Sho kahle ukuthi ubani ozothenga kuwe nokuthi uzowathola kuphi.', 8,
                    $sections('idea', 'customer'), [['key' => 'idea'], ['key' => 'customer']], $plan(['idea' => $idea, 'customer' => ['who' => $who['who'], 'where' => $who['where'], 'notes' => []]]),
                    [$step('Describe your customer: age, place, what they need.', 'Chaza ikhasimende lakho: iminyaka, indawo, abakudingayo.', '“Everyone” is too wide. Be specific.', '“Wonke umuntu” kubanzi kakhulu. Cacisa.', ['key' => 'customer']), $step('Say where you will meet them.', 'Sho ukuthi uzohlangana nabo kuphi.', 'Where are they at the time they need you?', 'Bakuphi ngesikhathi abakudinga ngaso?')]],
                ['Talk to customers', 'Khuluma namakhasimende', 'Ask three people what they think of your idea. Write down what each one said (no surnames, phone numbers or addresses).', 'Buza abantu abathathu ukuthi bacabangani ngomqondo wakho. Bhala lokho okushiwo ngamunye (ngaphandle kwezibongo, izinombolo zocingo noma amakheli).', 12,
                    $sections('idea', 'customer'), [['key' => 'customer', 'notes' => 3]], $plan(['idea' => $idea, 'customer' => $who]),
                    [$step('Ask: would you buy this? What would make it better?', 'Buza: ungakuthenga lokhu? Yini engakwenza kube ngcono?', 'Listen more than you talk.', 'Lalela kakhulu kunokukhuluma.'), $step('Write one note for each person.', 'Bhala inothi elilodwa lomuntu ngamunye.', '“My aunt” or a first name is enough.', '“Umalume wami” noma igama lokuqala kwanele.', ['key' => 'customer', 'notes' => 3])]],
            ]],
            2 => [$t('Money', 'Imali'), [
                ['Cost it out', 'Bala izindleko', 'Work out what it costs to make one item, then choose a selling price that makes a profit.', 'Bala ukuthi kubiza malini ukwenza into eyodwa, bese ukhetha intengo yokuthengisa eletha inzuzo.', 10,
                    $sections('idea', 'price'), [['key' => 'price']], $plan(['idea' => $idea, 'price' => ['cost' => 4, 'price' => 6, 'fixed' => null, 'units' => null]]),
                    [$step('Add up the ingredients or materials for one item.', 'Hlanganisa izithako noma izinto zento eyodwa.', 'Flour, oil and mince for one vetkoek is about R4.', 'Ufulawa, amafutha nenyama egayiwe kwe-vetkoek eyodwa cishe ngu-R4.'), $step('Choose a price higher than the cost.', 'Khetha intengo ephezulu kunezindleko.', 'Profit = price − cost.', 'Inzuzo = intengo − izindleko.', ['key' => 'price'])]],
                ['Set a price', 'Beka intengo', 'Choose a price that keeps at least 30% of every sale as profit (your margin), but that customers will still pay.', 'Khetha intengo egcina okungenani u-30% wokuthengisa ngakunye njengenzuzo (imajini yakho), kodwa amakhasimende asazoyikhokha.', 10,
                    $sections('idea', 'customer', 'price'), [['key' => 'price', 'margin' => 30]], $plan(['idea' => $idea, 'customer' => $who, 'price' => ['cost' => 4, 'price' => 7, 'fixed' => null, 'units' => null]]),
                    [$step('Check what your customers said they would pay.', 'Bheka ukuthi amakhasimende akho athi angakhokha malini.', 'Too high and nobody buys; too low and you lose.', 'Uma iphezulu kakhulu akekho othengayo; uma iphansi kakhulu uyalahlekelwa.'), $step('Move the price until the margin is 30% or more.', 'Shintsha intengo kuze kube imajini ingu-30% noma ngaphezulu.', 'Margin = profit ÷ price.', 'Imajini = inzuzo ÷ intengo.', ['key' => 'margin'])]],
                ['Break even', 'Linganisa', 'Some costs come every month, like a gas bottle or stall fee. Work out how many you must sell to cover them, and plan to sell more.', 'Ezinye izindleko ziza njalo ngenyanga, njengebhodlela legesi noma imali yesitolo. Bala ukuthi kumele uthengise ezingaki ukuze uzimboze, bese uhlela ukuthengisa ngaphezulu.', 12,
                    $sections('idea', 'price'), [['key' => 'price', 'margin' => 20, 'breakeven' => true]], $plan(['idea' => $idea, 'price' => $price]),
                    [$step('Enter your monthly fixed costs.', 'Faka izindleko zakho ezingaguquki zenyanga.', 'These stay the same however many you sell.', 'Lezi zihlala zifana noma ungathengisa ezingaki.'), $step('Make sure you expect to sell more than your break-even.', 'Qiniseka ukuthi ulindele ukuthengisa ngaphezu kwesilinganiso sakho.', 'Break-even = fixed costs ÷ profit per item.', 'Isilinganiso = izindleko ezingaguquki ÷ inzuzo ngento ngayinye.', ['key' => 'breakeven'])]],
            ]],
            3 => [$t('Plan and pitch', 'Uhlelo nokwethula'), [
                ['Tuck-shop plan', 'Uhlelo lwesitolo', 'Put it together: idea, customers (talk to two people) and prices that break even.', 'Hlanganisa: umqondo, amakhasimende (khuluma nabantu ababili) kanye namanani alinganayo.', 15,
                    $sections('idea', 'customer', 'price'), [['key' => 'idea'], ['key' => 'customer', 'notes' => 2], ['key' => 'price', 'breakeven' => true]], $plan(['idea' => $idea, 'customer' => $who, 'price' => $price]),
                    [$step('Fill in the idea and customer steps.', 'Gcwalisa izinyathelo zomqondo nekhasimende.', 'You can reuse what you learned earlier.', 'Ungasebenzisa futhi lokho okufunde ngaphambili.', ['key' => 'customer', 'notes' => 2]), $step('Set prices and check you break even.', 'Beka amanani bese uhlola ukuthi uyalinganisa.', 'Watch the numbers panel.', 'Bheka iphaneli yezinombolo.', ['key' => 'breakeven'])]],
                ['Pitch in 60 seconds', 'Yethula ngemizuzwana engama-60', 'Write a pitch you could say in about a minute: the problem, your solution, who it is for and the price.', 'Bhala isethulo ongasisho cishe ngomzuzu: inkinga, isixazululo sakho, ukuthi ingeyabani kanye nentengo.', 12,
                    $sections('idea', 'pitch'), [['key' => 'pitch', 'min' => 40, 'max' => 150]], $plan(['idea' => $idea, 'pitch' => $pitch]),
                    [$step('Start with the problem, as a question.', 'Qala ngenkinga, njengombuzo.', '“Hungry before school?”', '“Ulambile ngaphambi kwesikole?”'), $step('Say what you sell, for whom, and the price, in 40 to 150 words.', 'Sho ukuthi uthengisani, kubani, nentengo, ngamagama angu-40 kuya ku-150.', 'Read it out loud and time yourself.', 'Kufunde kuzwakale bese uzibala isikhathi.', ['key' => 'pitch'])]],
                ['My venture', 'Ibhizinisi lami', 'Your own business, from idea to pitch. Talk to three people, aim for a 25% margin, break even, and pitch it.', 'Ibhizinisi lakho, kusukela emqondweni kuya esethulweni. Khuluma nabantu abathathu, hlose imajini engu-25%, linganisa, bese uyethula.', 20,
                    $sections('idea', 'customer', 'price', 'pitch'), [['key' => 'idea'], ['key' => 'customer', 'notes' => 3], ['key' => 'price', 'margin' => 25, 'breakeven' => true], ['key' => 'pitch', 'min' => 40, 'max' => 150]],
                    $plan(['idea' => $idea, 'customer' => $who, 'price' => $price, 'pitch' => $pitch]),
                    [$step('Choose a problem you care about.', 'Khetha inkinga oyikhathalelayo.', 'The best ideas solve something real.', 'Imiqondo emihle ixazulula okuthile okungokoqobo.', ['key' => 'idea']), $step('Check your numbers, then write your pitch.', 'Hlola izinombolo zakho, bese ubhala isethulo sakho.', 'Ask Lum for feedback on each step.', 'Cela u-Lum akunike umbono esinyathelweni ngasinye.', ['key' => 'pitch'])]],
            ]],
        ];

        foreach ($levels as $number => [$name, $challenges]) {
            $level = SkillLevel::query()->firstOrCreate(['skill_id' => $skill->id, 'number' => $number], ['name' => $name]);
            foreach ($challenges as $i => [$en, $zu, $briefEn, $briefZu, $minutes, $scene, $tests, $solution, $steps]) {
                if (! $engine->check($scene, $solution, $tests)['passed']) {
                    throw new RuntimeException("Entrepreneurship seed “{$en}”: the reference plan does not pass.");
                }
                $existing = Challenge::query()->where('skill_level_id', $level->id)->where('title->en', $en)->first();
                if ($existing !== null && $existing->source === 'hq') {
                    continue;
                }
                Challenge::query()->updateOrCreate(['skill_level_id' => $level->id, 'title->en' => $en], [
                    'skill_level_id' => $level->id, 'position' => $i + 1, 'title' => $t($en, $zu), 'brief' => $t($briefEn, $briefZu), 'scene' => $scene, 'parts' => [], 'tests' => $tests,
                    'steps' => $steps, 'start' => VentureEngine::blank(), 'solution' => $solution, 'minutes' => $minutes, 'status' => 'published', 'engine' => 'venture',
                ]);
            }
        }
    }
}
