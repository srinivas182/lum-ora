<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Workbench\DesignEngine;
use App\Models\Challenge;
use App\Models\Skill;
use App\Models\SkillLevel;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Sprint 19B: the Creative Design skill, 3 levels of 3 design-canvas
 * challenges (posters, app screens, brand). Each has a reference design that
 * must pass the design checks or seeding stops. HQ-edited challenges stay.
 */
final class DesignSkillSeeder extends Seeder
{
    public function run(): void
    {
        $engine = new DesignEngine;
        $t = fn (string $en, string $zu): array => ['en' => $en, 'zu' => $zu];
        $skill = Skill::query()->firstOrCreate(['key' => 'design'], [
            'name' => $t('Creative Design', 'Ukuklama Ngobuciko'),
            'description' => $t('Design posters, app screens and logos that people can read and remember.', 'Klama amaphosta, izikrini zama-app namalogo abantu abangawafunda futhi bawakhumbule.'),
            'icon' => '🖌️', 'colour' => '#E86A92', 'areas' => ['creating' => 1.0, 'thinking' => 0.4], 'age_from' => 8, 'age_to' => 18, 'status' => 'published', 'sort' => 5,
        ]);
        $poster = ['artboard' => ['w' => 600, 'h' => 800, 'label' => 'Poster']];
        $phone = ['artboard' => ['w' => 360, 'h' => 720, 'label' => 'Phone screen']];
        $square = ['artboard' => ['w' => 500, 'h' => 500, 'label' => 'Logo']];
        $txt = fn (string $id, int $x, int $y, int $w, int $h, string $fill, string $text, int $size, ?string $role, bool $bold = false): array => compact('id', 'x', 'y', 'w', 'h', 'fill', 'text', 'size', 'role', 'bold') + ['type' => 'text'];
        $rect = fn (string $id, int $x, int $y, int $w, int $h, string $fill): array => compact('id', 'x', 'y', 'w', 'h', 'fill') + ['type' => 'rect'];
        $oval = fn (string $id, int $x, int $y, int $w, int $h, string $fill): array => compact('id', 'x', 'y', 'w', 'h', 'fill') + ['type' => 'ellipse'];
        $step = fn (string $en, string $zu, string $hEn, string $hZu): array => ['text' => $t($en, $zu), 'hint' => $t($hEn, $hZu), 'check' => null];

        $fixMe = ['background' => '#ffffff', 'elements' => [$txt('h', 40, 80, 520, 80, '#fde68a', 'Clean-up Saturday', 48, 'headline', true), $txt('b', 40, 260, 520, 80, '#d0d5dd', 'Bring gloves. Meet at the corner at 9.', 22, 'body')]];
        $levels = [
            1 => [$t('Posters', 'Amaphosta'), [
                ['Fix the poster', 'Lungisa iphosta', 'This poster is hard to read. Fix the colours so everyone can read it, and add a call to action.', 'Le phosta kunzima ukuyifunda. Lungisa imibala ukuze wonke umuntu akwazi ukuyifunda, bese wengeza isimemo sokwenza.', 10, $poster,
                    [['key' => 'contrast'], ['key' => 'roles', 'roles' => ['headline', 'cta']], ['key' => 'inside']], $fixMe,
                    ['background' => '#ffffff', 'elements' => [$txt('h', 40, 80, 520, 80, '#17202d', 'Clean-up Saturday', 48, 'headline', true), $txt('b', 40, 260, 520, 80, '#475467', 'Bring gloves. Meet at the corner at 9.', 22, 'body'), $rect('btn', 40, 600, 300, 80, '#17202d'), $txt('c', 60, 620, 260, 40, '#ffffff', 'Join us', 28, 'cta', true)]],
                    [$step('Pick a darker colour for the pale text.', 'Khetha umbala omnyama kakhulu wombhalo ophaphathekile.', 'Dark text on a light background reads best.', 'Umbhalo omnyama ngemuva elikhanyayo ufundeka kangcono.'), $step('Add a button with “Join us” and mark it as the call to action.', 'Engeza inkinobho ethi “Join us” bese uyimaka njengesimemo sokwenza.', 'Put the text on top of a rectangle.', 'Beka umbhalo phezu konxande.')]],
                ['Big headline', 'Isihloko esikhulu', 'Make a poster for a school talent show where the headline clearly stands out.', 'Yenza iphosta yombukiso wamakhono esikoleni lapho isihloko sigqama khona ngokucacile.', 10, $poster,
                    [['key' => 'hierarchy'], ['key' => 'contrast'], ['key' => 'inside']], ['background' => '#ffffff', 'elements' => []],
                    ['background' => '#fff7e6', 'elements' => [$txt('h', 40, 60, 520, 120, '#17202d', 'Talent Show', 64, 'headline', true), $txt('b', 40, 240, 520, 80, '#344054', 'Friday 2pm in the hall', 24, 'body')]],
                    [$step('Add a headline and some smaller body text.', 'Engeza isihloko nombhalo omncane.', 'Use the Text button twice.', 'Sebenzisa inkinobho ye-Text kabili.'), $step('Make the headline at least twice the size of the rest.', 'Yenza isihloko sibe kabili ubukhulu bokunye.', 'Try 60 for the headline and 24 for the rest.', 'Zama u-60 wesihloko no-24 wokunye.')]],
                ['Line it up', 'Kuhlele kube semugqeni', 'Design a poster where at least three parts line up, using four colours or fewer.', 'Klama iphosta lapho okungenani izingxenye ezintathu zisemugqeni, usebenzisa imibala emine noma ngaphansi.', 12, $poster,
                    [['key' => 'aligned', 'min' => 3], ['key' => 'colours', 'max' => 4], ['key' => 'contrast'], ['key' => 'inside']], ['background' => '#ffffff', 'elements' => []],
                    ['background' => '#ffffff', 'elements' => [$rect('band', 0, 0, 600, 240, '#2e86ab'), $txt('h', 48, 80, 504, 80, '#ffffff', 'Book swap', 56, 'headline', true), $txt('b', 48, 300, 504, 80, '#17202d', 'Bring a book, take a book', 24, 'body'), $txt('c', 48, 640, 300, 60, '#17202d', 'Library, 1 May', 28, 'cta', true)]],
                    [$step('Line up your texts on the same left edge.', 'Hlela imibhalo yakho onqenqemeni olufanayo lwesokunxele.', 'Drag them until a guide line appears, or type the same x.', 'Zidonsele kuze kuvele umugqa oqondisayo, noma ubhale u-x ofanayo.'), $step('Keep to four colours or fewer, background included.', 'Hlala emibaleni emine noma ngaphansi, kufakwa nengemuva.', 'Fewer colours look calmer.', 'Imibala embalwa ibukeka izolile.')]],
            ]],
            2 => [$t('App screens', 'Izikrini zama-app'), [
                ['Sign-up screen', 'Isikrini sokubhalisa', 'Design the first screen of a homework-club app: a headline, a short line about it and a sign-up button.', 'Klama isikrini sokuqala se-app yeklabhu yomsebenzi wesikole: isihloko, umugqa omfushane ngayo nenkinobho yokubhalisa.', 12, $phone,
                    [['key' => 'roles', 'roles' => ['headline', 'body', 'cta']], ['key' => 'contrast'], ['key' => 'inside']], ['background' => '#ffffff', 'elements' => []],
                    ['background' => '#ffffff', 'elements' => [$txt('h', 24, 120, 312, 60, '#17202d', 'Homework Club', 36, 'headline', true), $txt('b', 24, 200, 312, 60, '#475467', 'Help each other every afternoon.', 18, 'body'), $rect('btn', 24, 600, 312, 64, '#17202d'), $txt('c', 48, 616, 264, 32, '#ffffff', 'Sign up', 22, 'cta', true)]],
                    [$step('Add the headline and one short line.', 'Engeza isihloko nomugqa owodwa omfushane.', 'Short words work best on a phone.', 'Amagama amafushane asebenza kangcono efonini.'), $step('Add a button near the bottom, easy to reach with a thumb.', 'Engeza inkinobho eduze kwangezansi, okulula ukuyifinyelela ngesithupha.', 'Mark its text as the call to action.', 'Maka umbhalo wayo njengesimemo sokwenza.')]],
                ['Readable list', 'Uhlu olufundekayo', 'Design a timetable screen: a headline and at least three lines, all lined up and easy to read.', 'Klama isikrini sethayimthebula: isihloko nemigqa emithathu okungenani, konke kusemugqeni futhi kufundeka kalula.', 12, $phone,
                    [['key' => 'hierarchy'], ['key' => 'aligned', 'min' => 4], ['key' => 'contrast'], ['key' => 'inside']], ['background' => '#ffffff', 'elements' => []],
                    ['background' => '#f8fafc', 'elements' => [$txt('h', 24, 60, 312, 60, '#17202d', 'Monday', 40, 'headline', true), $txt('a', 24, 160, 312, 40, '#344054', '08:00 Maths', 20, 'body'), $txt('b', 24, 220, 312, 40, '#344054', '09:00 English', 20, 'body'), $txt('c', 24, 280, 312, 40, '#344054', '10:00 Science', 20, 'body')]],
                    [$step('Add a headline and three lines underneath.', 'Engeza isihloko nemigqa emithathu ngaphansi.', 'One line per lesson.', 'Umugqa owodwa wesifundo ngasinye.'), $step('Start every line at the same left edge.', 'Qalisa yonke imigqa onqenqemeni olufanayo lwesokunxele.', 'Same x for all of them.', 'U-x ofanayo kuyo yonke.')]],
                ['Calm colours', 'Imibala ezolile', 'Design a wellbeing app screen using only three colours, background included.', 'Klama isikrini se-app yempilo enhle usebenzisa imibala emithathu kuphela, kufakwa nengemuva.', 12, $phone,
                    [['key' => 'colours', 'max' => 3], ['key' => 'roles', 'roles' => ['headline', 'body', 'cta']], ['key' => 'contrast'], ['key' => 'inside']], ['background' => '#ffffff', 'elements' => []],
                    ['background' => '#eef6f2', 'elements' => [$txt('h', 24, 120, 312, 60, '#1b4332', 'Breathe', 40, 'headline', true), $txt('b', 24, 200, 312, 60, '#1b4332', 'Two minutes to feel calm.', 18, 'body'), $rect('btn', 24, 600, 312, 64, '#1b4332'), $txt('c', 48, 616, 264, 32, '#eef6f2', 'Start', 22, 'cta', true)]],
                    [$step('Choose one background colour and one dark colour.', 'Khetha umbala owodwa wangemuva nombala owodwa omnyama.', 'Use the dark colour for text and the button.', 'Sebenzisa umbala omnyama embhalweni nasenkinobhweni.'), $step('Use the background colour for the button text.', 'Sebenzisa umbala wangemuva embhalweni wenkinobho.', 'That keeps you at three colours.', 'Lokho kukugcina emibaleni emithathu.')]],
            ]],
            3 => [$t('Brand', 'Uphawu'), [
                ['Logo mark', 'Uphawu lwelogo', 'Design a logo for a school club: a shape and a word, in two colours plus the background.', 'Klama ilogo yeklabhu yesikole: isimo negama, ngemibala emibili kanye nengemuva.', 12, $square,
                    [['key' => 'roles', 'roles' => ['logo']], ['key' => 'colours', 'max' => 3], ['key' => 'contrast'], ['key' => 'inside']], ['background' => '#ffffff', 'elements' => []],
                    ['background' => '#ffffff', 'elements' => [$oval('o', 100, 100, 300, 300, '#17202d'), $txt('t', 150, 220, 200, 60, '#ffffff', 'ROBO', 44, 'logo', true)]],
                    [$step('Add a circle or square as the mark.', 'Engeza indilinga noma isikwele njengophawu.', 'Simple shapes are easy to remember.', 'Izimo ezilula kulula ukuzikhumbula.'), $step('Put a short word on top and mark it as the logo.', 'Beka igama elifushane phezulu bese ulimaka njengelogo.', 'Make sure it reads well on the shape.', 'Qinisekisa ukuthi lifundeka kahle esimweni.')]],
                ['Brand poster', 'Iphosta yophawu', 'Use your club’s brand: a logo, a headline and a call to action, in three colours.', 'Sebenzisa uphawu lweklabhu yakho: ilogo, isihloko nesimemo sokwenza, ngemibala emithathu.', 15, $poster,
                    [['key' => 'roles', 'roles' => ['logo', 'headline', 'cta']], ['key' => 'colours', 'max' => 3], ['key' => 'hierarchy'], ['key' => 'contrast'], ['key' => 'inside']], ['background' => '#ffffff', 'elements' => []],
                    ['background' => '#ffffff', 'elements' => [$oval('o', 40, 40, 120, 120, '#17202d'), $txt('l', 50, 80, 100, 40, '#ffffff', 'ROBO', 24, 'logo', true), $txt('h', 40, 240, 520, 100, '#17202d', 'Build a robot', 56, 'headline', true), $rect('btn', 40, 620, 300, 80, '#e4572e'), $txt('c', 60, 640, 260, 40, '#17202d', 'Join on Tuesday', 26, 'cta', true)]],
                    [$step('Place your logo in a corner.', 'Beka ilogo yakho ekhoneni.', 'Top left is where people look first.', 'Phezulu kwesokunxele yilapho abantu babheka khona kuqala.'), $step('Add a big headline and a call to action, three colours in all.', 'Engeza isihloko esikhulu nesimemo sokwenza, imibala emithathu sekukonke.', 'Reuse your logo colours.', 'Sebenzisa futhi imibala yelogo yakho.')]],
                ['Event flyer', 'Iflaya yomcimbi', 'Design a flyer for a community event that passes every check: readable, clear, tidy and lined up.', 'Klama iflaya yomcimbi womphakathi edlula konke ukuhlola: efundekayo, ecacile, ehlelekile futhi esemugqeni.', 15, $poster,
                    [['key' => 'roles', 'roles' => ['headline', 'body', 'cta']], ['key' => 'hierarchy'], ['key' => 'contrast'], ['key' => 'colours', 'max' => 4], ['key' => 'aligned', 'min' => 3], ['key' => 'inside']], ['background' => '#ffffff', 'elements' => []],
                    ['background' => '#ffffff', 'elements' => [$rect('band', 0, 0, 600, 260, '#3bb273'), $txt('h', 48, 80, 504, 100, '#17202d', 'Spring Market', 60, 'headline', true), $txt('b', 48, 320, 504, 100, '#17202d', 'Food, music and games for everyone', 24, 'body'), $txt('c', 48, 640, 400, 60, '#17202d', 'Saturday 10am, the park', 28, 'cta', true)]],
                    [$step('Plan the parts: headline, details and the call to action.', 'Hlela izingxenye: isihloko, imininingwane nesimemo sokwenza.', 'What, when and where.', 'Ini, nini futhi kuphi.'), $step('Check every principle: contrast, size, colours and alignment.', 'Hlola yonke imigomo: ukuhluka kwemibala, ubukhulu, imibala nokuhleleka.', 'Press Check to see which one still needs work.', 'Cindezela u-Check ukuze ubone ukuthi yikuphi okusadinga umsebenzi.')]],
            ]],
        ];

        foreach ($levels as $number => [$name, $challenges]) {
            $level = SkillLevel::query()->firstOrCreate(['skill_id' => $skill->id, 'number' => $number], ['name' => $name]);
            foreach ($challenges as $i => [$en, $zu, $briefEn, $briefZu, $minutes, $scene, $tests, $start, $solution, $steps]) {
                if (! $engine->check($scene, $solution, $tests)['passed']) {
                    throw new RuntimeException("Design seed “{$en}”: the reference design does not pass.");
                }
                $existing = Challenge::query()->where('skill_level_id', $level->id)->where('title->en', $en)->first();
                if ($existing !== null && $existing->source === 'hq') {
                    continue;
                }
                Challenge::query()->updateOrCreate(['skill_level_id' => $level->id, 'title->en' => $en], [
                    'skill_level_id' => $level->id, 'position' => $i + 1, 'title' => $t($en, $zu), 'brief' => $t($briefEn, $briefZu), 'scene' => $scene, 'parts' => [], 'tests' => $tests,
                    'steps' => $steps, 'start' => $start, 'solution' => $solution, 'minutes' => $minutes, 'status' => 'published', 'engine' => 'design',
                ]);
            }
        }
    }
}
