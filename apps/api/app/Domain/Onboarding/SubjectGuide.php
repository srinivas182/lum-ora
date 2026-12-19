<?php

declare(strict_types=1);

namespace App\Domain\Onboarding;

/** "What is this subject?" for the Grade 10–12 choice (§5.1, step 3). */
final class SubjectGuide
{
    private const ABOUT = [
        'MATH' => 'Algebra, functions, geometry, trigonometry and statistics. Needed for most science, engineering and commerce degrees.',
        'MATH_LIT' => 'Maths for everyday life: budgets, tax, maps, measurement and data. Good if you are not heading into science or engineering.',
        'TECH_MATH' => 'Maths for technical careers and trades, taken with Technical Sciences at technical schools.',
        'PHYS_SCI' => 'Physics and chemistry: forces, electricity, matter and reactions. Pairs with Mathematics.',
        'LIFE_SCI' => 'Biology: cells, the human body, plants, genetics, evolution and ecosystems.',
        'TECH_SCI' => 'Applied physics and chemistry for technical schools, taken with Technical Mathematics.',
        'ACCOUNTING' => 'Recording, analysing and reporting the finances of a business.',
        'BUSINESS' => 'How businesses start, run and grow: management, marketing and the economy around them.',
        'ECONOMICS' => 'How countries, markets and money work: supply and demand, growth, inflation and trade.',
        'GEOGRAPHY' => 'Climate, landforms, settlements, development and map work.',
        'HISTORY' => 'How the past shaped South Africa and the world, using sources and arguments.',
        'CAT' => 'Computer Applications Technology: using software, spreadsheets, databases and the internet well.',
        'IT' => 'Information Technology: programming, databases and how computer systems work.',
        'TOURISM' => 'Travel, attractions, customer care and the tourism industry in South Africa.',
        'CONSUMER' => 'Food, clothing, housing and being a smart consumer; includes practical work.',
        'HOSPITALITY' => 'Food preparation, service and running hospitality businesses; includes practical work.',
        'AGRI_TECH' => 'The technology of farming: machinery, structures, irrigation and energy on the farm.',
        'AGRI_MGMT' => 'Running a farm as a business: planning, finance, marketing and production.',
        'CIVIL_TECH' => 'Building and construction: materials, drawings and civil services; includes practical work.',
        'ELEC_TECH' => 'Electrical and electronic systems: circuits, wiring and digital electronics; includes practical work.',
        'MECH_TECH' => 'Machines, tools and manufacturing: fitting, welding and automotive work; includes practical work.',
        'MARITIME_ECON' => 'The economics of shipping, ports and trade by sea.',
        'AGRI_SCI' => 'Soil, plants, animals and the science of farming.',
        'EGD' => 'Engineering Graphics and Design: technical drawing and design by hand and on computer.',
        'VISUAL_ARTS' => 'Making and studying art: drawing, painting, sculpture and art history.',
        'DRAMATIC_ARTS' => 'Acting, theatre-making and the history of performance.',
        'MUSIC' => 'Music theory, history and performing on an instrument or voice.',
        'DANCE' => 'Dance technique, choreography and dance history.',
        'DESIGN' => 'Design thinking and making across products, visual communication and the environment.',
        'RELIGION' => 'The world’s religions and how they shape people and societies (not religious instruction).',
        'MARINE_SCI' => 'Oceans, coasts and marine life around South Africa.',
        'NAUTICAL_SCI' => 'Navigation, ships and seamanship.',
        'SPORT_SCI' => 'How the body moves and trains, sports coaching and the sport industry.',
    ];

    public static function about(string $code): ?string
    {
        return self::ABOUT[$code] ?? null;
    }
}
