<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Discovery\DiscoveryBody;
use App\Models\DiscoveryActivity;
use Illuminate\Database\Seeder;

/**
 * Built-in starter discovery activities (Sprint 7B): two per world, so every
 * learner has something to try before automatic generation is connected.
 * Idempotent: an activity whose English title exists is left alone.
 */
class DiscoverySeeder extends Seeder
{
    public function run(DiscoveryBody $body): void
    {
        foreach ($this->activities() as $activity) {
            if (! DiscoveryActivity::query()->where('title->en', $activity['title']['en'])->exists()) {
                $body->save(null, $activity, 'builtin', null, 'published');
            }
        }
    }

    /** @return array{en: string, zu: string} */
    private static function t(string $en, string $zu): array
    {
        return ['en' => $en, 'zu' => $zu];
    }

    /** @return list<array<string, mixed>> */
    private static function s(string $area, float $v = 0.8, string $kind = 'interest', ?string $area2 = null, float $v2 = 0.4): array
    {
        $s = [['area' => $area, 'kind' => $kind, 'value' => $v]];
        if ($area2 !== null) {
            $s[] = ['area' => $area2, 'kind' => $kind, 'value' => $v2];
        }

        return $s;
    }

    /**
     * @param  list<array<string, mixed>>  $signals
     * @return array<string, mixed>
     */
    private static function o(string $en, string $zu, array $signals, ?string $icon = null, bool $correct = false): array
    {
        return ['label' => self::t($en, $zu), 'icon' => $icon, 'signals' => $signals, 'correct' => $correct];
    }

    /**
     * @param  list<array<string, mixed>>  $options
     * @return array<string, mixed>
     */
    private static function choice(string $en, string $zu, array $options): array
    {
        return ['kind' => 'choice', 'prompt' => self::t($en, $zu), 'options' => $options];
    }

    /**
     * @param  list<array<string, mixed>>  $options
     * @return array<string, mixed>
     */
    private static function ability(string $en, string $zu, int $difficulty, array $options): array
    {
        return ['kind' => 'ability', 'prompt' => self::t($en, $zu), 'difficulty' => $difficulty, 'options' => $options];
    }

    /** @return list<array<string, mixed>> */
    private function activities(): array
    {
        $o = fn (...$a) => self::o(...$a);
        $s = fn (...$a) => self::s(...$a);
        $ab = fn (string $area) => self::s($area, 1.0, 'ability');

        return [
            [
                'world' => 'little', 'kind' => 'picture_choice', 'focus' => null, 'setting' => 'township', 'minutes' => 2,
                'title' => self::t('What do you love to do?', 'Yini othanda ukuyenza?'),
                'intro' => self::t('Tap the one you like best. There are no wrong answers!', 'Thepha leyo oyithanda kakhulu. Azikho izimpendulo ezingalungile!'),
                'items' => [
                    self::choice('Which would you rather do?', 'Yini ongathanda ukuyenza?', [$o('Build a tower', 'Ukwakha umbhoshongo', $s('making'), '🧱'), $o('Paint a picture', 'Ukudweba isithombe', $s('creating'), '🎨'), $o('Look at bugs', 'Ukubuka izinambuzane', $s('nature'), '🐞')]),
                    self::choice('Which would you rather play with?', 'Yini ongathanda ukudlala ngayo?', [$o('Blocks to count', 'Amabhulokhi okubala', $s('thinking'), '🔢'), $o('A doll to look after', 'Unodoli wokunakekela', $s('people'), '🧸'), $o('A drum', 'Isigubhu', $s('creating'), '🥁')]),
                    self::choice('What would you like to help with?', 'Yini ongathanda ukusiza ngayo?', [$o('Watering plants', 'Ukunisela izitshalo', $s('nature'), '🌱'), $o('Setting the table', 'Ukubeka itafula', $s('leading', 0.6, 'interest', 'people', 0.3), '🍽️'), $o('Fixing a toy', 'Ukulungisa ithoyizi', $s('making'), '🔧')]),
                    self::choice('Which story would you like?', 'Iyiphi indaba ongathanda ukuyizwa?', [$o('A story about animals', 'Indaba ngezilwane', $s('nature'), '🦁'), $o('A story about friends', 'Indaba ngabangane', $s('people'), '👫'), $o('A story about a rocket', 'Indaba ngerokhethi', $s('thinking', 0.5, 'interest', 'making', 0.5), '🚀')]),
                ],
            ],
            [
                'world' => 'little', 'kind' => 'play', 'focus' => null, 'setting' => 'township', 'minutes' => 2,
                'title' => self::t('At the market', 'Emakethe'),
                'intro' => self::t('Let’s go to the market! Choose what you like.', 'Masihambe siye emakethe! Khetha okuthandayo.'),
                'items' => [
                    self::choice('Where would you go first at the market?', 'Ungaqala kuphi emakethe?', [$o('The fruit stall', 'Esitolo sezithelo', $s('nature', 0.7), '🍎'), $o('The music man', 'Kumculi', $s('creating'), '🎶'), $o('The toy maker', 'Kumenzi wamathoyizi', $s('making'), '🪀')]),
                    self::choice('Gogo needs help. What would you do?', 'UGogo udinga usizo. Ungenzani?', [$o('Carry her bag', 'Ngimphathele isikhwama', $s('people'), '👜'), $o('Count her change', 'Ngibale ushintshi wakhe', $s('thinking'), '🪙'), $o('Show her the way', 'Ngimkhombise indlela', $s('leading'), '🗺️')]),
                    self::choice('What would you like to make?', 'Yini ongathanda ukuyenza?', [$o('A kite', 'Ikhayithi', $s('making'), '🪁'), $o('A song', 'Ingoma', $s('creating'), '🎤'), $o('A garden', 'Ingadi', $s('nature'), '🌻')]),
                ],
            ],
            [
                'world' => 'rising', 'kind' => 'scenario', 'focus' => null, 'setting' => 'city', 'minutes' => 5,
                'title' => self::t('The class fair', 'Umbukiso wekilasi'),
                'intro' => self::t('Your class is running a fair to raise money for new books. What would you do?', 'Ikilasi lakho liqhuba umbukiso ukuze kuqoqwe imali yezincwadi ezintsha. Ungenzani?'),
                'items' => [
                    self::choice('Which job would you pick?', 'Yimuphi umsebenzi ongawukhetha?', [$o('Design the posters', 'Ukuklama amaphosta', $s('creating')), $o('Run the money table', 'Ukuphatha itafula lemali', $s('leading', 0.6, 'interest', 'thinking', 0.4)), $o('Build the stalls', 'Ukwakha amatafula okudayisa', $s('making')), $o('Welcome the visitors', 'Ukwamukela izivakashi', $s('people'))]),
                    self::choice('It starts raining! What do you do?', 'Iqala ukuna imvula! Wenzani?', [$o('Make a plan to move inside', 'Ngenza icebo lokungena ngaphakathi', $s('leading')), $o('Build a quick shelter', 'Ngakha indawo yokukhosela ngokushesha', $s('making')), $o('Keep everyone calm and happy', 'Ngigcina wonke umuntu ezolile futhi ejabule', $s('people')), $o('Check how long the rain will last', 'Ngihlola ukuthi imvula izothatha isikhathi esingakanani', $s('nature', 0.5, 'interest', 'thinking', 0.4))]),
                    self::choice('What would you sell at your stall?', 'Yini ongayidayisa etafuleni lakho?', [$o('Art I made', 'Ubuciko engibenzile', $s('creating')), $o('Plants from the school garden', 'Izitshalo zasengadini yesikole', $s('nature')), $o('A puzzle game', 'Umdlalo wezimfumbe', $s('thinking')), $o('Snacks I plan and price myself', 'Okudla okulula engikuhlelayo nengikubekela intengo', $s('leading', 0.7))]),
                    self::choice('After the fair, what are you proudest of?', 'Ngemva kombukiso, yini oziqhenya ngayo kakhulu?', [$o('We worked well as a team', 'Sisebenze kahle njengethimba', $s('people')), $o('My idea worked', 'Umbono wami uphumelele', $s('thinking', 0.6, 'interest', 'creating', 0.3)), $o('We made a profit', 'Senze inzuzo', $s('leading')), $o('Our stall stayed standing!', 'Itafula lethu limile!', $s('making'))]),
                ],
            ],
            [
                'world' => 'rising', 'kind' => 'ability', 'focus' => null, 'setting' => 'rural', 'minutes' => 5,
                'title' => self::t('Puzzle trail', 'Umzila wezimfumbe'),
                'intro' => self::t('A few quick puzzles. Try your best and have fun!', 'Izimfumbe ezimbalwa ezisheshayo. Zama ngamandla akho futhi ujabule!'),
                'items' => [
                    self::ability('What comes next? 2, 4, 6, 8, …', 'Kulandela ini? 2, 4, 6, 8, …', 1, [$o('9', '9', $ab('thinking')), $o('10', '10', $ab('thinking'), null, true), $o('12', '12', $ab('thinking'))]),
                    self::ability('You fold a square paper in half, corner to corner. What shape do you get?', 'Ugoqa iphepha eliyisikwele phakathi, ukusuka ekhoneni kuya ekhoneni. Uthola siphi isimo?', 2, [$o('A triangle', 'Unxantathu', $ab('making'), null, true), $o('A circle', 'Indilinga', $ab('making')), $o('A rectangle', 'Unxande', $ab('making'))]),
                    self::ability('Thabo is taller than Sipho. Sipho is taller than Lebo. Who is the shortest?', 'UThabo mude kunoSipho. USipho mude kunoLebo. Ubani omfushane kunabo bonke?', 2, [$o('Thabo', 'UThabo', $ab('thinking')), $o('Sipho', 'USipho', $ab('thinking')), $o('Lebo', 'ULebo', $ab('thinking'), null, true)]),
                    self::ability('Which one is the odd one out?', 'Yikuphi okungafani nokunye?', 1, [$o('Apple', 'I-apula', $ab('nature'), '🍎'), $o('Banana', 'Ubhanana', $ab('nature'), '🍌'), $o('Carrot', 'Isanqante', $ab('nature'), '🥕', true), $o('Grapes', 'Amagilebhisi', $ab('nature'), '🍇')]),
                    self::choice('Which puzzle did you enjoy most?', 'Iyiphi imfumbe oyithokozele kakhulu?', [$o('The numbers', 'Ezezinombolo', $s('thinking', 0.7)), $o('The folding', 'Yokugoqa', $s('making', 0.6, 'interest', 'creating', 0.3)), $o('Who is shortest', 'Ubani omfushane', $s('thinking', 0.4, 'interest', 'people', 0.3)), $o('The odd one out', 'Okungafani nokunye', $s('nature', 0.6))]),
                ],
            ],
            [
                'world' => 'future', 'kind' => 'scenario', 'focus' => null, 'setting' => 'rural', 'minutes' => 7,
                'title' => self::t('Fixing up the community hall', 'Ukulungisa ihholo lomphakathi'),
                'intro' => self::t('Your community wants to turn an old hall into a place for young people. Choose what you would really do.', 'Umphakathi wakho ufuna ukwenza ihholo elidala libe yindawo yentsha. Khetha lokho ongakwenza ngempela.'),
                'items' => [
                    self::choice('Which role would you take?', 'Iyiphi indima ongayithatha?', [$o('Lead the planning meetings', 'Ukuhola imihlangano yokuhlela', $s('leading')), $o('Design how it will look', 'Ukuklama ukuthi lizobukeka kanjani', $s('creating')), $o('Work out costs and materials', 'Ukubala izindleko nezinto ezidingekayo', $s('thinking')), $o('Do the building and repairs', 'Ukwakha nokulungisa', $s('making'))]),
                    self::choice('Someone strongly disagrees with the plan. What do you do?', 'Umuntu akavumelani nhlobo necebo. Wenzani?', [$o('Listen and find middle ground', 'Ngilalele bese ngithola indawo esemkhathini', $s('people')), $o('Show the facts and numbers', 'Ngikhombisa amaqiniso nezinombolo', $s('thinking', 0.7)), $o('Suggest a vote', 'Ngiphakamisa ukuthi kuvotwe', $s('leading', 0.7)), $o('Sketch both options so people can see', 'Ngidweba zombili izinketho ukuze abantu babone', $s('creating', 0.7))]),
                    self::choice('Which part of the project would you enjoy most?', 'Iyiphi ingxenye yephrojekthi ongayithokozela kakhulu?', [$o('Planting a food garden around it', 'Ukutshala ingadi yokudla eliyizungezile', $s('nature')), $o('Wiring the lights', 'Ukufaka izintambo zamalambu', $s('making')), $o('Running a youth club there', 'Ukuqhuba iqembu lentsha lapho', $s('people')), $o('Raising the money', 'Ukuqoqa imali', $s('leading'))]),
                    self::choice('How would you tell people about it?', 'Ungabatshela kanjani abantu ngakho?', [$o('Make a short video', 'Ngenza ividiyo emfushane', $s('creating')), $o('Speak at church and at school', 'Ngikhuluma esontweni nasesikoleni', $s('people', 0.5, 'interest', 'leading', 0.4)), $o('Build a simple website', 'Ngakha iwebhusayithi elula', $s('making', 0.5, 'interest', 'thinking', 0.4)), $o('Collect stories from the elders', 'Ngiqoqa izindaba kubantu abadala', $s('people', 0.6, 'interest', 'creating', 0.3))]),
                ],
            ],
            [
                'world' => 'future', 'kind' => 'ability', 'focus' => null, 'setting' => 'city', 'minutes' => 6,
                'title' => self::t('Quick thinking', 'Ukucabanga okusheshayo'),
                'intro' => self::t('Five short questions from everyday life. Take your time.', 'Imibuzo emihlanu emifushane evela empilweni yansuku zonke. Thatha isikhathi sakho.'),
                'items' => [
                    self::ability('A taxi leaves every 15 minutes from 06:00. You arrive at 06:40. How long do you wait?', 'Itekisi lihamba njalo ngemizuzu engu-15 kusukela ngo-06:00. Ufika ngo-06:40. Ulinda isikhathi esingakanani?', 2, [$o('5 minutes', 'Imizuzu emi-5', $ab('thinking'), null, true), $o('10 minutes', 'Imizuzu eyi-10', $ab('thinking')), $o('15 minutes', 'Imizuzu eyi-15', $ab('thinking'))]),
                    self::ability('A recipe for 4 people uses 2 cups of mielie meal. How much for 10 people?', 'Iresiphi yabantu aba-4 isebenzisa izinkomishi ezi-2 zempuphu. Kudingeka engakanani kubantu abayi-10?', 3, [$o('4 cups', 'Izinkomishi ezi-4', $ab('thinking')), $o('5 cups', 'Izinkomishi ezi-5', $ab('thinking'), null, true), $o('6 cups', 'Izinkomishi ezi-6', $ab('thinking'))]),
                    self::ability('A plant’s leaves are turning yellow and its soil is dry. What is most likely wrong?', 'Amaqabunga esitshalo ayaphenduka abe phuzi futhi inhlabathi yaso yomile. Yini okungenzeka ukuthi ayilungile?', 2, [$o('Too little water', 'Amanzi amancane kakhulu', $ab('nature'), null, true), $o('Too much light at night', 'Ukukhanya okuningi ebusuku', $ab('nature')), $o('The pot is the wrong colour', 'Ibhodwe linombala ongalungile', $ab('nature'))]),
                    self::ability('Gear A turns clockwise and drives gear B directly. Which way does gear B turn?', 'Igiya A lijikela ngakwesokudla futhi liphusha igiya B ngqo. Igiya B lijikela ngakuphi?', 3, [$o('Clockwise', 'Ngakwesokudla', $ab('making')), $o('Anticlockwise', 'Ngakwesobunxele', $ab('making'), null, true), $o('It doesn’t turn', 'Alijiki', $ab('making'))]),
                    self::choice('Which question did you enjoy most?', 'Yimuphi umbuzo owuthokozele kakhulu?', [$o('The taxi times', 'Izikhathi zetekisi', $s('thinking', 0.6)), $o('The recipe', 'Iresiphi', $s('thinking', 0.4, 'interest', 'people', 0.3)), $o('The plant', 'Isitshalo', $s('nature', 0.7)), $o('The gears', 'Amagiya', $s('making', 0.7))]),
                ],
            ],
            // Sprint 8A: play tasks (sort and order), one per world.
            [
                'world' => 'little', 'kind' => 'play', 'focus' => 'leading', 'setting' => 'township', 'minutes' => 2,
                'title' => self::t('Tidy-up time', 'Isikhathi sokuhlanza'),
                'intro' => self::t('Help put everything where it belongs!', 'Siza ukubeka yonke into lapho ihlala khona!'),
                'items' => [
                    ['kind' => 'sort', 'prompt' => self::t('Put each thing where it lives.', 'Beka into ngayinye lapho ihlala khona.'),
                        'groups' => [self::t('Toy box', 'Ibhokisi lamathoyizi'), self::t('Kitchen', 'Ekhishini')],
                        'signals' => [['area' => 'leading', 'kind' => 'ability', 'value' => 0.8], ['area' => 'thinking', 'kind' => 'ability', 'value' => 0.4]],
                        'options' => [$o('Ball', 'Ibhola', [], '⚽') + ['group' => 0], $o('Spoon', 'Isipuni', [], '🥄') + ['group' => 1], $o('Teddy', 'Ithedi', [], '🧸') + ['group' => 0], $o('Cup', 'Inkomishi', [], '🥤') + ['group' => 1]]],
                    self::choice('Which job do you like best?', 'Yimuphi umsebenzi owuthanda kakhulu?', [$o('Tidying up', 'Ukuhlanza', $s('leading', 0.7), '🧹'), $o('Helping someone', 'Ukusiza othile', $s('people', 0.7), '🤝'), $o('Building something', 'Ukwakha okuthile', $s('making', 0.7), '🧱')]),
                    ['kind' => 'order', 'prompt' => self::t('Put the morning in order.', 'Beka ukusa ngokulandelana.'),
                        'signals' => [['area' => 'thinking', 'kind' => 'ability', 'value' => 0.8]],
                        'options' => [$o('Wake up', 'Vuka', [], '😴'), $o('Wash', 'Geza', [], '🛁'), $o('Eat breakfast', 'Dla ibhulakufesi', [], '🥣'), $o('Go to school', 'Hamba uye esikoleni', [], '🎒')]],
                ],
            ],
            [
                'world' => 'rising', 'kind' => 'play', 'focus' => 'nature', 'setting' => 'rural', 'minutes' => 4,
                'title' => self::t('Garden puzzles', 'Izimfumbe zengadi'),
                'intro' => self::t('Sort and order things from the school garden.', 'Hlunga futhi ulandelanise izinto zasengadini yesikole.'),
                'items' => [
                    ['kind' => 'order', 'prompt' => self::t('Put the growing steps in order.', 'Beka izinyathelo zokukhula ngokulandelana.'),
                        'signals' => [['area' => 'nature', 'kind' => 'ability', 'value' => 0.8]],
                        'options' => [$o('Plant the seed', 'Tshala imbewu', [], '🌰'), $o('Water it', 'Yinisele', [], '💧'), $o('A shoot comes up', 'Kuvela ihlumela', [], '🌱'), $o('Flowers open', 'Izimbali ziyavuleka', [], '🌻')]],
                    ['kind' => 'sort', 'prompt' => self::t('Living or not living?', 'Kuyaphila noma akuphili?'),
                        'groups' => [self::t('Living', 'Kuyaphila'), self::t('Not living', 'Akuphili')],
                        'signals' => [['area' => 'nature', 'kind' => 'ability', 'value' => 0.8]],
                        'options' => [$o('Worm', 'Isibungu', [], '🪱') + ['group' => 0], $o('Stone', 'Itshe', [], '🪨') + ['group' => 1], $o('Tree', 'Isihlahla', [], '🌳') + ['group' => 0], $o('Spade', 'Ifosholo', [], '🪏') + ['group' => 1], $o('Bird', 'Inyoni', [], '🐦') + ['group' => 0]]],
                    self::choice('Which garden job would you pick?', 'Yimuphi umsebenzi wasengadini ongawukhetha?', [$o('Find out why plants grow', 'Thola ukuthi kungani izitshalo zikhula', $s('nature')), $o('Build a fence', 'Yakha uthango', $s('making')), $o('Plan who waters on which day', 'Hlela ukuthi ubani onisela ngaluphi usuku', $s('leading')), $o('Paint a sign for the garden', 'Penda uphawu lwengadi', $s('creating'))]),
                ],
            ],
            [
                'world' => 'future', 'kind' => 'scenario', 'focus' => 'leading', 'setting' => 'city', 'minutes' => 6,
                'title' => self::t('Running a fundraiser', 'Ukuqhuba umcimbi wokuqoqa imali'),
                'intro' => self::t('Your youth group is raising money for a school trip.', 'Iqembu lakho lentsha liqoqa imali yohambo lwesikole.'),
                'items' => [
                    ['kind' => 'order', 'prompt' => self::t('Put the planning steps in a sensible order.', 'Beka izinyathelo zokuhlela ngokulandelana okunengqondo.'),
                        'signals' => [['area' => 'leading', 'kind' => 'ability', 'value' => 0.8]],
                        'options' => [$o('Agree on the goal', 'Vumelanani ngomgomo', []), $o('Make a budget', 'Yenza isabelomali', []), $o('Book the venue', 'Bhukha indawo', []), $o('Tell people about it', 'Tshela abantu ngakho', [])]],
                    ['kind' => 'sort', 'prompt' => self::t('Needs or nice-to-haves for the trip?', 'Okudingekayo noma okuhle ukuba nakho ohambweni?'),
                        'groups' => [self::t('Need', 'Kuyadingeka'), self::t('Nice to have', 'Kuhle ukuba nakho')],
                        'signals' => [['area' => 'leading', 'kind' => 'ability', 'value' => 0.6], ['area' => 'thinking', 'kind' => 'ability', 'value' => 0.4]],
                        'options' => [$o('Transport', 'Ezokuthutha', []) + ['group' => 0], $o('Permission slips', 'Amafomu emvume', []) + ['group' => 0], $o('Matching T-shirts', 'Izikibha ezifanayo', []) + ['group' => 1], $o('Water and lunch', 'Amanzi nokudla kwasemini', []) + ['group' => 0], $o('A speaker for music', 'Isipikha somculo', []) + ['group' => 1]]],
                    self::choice('Which part would you lead?', 'Iyiphi ingxenye ongayihola?', [$o('The budget and money', 'Isabelomali nemali', $s('thinking', 0.6, 'interest', 'leading', 0.4)), $o('The posters and social media', 'Amaphosta nezinkundla zokuxhumana', $s('creating')), $o('Talking to sponsors', 'Ukukhuluma nabaxhasi', $s('leading')), $o('Looking after everyone on the day', 'Ukunakekela wonke umuntu ngalolo suku', $s('people'))]),
                ],
            ],
        ];
    }
}
