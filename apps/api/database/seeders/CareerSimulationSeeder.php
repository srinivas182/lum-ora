<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Career simulations (Sprint 13B): a day in the job as scenes. Scripts are
 * working drafts for Lumora to approve. Role-play characters talk through the
 * AI with a fixed persona and goal; their scripted lines are used when no AI
 * provider is set up. Seeded simulations start published; HQ can unpublish.
 */
class CareerSimulationSeeder extends Seeder
{
    /** @return list<array<string, mixed>> */
    public static function simulations(): array
    {
        return [self::civilEngineer()];
    }

    public function run(): void
    {
        foreach (self::simulations() as $i => $sim) {
            $existing = DB::table('career_simulations')->where('key', $sim['key'])->first();
            if ($existing !== null && $existing->source === 'hq') {
                continue;
            }
            $career = DB::table('careers')->where('slug', $sim['career'])->value('id');
            $values = [
                'career_id' => $career, 'title' => json_encode($sim['title']), 'summary' => json_encode($sim['summary']), 'worlds' => json_encode($sim['worlds']),
                'minutes' => $sim['minutes'], 'outfit' => json_encode($sim['outfit']), 'scenes' => json_encode($sim['scenes']), 'sort' => $i * 10, 'updated_at' => now(),
            ];
            if ($existing === null) {
                DB::table('career_simulations')->insert($values + ['key' => $sim['key'], 'status' => 'published', 'source' => 'seeded', 'created_at' => now()]);
            } else {
                DB::table('career_simulations')->where('id', $existing->id)->update($values);
            }
        }
    }

    /** @return array<string, mixed> */
    private static function civilEngineer(): array
    {
        return [
            'key' => 'civil-engineer-footbridge',
            'career' => 'civil-engineer',
            'title' => ['en' => 'A day as a civil engineer', 'zu' => 'Usuku njengonjiniyela wezakhiwo'],
            'summary' => ['en' => 'Build a footbridge so learners can cross a stream safely after the rains.', 'zu' => 'Yakha ibhuloho labahamba ngezinyawo ukuze abafundi bawele umfudlana ngokuphepha emva kwezimvula.'],
            'worlds' => ['rising', 'future'],
            'minutes' => 15,
            'outfit' => ['top' => 'hi-vis', 'headwear' => 'hard-hat'],
            'scenes' => [
                ['kind' => 'narrate', 'place' => ['en' => 'Site office · 06:45'], 'text' => ['en' => 'You put on your hard hat and hi-vis vest. Your team is building a footbridge over a stream. When it rains, the stream floods and learners wade through it to get to school. The bridge must be safe, strong and ready before the summer storms.']],
                ['kind' => 'decide', 'place' => ['en' => 'At the stream · 07:15'], 'text' => ['en' => 'It rained hard last night. The stream is high and the ground by the bridge base is soft. A concrete truck is booked for 09:00 to pour the foundation. What do you do?'],
                    'options' => [
                        ['text' => ['en' => 'Pour the concrete anyway: we can’t lose a day.'], 'feedback' => ['en' => 'Engineers feel that pressure too. But concrete poured into soft, wet ground can crack or sink. A foundation is very hard to fix later, so most engineers would wait and check.'], 'best' => false],
                        ['text' => ['en' => 'Test the soil and check the forecast, then decide.'], 'feedback' => ['en' => 'That’s what a careful engineer does. You push a soil probe into the ground, read the weather report, and decide with facts instead of guesses.'], 'best' => true],
                        ['text' => ['en' => 'Let the crew vote on it.'], 'feedback' => ['en' => 'Listening to the crew is good: they know the site. But the engineer signs off on safety, so you still need to check the soil yourself and make the call.'], 'best' => false],
                    ]],
                ['kind' => 'roleplay', 'place' => ['en' => 'By the concrete truck · 08:30'],
                    'character' => ['name' => 'Bra Sipho', 'role' => ['en' => 'Site foreman'], 'icon' => '👷🏾‍♂️'],
                    'persona' => 'Bra Sipho is the site foreman: friendly, experienced, a bit impatient. He has booked the concrete truck and worries the crew will lose a day of work. He respects engineers who explain their reasons clearly and offer a plan.',
                    'goal' => 'The learner explains why the pour should wait (soft wet ground, safety of the foundation) and suggests a plan for the crew today, e.g. move the pour and do other work such as building formwork or the fence.',
                    'opening' => ['en' => 'Morning, engineer! The truck is here at nine. We pour today, yes? The guys want to get going.'],
                    'scripted' => [
                        ['en' => 'Hmm. Soft ground, you say? Tell me what could go wrong if we pour now.'],
                        ['en' => 'Okay, I hear you. But what do my guys do today if there’s no pour?'],
                        ['en' => 'That works. I’ll call the concrete people and move the truck to Thursday. Good thinking, engineer.'],
                    ],
                    'turns' => 4],
                ['kind' => 'decide', 'place' => ['en' => 'Site office · 10:30'], 'text' => ['en' => 'Back in the office you check the design. The bridge deck is 2 metres wide and 10 metres long. The design code says it must carry a crowd of 5 kN on every square metre. What total crowd load must the deck carry?'],
                    'options' => [
                        ['text' => ['en' => '50 kN'], 'feedback' => ['en' => 'Close! 5 × 10 = 50 kN is the load for a deck 1 metre wide. This deck is 2 metres wide, so it’s 5 × 2 × 10 = 100 kN.'], 'best' => false],
                        ['text' => ['en' => '100 kN'], 'feedback' => ['en' => 'Yes! Area = 2 × 10 = 20 m², and 20 × 5 kN = 100 kN. That’s roughly the weight of 140 learners on the bridge at once. Engineers then add a safety factor on top.'], 'best' => true],
                        ['text' => ['en' => '17 kN'], 'feedback' => ['en' => 'Not quite: that adds the numbers instead of multiplying. Load = load per square metre × area = 5 × (2 × 10) = 100 kN.'], 'best' => false],
                    ]],
                ['kind' => 'roleplay', 'place' => ['en' => 'School gate · 13:00'],
                    'character' => ['name' => 'Mrs Mokoena', 'role' => ['en' => 'School principal'], 'icon' => '👩🏾‍🏫'],
                    'persona' => 'Mrs Mokoena is the principal of the primary school next to the stream. She is kind but worried: children walk past the building site every day, and some try to cross the stream when it is high. She wants to know how the children will be kept safe while the bridge is being built and when it will be ready.',
                    'goal' => 'The learner explains at least one concrete safety measure for the children during construction (e.g. fencing the site, a safe temporary crossing, a crossing guard, warning signs, working outside school times) and roughly when the bridge will be ready.',
                    'opening' => ['en' => 'Good afternoon. I’m glad you came. My learners walk right past your site every morning. How will you keep them safe until the bridge is finished?'],
                    'scripted' => [
                        ['en' => 'That helps. And what about the days when the stream is high? Some children still try to cross.'],
                        ['en' => 'Thank you. When do you think the bridge will be ready? The parents keep asking me.'],
                        ['en' => 'Wonderful. I’ll tell the parents at our meeting. Thank you for explaining it so clearly.'],
                    ],
                    'turns' => 4],
                ['kind' => 'narrate', 'place' => ['en' => 'Site office · 16:30'], 'text' => ['en' => 'You write today’s site diary: the pour moved to Thursday after a soil check, the design load checked, and a safety plan agreed with the school. Civil engineers do this every day: they solve problems with maths and science, and they talk to people. In six weeks, the first learners will walk across your bridge with dry feet.']],
                ['kind' => 'reflect', 'text' => ['en' => 'What part of today would you most like to do again, and why?']],
            ],
        ];
    }
}
