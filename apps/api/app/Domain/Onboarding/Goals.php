<?php

declare(strict_types=1);

namespace App\Domain\Onboarding;

/**
 * Goal choices per audience (S3, onboarding step 5). Keys are stored; labels
 * live here and in the clients' i18n. Never framed as points or targets.
 */
final class Goals
{
    /** @var array<string, array{max: int, options: array<string, string>}> */
    public const SETS = [
        // Ages 1–3, chosen by the parent.
        'early' => ['max' => 2, 'options' => [
            'talk_more' => 'Talk and sing more', 'count' => 'Counting', 'colours_shapes' => 'Colours and shapes',
            'listening' => 'Listening to stories', 'fine_motor' => 'Drawing and building',
        ]],
        // Ages 4–7: "What do you love?" with pictures.
        'little' => ['max' => 3, 'options' => [
            'stories' => 'Stories', 'counting' => 'Counting', 'shapes' => 'Shapes', 'animals' => 'Animals',
            'drawing' => 'Drawing', 'music' => 'Music',
        ]],
        'rising' => ['max' => 3, 'options' => [
            'maths_better' => 'Do better in Maths', 'reading' => 'Read more', 'science' => 'Explore science',
            'homework' => 'Get homework done', 'tests' => 'Feel ready for tests', 'curious' => 'Learn new things',
        ]],
        'future' => ['max' => 3, 'options' => [
            'marks' => 'Improve my marks', 'exams' => 'Prepare for exams', 'study_habits' => 'Build study habits',
            'catch_up' => 'Catch up on gaps', 'university' => 'Get into university or college', 'career' => 'Explore careers',
        ]],
    ];

    public static function setFor(string $world, bool $early): string
    {
        return $early ? 'early' : $world;
    }
}
