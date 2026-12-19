<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\SparkCard;
use Illuminate\Database\Seeder;

/** Built-in Spark Cards (Sprint 7D): three per strength area. Idempotent. */
class SparkCardSeeder extends Seeder
{
    /** @var list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string}> area, icon, prompt en, prompt zu, noticed en, noticed zu */
    private const CARDS = [
        ['thinking', '🔢', 'This week, did {name} count things for fun (steps, birds, sweets)?', 'Kuleli sonto, ingabe u-{name} ubale izinto ngokuzijabulisa (izitebhisi, izinyoni, amaswidi)?', 'Counted things for fun', 'Ubale izinto ngokuzijabulisa'],
        ['thinking', '🧩', 'This week, did {name} finish a puzzle or a sorting game?', 'Kuleli sonto, ingabe u-{name} uqede imfumbe noma umdlalo wokuhlunga?', 'Did a puzzle or sorting game', 'Wenze imfumbe noma umdlalo wokuhlunga'],
        ['thinking', '❓', 'This week, did {name} ask lots of “why” or “how” questions?', 'Kuleli sonto, ingabe u-{name} ubuze imibuzo eminingi ethi “kungani” noma “kanjani”?', 'Asked lots of why and how questions', 'Ubuze imibuzo eminingi ethi kungani nethi kanjani'],
        ['making', '🧱', 'This week, did {name} build with blocks, boxes or sand?', 'Kuleli sonto, ingabe u-{name} wakhe ngamabhulokhi, amabhokisi noma ngesihlabathi?', 'Built with blocks, boxes or sand', 'Wakhe ngamabhulokhi, amabhokisi noma ngesihlabathi'],
        ['making', '🔧', 'This week, did {name} try to fix or take apart a toy?', 'Kuleli sonto, ingabe u-{name} uzame ukulungisa noma ukuqaqa ithoyizi?', 'Tried to fix or take apart a toy', 'Uzame ukulungisa noma ukuqaqa ithoyizi'],
        ['making', '✂️', 'This week, did {name} cut, stick or fold paper to make something?', 'Kuleli sonto, ingabe u-{name} usike, wanamathisela noma wagoqa iphepha ukuze enze okuthile?', 'Made something from paper', 'Wenze okuthile ngephepha'],
        ['creating', '🎨', 'This week, did {name} draw, paint or colour in?', 'Kuleli sonto, ingabe u-{name} udwebile, wapenda noma wafaka imibala?', 'Drew, painted or coloured', 'Udwebile, wapenda noma wafaka imibala'],
        ['creating', '🎵', 'This week, did {name} sing, dance or make music?', 'Kuleli sonto, ingabe u-{name} ucule, wadansa noma wenza umculo?', 'Sang, danced or made music', 'Ucule, wadansa noma wenza umculo'],
        ['creating', '📖', 'This week, did {name} make up a story or play pretend?', 'Kuleli sonto, ingabe u-{name} uqambe indaba noma wadlala umdlalo wokuzenzisa?', 'Made up a story or played pretend', 'Uqambe indaba noma wadlala ngokuzenzisa'],
        ['people', '🤗', 'This week, did {name} help someone or share without being asked?', 'Kuleli sonto, ingabe u-{name} usize othile noma wabelana engacelwanga?', 'Helped or shared without being asked', 'Usizile noma wabelana engacelwanga'],
        ['people', '🧸', 'This week, did {name} look after a toy, a pet or a younger child?', 'Kuleli sonto, ingabe u-{name} unakekele ithoyizi, isilwane noma ingane encane?', 'Looked after a toy, pet or younger child', 'Unakekele ithoyizi, isilwane noma ingane encane'],
        ['people', '💬', 'This week, did {name} talk about how they or someone else felt?', 'Kuleli sonto, ingabe u-{name} ukhulume ngokuthi yena noma omunye uzizwa kanjani?', 'Talked about feelings', 'Ukhulume ngemizwa'],
        ['nature', '🐞', 'This week, did {name} watch insects, birds or animals closely?', 'Kuleli sonto, ingabe u-{name} ubukisise izinambuzane, izinyoni noma izilwane?', 'Watched insects, birds or animals', 'Ubukile izinambuzane, izinyoni noma izilwane'],
        ['nature', '🌱', 'This week, did {name} help with plants or the garden?', 'Kuleli sonto, ingabe u-{name} usize ngezitshalo noma engadini?', 'Helped with plants or the garden', 'Usize ngezitshalo noma engadini'],
        ['nature', '🌧️', 'This week, did {name} ask about the weather, the sky or the stars?', 'Kuleli sonto, ingabe u-{name} ubuze ngesimo sezulu, isibhakabhaka noma izinkanyezi?', 'Asked about the weather, sky or stars', 'Ubuze ngesimo sezulu, isibhakabhaka noma izinkanyezi'],
        ['leading', '📋', 'This week, did {name} organise a game or explain the rules to others?', 'Kuleli sonto, ingabe u-{name} uhlele umdlalo noma wachazela abanye imithetho?', 'Organised a game or explained the rules', 'Uhlele umdlalo noma wachaza imithetho'],
        ['leading', '🛒', 'This week, did {name} help choose or plan something (food, an outing)?', 'Kuleli sonto, ingabe u-{name} usize ukukhetha noma ukuhlela okuthile (ukudla, uhambo)?', 'Helped choose or plan something', 'Usize ukukhetha noma ukuhlela okuthile'],
        ['leading', '🧹', 'This week, did {name} tidy up or sort things into their places?', 'Kuleli sonto, ingabe u-{name} uhlanzile noma wabeka izinto ezindaweni zazo?', 'Tidied up or sorted things', 'Uhlanzile noma wabeka izinto ezindaweni zazo'],
    ];

    public function run(): void
    {
        foreach (self::CARDS as [$area, $icon, $en, $zu, $nEn, $nZu]) {
            if (! SparkCard::query()->where('prompt->en', $en)->exists()) {
                SparkCard::create(['area' => $area, 'icon' => $icon, 'prompt' => ['en' => $en, 'zu' => $zu], 'noticed' => ['en' => $nEn, 'zu' => $nZu], 'status' => 'published', 'source' => 'builtin']);
            }
        }
    }
}
