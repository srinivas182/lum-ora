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
        return [self::civilEngineer(), self::nurse(), self::softwareDeveloper()];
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

    /** @return array<string, mixed> */
    private static function nurse(): array
    {
        return [
            'key' => 'nurse-community-clinic',
            'career' => 'registered-nurse-community-health',
            'title' => ['en' => 'A day as a clinic nurse', 'zu' => 'Usuku njengomhlengikazi womtholampilo'],
            'summary' => ['en' => 'Run the morning at a busy community clinic: decide who is seen first, and help patients understand their care.', 'zu' => 'Phatha ekuseni emtholampilo womphakathi omatasa: nquma ukuthi ubani obonwa kuqala, usize iziguli ziqonde ukunakekelwa kwazo.'],
            'worlds' => ['rising', 'future'],
            'minutes' => 15,
            'outfit' => ['top' => 'lab-coat'],
            'scenes' => [
                ['kind' => 'narrate', 'place' => ['en' => 'Community clinic · 07:00'], 'text' => ['en' => 'You put on your coat and check the clinic is ready: clean beds, the medicine fridge at the right temperature, and the blood-pressure machine charged. Outside, the queue is already long. Community nurses care for whole neighbourhoods: babies, older people, and everyone in between.']],
                ['kind' => 'decide', 'place' => ['en' => 'The waiting room · 07:30'], 'text' => ['en' => 'Three people arrive at once: a man with a small cut on his hand, a mother whose baby has had a high fever and is very sleepy, and a woman here to collect her monthly medicine. Who do you see first?'],
                    'options' => [
                        ['text' => ['en' => 'The man with the cut: it’s quick.'], 'feedback' => ['en' => 'Quick jobs are tempting, but nurses use triage: the person in the most danger goes first. A very sleepy baby with a high fever could be seriously ill, so the baby is seen first.'], 'best' => false],
                        ['text' => ['en' => 'The baby with the fever.'], 'feedback' => ['en' => 'Yes. That’s triage: a high fever with a baby who is hard to wake is a danger sign. You check the baby right away, and the others wait safely.'], 'best' => true],
                        ['text' => ['en' => 'Whoever arrived first.'], 'feedback' => ['en' => 'First come, first served feels fair, but in health care it can put lives at risk. Nurses see the sickest person first. It’s called triage.'], 'best' => false],
                    ]],
                ['kind' => 'roleplay', 'place' => ['en' => 'Consulting room · 08:00'],
                    'character' => ['name' => 'Mama Zanele', 'role' => ['en' => 'Mother of baby Lwazi'], 'icon' => '👩🏾‍🍼'],
                    'persona' => 'Mama Zanele is a worried young mother. Her baby Lwazi (8 months) has had a fever since last night and is very sleepy. She is scared and talks quickly. She calms down when the nurse speaks kindly, explains what they are checking, and tells her what happens next.',
                    'goal' => 'The learner calms the mother kindly, asks at least one useful question (e.g. how long the fever has lasted, whether the baby is drinking, any rash or fits) and explains a next step (e.g. checking temperature and breathing, or that a doctor or ambulance will see the baby urgently).',
                    'opening' => ['en' => 'Sister, please help! Lwazi has been hot all night and now he won’t wake up properly. What’s wrong with him?'],
                    'scripted' => [
                        ['en' => 'Okay… okay. He started getting hot last night. He only drank a little milk this morning.'],
                        ['en' => 'Thank you for explaining. What happens now? Will he be alright?'],
                        ['en' => 'Thank you, Sister. I feel better knowing what’s happening. I’ll stay right here with him.'],
                    ],
                    'turns' => 4],
                ['kind' => 'decide', 'place' => ['en' => 'Medicine room · 10:00'], 'text' => ['en' => 'A child weighs 20 kg. The medicine’s dose is 15 mg for every kilogram of body weight. How much medicine should the child get?'],
                    'options' => [
                        ['text' => ['en' => '35 mg'], 'feedback' => ['en' => 'That adds the numbers. A dose “per kilogram” means you multiply: 15 mg × 20 kg = 300 mg.'], 'best' => false],
                        ['text' => ['en' => '300 mg'], 'feedback' => ['en' => 'Correct: 15 × 20 = 300 mg. Nurses always double-check doses, often with a second nurse, because a mistake with medicine can be dangerous.'], 'best' => true],
                        ['text' => ['en' => '150 mg'], 'feedback' => ['en' => 'Not quite: that would be for a 10 kg child. For 20 kg it’s 15 × 20 = 300 mg. Always check the weight you are using.'], 'best' => false],
                    ]],
                ['kind' => 'roleplay', 'place' => ['en' => 'Chronic care room · 11:30'],
                    'character' => ['name' => 'Tat’ uMthembu', 'role' => ['en' => 'Patient collecting blood-pressure tablets'], 'icon' => '👴🏾'],
                    'persona' => 'Tat’ uMthembu is a friendly 68-year-old man who collects blood-pressure tablets every month. He admits he sometimes skips them when he feels fine, and he does not understand why he needs them when nothing hurts. He respects a nurse who explains simply and kindly, without scolding.',
                    'goal' => 'The learner explains simply why blood-pressure tablets must be taken every day even when he feels well (high blood pressure has no symptoms but can cause a stroke or heart problems) and suggests one practical way to remember (e.g. same time every day, with breakfast, a reminder or a pill box).',
                    'opening' => ['en' => 'Morning, nurse. Here’s my card for the tablets. Between you and me, I don’t take them every day. I feel fine, so why must I?'],
                    'scripted' => [
                        ['en' => 'Hmm. But nothing hurts. How can it be bad if I can’t feel it?'],
                        ['en' => 'I see. But I forget sometimes. Any ideas how to remember?'],
                        ['en' => 'That I can do. Thank you, nurse, you explained it better than anyone before.'],
                    ],
                    'turns' => 4],
                ['kind' => 'narrate', 'place' => ['en' => 'Clinic office · 15:30'], 'text' => ['en' => 'You write up your notes. Baby Lwazi went to the hospital by ambulance and is getting treatment. Tat’ uMthembu promised to take his tablets with breakfast. Nurses use science, careful maths and kindness every day, and to become a registered nurse in South Africa you study a four-year nursing degree or diploma.']],
                ['kind' => 'reflect', 'text' => ['en' => 'Which moment today mattered most to you, and why?']],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function softwareDeveloper(): array
    {
        return [
            'key' => 'software-developer-booking-app',
            'career' => 'software-developer',
            'title' => ['en' => 'A day as a software developer', 'zu' => 'Usuku njengonjiniyela wesofthiwe'],
            'summary' => ['en' => 'Build a booking app so patients can book a clinic visit by phone instead of queuing for hours.', 'zu' => 'Yakha uhlelo lokubhuka ukuze iziguli zibhuke ukuvakashela umtholampilo ngocingo esikhundleni sokulinda amahora.'],
            'worlds' => ['rising', 'future'],
            'minutes' => 15,
            'outfit' => ['held' => 'laptop'],
            'scenes' => [
                ['kind' => 'narrate', 'place' => ['en' => 'Team stand-up · 09:00'], 'text' => ['en' => 'You open your laptop and join the team’s morning stand-up: each person says what they did yesterday, what they’ll do today, and what’s blocking them. Your team is building an app so patients can book a time at the clinic instead of queuing from 5 a.m.']],
                ['kind' => 'decide', 'place' => ['en' => 'Planning · 09:30'], 'text' => ['en' => 'Many patients have cheap phones with little data. Which do you build first?'],
                    'options' => [
                        ['text' => ['en' => 'A beautiful app with videos and animations.'], 'feedback' => ['en' => 'It would look great, but videos use lots of data and slow phones would struggle. The people who need it most might not be able to use it.'], 'best' => false],
                        ['text' => ['en' => 'A simple, light version that works on any phone, even by SMS or USSD.'], 'feedback' => ['en' => 'Great thinking. Developers start with the users: a light app (or a USSD menu like *120#) reaches everyone. You can add extras later.'], 'best' => true],
                        ['text' => ['en' => 'Only an iPhone app.'], 'feedback' => ['en' => 'Most South Africans use Android phones, and many use basic phones. Building only for iPhone would leave most patients out.'], 'best' => false],
                    ]],
                ['kind' => 'roleplay', 'place' => ['en' => 'Video call · 11:00'],
                    'character' => ['name' => 'Sister Nkosi', 'role' => ['en' => 'Clinic manager (the client)'], 'icon' => '👩🏽‍⚕️'],
                    'persona' => 'Sister Nkosi manages the clinic and is the client for the app. She is practical and busy. She is not technical and gets impatient with jargon. She worries that older patients will not manage an app and that the clinic will be overbooked.',
                    'goal' => 'The learner asks Sister Nkosi at least one clear question about what she needs (e.g. how many patients per hour, opening times, what older patients use) and explains the plan in plain words, including how patients without smartphones can still book (e.g. SMS/USSD or booking at the front desk).',
                    'opening' => ['en' => 'Hello! I only have ten minutes. Tell me, how will this app help my patients? Half of them are older people with old phones.'],
                    'scripted' => [
                        ['en' => 'Good question. We can see about 12 patients an hour, from 7 until 4. Can the app stop us from getting too many?'],
                        ['en' => 'And my older patients, the ones without smartphones?'],
                        ['en' => 'That makes sense, and you explained it without the computer talk. Let’s try it next month.'],
                    ],
                    'turns' => 4],
                ['kind' => 'decide', 'place' => ['en' => 'Coding · 13:30'], 'text' => ['en' => 'You write the rule that stops overbooking. The clinic sees 12 patients an hour and is open from 07:00 to 16:00. How many booking slots should the app offer in a day?'],
                    'options' => [
                        ['text' => ['en' => '96'], 'feedback' => ['en' => 'That’s 8 hours. From 07:00 to 16:00 is 9 hours, so 9 × 12 = 108. Off-by-one mistakes like this are some of the most common bugs in code!'], 'best' => false],
                        ['text' => ['en' => '108'], 'feedback' => ['en' => 'Yes: 9 hours × 12 = 108 slots. In code you might write slots = hours * patientsPerHour, then test it with real opening times.'], 'best' => true],
                        ['text' => ['en' => '21'], 'feedback' => ['en' => 'That adds the hours and patients. You need to multiply: 9 hours × 12 patients an hour = 108 slots.'], 'best' => false],
                    ]],
                ['kind' => 'roleplay', 'place' => ['en' => 'Bug report · 15:00'],
                    'character' => ['name' => 'Thabo', 'role' => ['en' => 'Tester on your team'], 'icon' => '🧑🏾‍💻'],
                    'persona' => 'Thabo is a friendly tester. He found a bug: two patients can book the same 10:00 slot if they press the button at the same moment. He wants to know how the developer will fix it and how they will check the fix works. He likes clear, step-by-step thinking.',
                    'goal' => 'The learner suggests a sensible way to fix or prevent the double booking (e.g. check the slot is still free before saving, lock the slot, let only one booking per slot) and one way to test it (e.g. try booking the same slot twice at once, write a test).',
                    'opening' => ['en' => 'Hey! Bad news: I booked 10:00 on two phones at exactly the same time and both worked. Now two patients have the same slot. How do we fix it?'],
                    'scripted' => [
                        ['en' => 'Nice idea. But how will we know for sure the fix works?'],
                        ['en' => 'Okay. And what should the second patient see when the slot is taken?'],
                        ['en' => 'Sharp. I’ll write that up as a test and we’ll check it together tomorrow. Good debugging!'],
                    ],
                    'turns' => 4],
                ['kind' => 'narrate', 'place' => ['en' => 'End of the day · 17:00'], 'text' => ['en' => 'You push your code, and the team reviews it. Software developers solve problems with logic and maths, but most of the job is understanding people: users, clients and teammates. Many study computer science, IT or software engineering, and some start with a short coding course or a learnership.']],
                ['kind' => 'reflect', 'text' => ['en' => 'If you could build one app to help your community, what would it do?']],
            ],
        ];
    }
}
