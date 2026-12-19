<?php

declare(strict_types=1);

namespace App\Domain\Content;

use App\Models\Topic;
use Database\Seeders\CurriculumSeeder;

/**
 * Prompts for generating and reviewing content (S3-9, S3-10). Built from the
 * topic, its outcomes, the grade and the age world's tone guide. No learner
 * data is ever included.
 */
final class ContentPrompts
{
    public const TONE = [
        'little' => 'Ages 4–7 (Little Builders). Very short sentences, everyday words, one idea at a time, picture-like descriptions, counting things a South African child sees at home (oranges, taxis, chickens, mielies). Warm and playful.',
        'rising' => 'Ages 8–13 (Rising Builders). Clear and friendly, short paragraphs, real South African examples (rand prices, spaza shops, soccer, braais, local places). Encouraging, never babyish.',
        'future' => 'Ages 14–18 (Future Builders). Direct and respectful, like a good tutor. Exam-relevant (CAPS assessment style), South African contexts, precise terms.',
    ];

    public static function world(Topic $topic): string
    {
        $age = (int) ($topic->grade->typical_age ?? 10);

        return $age <= 7 ? 'little' : ($age <= 13 ? 'rising' : 'future');
    }

    public static function languageName(string $code): string
    {
        return CurriculumSeeder::LANGUAGES[$code] ?? 'English';
    }

    public function system(Topic $topic, string $language): string
    {
        $tone = self::TONE[self::world($topic)];
        $lang = self::languageName($language);

        return <<<TXT
            You write learning content for Lumora, a South African learning app that follows CAPS.
            Write in {$lang}. {$tone}
            Be accurate above all. Every answer must be correct and every worked step must follow from the one before.
            Use South African conventions: rand (R), metric units, decimal comma is acceptable but write numbers in check expressions with a dot.
            Never mention points, levels, XP or streaks. Never include personal data, brands, real people or links.
            Reply with JSON only.
            TXT;
    }

    public function context(Topic $topic): string
    {
        $outcomes = $topic->outcomes->pluck('statement')->map(fn (string $o): string => "- {$o}")->implode("\n");

        return "Subject: {$topic->subject->name}\nGrade: {$topic->grade->name}\nTerm {$topic->term} topic: {$topic->title}\n"
            .($topic->summary ? "Summary: {$topic->summary}\n" : '')
            .($outcomes !== '' ? "Learning outcomes:\n{$outcomes}\n" : '');
    }

    public function explanation(Topic $topic): string
    {
        return $this->context($topic).<<<'TXT'

            Write ONE short explanation ("teach card") for this topic, the kind a learner reads in under two minutes before practising.
            JSON: {"title": "...", "paragraphs": ["..."] (2–5 short paragraphs), "key_terms": [{"term": "...", "meaning": "..."}] (0–5),
            "read_aloud": "the same explanation written to be read aloud", "diagram_svg": "optional simple SVG (viewBox, shapes and text only, no scripts or links), or omit"}
            TXT;
    }

    public function workedExamples(Topic $topic, int $count): string
    {
        return $this->context($topic).<<<TXT

            Write {$count} different worked examples, from easier to harder.
            JSON: {"items": [{"problem": "...", "steps": [{"text": "...", "read_aloud": "..."}] (2–6 steps), "answer": "...",
            "check_expression": "arithmetic that gives the numeric answer, using only numbers + - * / ^ % and brackets, or omit if the answer is not a number"}]}
            TXT;
    }

    /** @param  list<string>  $avoid  stems already in the bank */
    public function practice(Topic $topic, int $difficulty, int $count, array $avoid): string
    {
        $level = [1 => 'very easy: one step, recall', 2 => 'easy: one or two steps', 3 => 'standard CAPS level for this grade', 4 => 'harder: several steps or applying to a new context', 5 => 'challenge: reasoning or problem solving, still within the grade'][$difficulty];
        $avoidText = $avoid === [] ? '' : "\nDo not repeat these existing questions:\n- ".implode("\n- ", array_slice($avoid, 0, 30));

        return $this->context($topic).<<<TXT

            Write {$count} different practice questions at difficulty {$difficulty} of 5 ({$level}).
            Use a mix of these formats, choosing what suits the subject and the question (not only multiple choice):
            - "multiple_choice": "options": [{"id": "a", "text": "..."}] (4), "correct": "a"
            - "numeric": "answer": "number or fraction", "tolerance": 0
            - "picture_choice": "options": [{"id": "a", "text": "label", "image_svg": "optional small SVG, shapes and text only"}], "correct": "a" or ["a", "c"]
            - "drag_drop" with "mode": "order": "items": [{"id", "text"}] (3–6), "correct_order": [ids]
            - "drag_drop" with "mode": "sort": "items": [{"id", "text"}], "buckets": [{"id", "label"}] (2–3), "correct": {"itemId": "bucketId"}
            - "match": "left": [{"id", "text"}], "right": [{"id", "text"}] (3–5 each), "pairs": {"leftId": "rightId"}
            - "build": "parts": [{"id", "text"}] (include 1–3 extra parts), "answer": [part ids in order]
            - "number_line": "min", "max", "step" (at most 40 marks), "answer": number
            - "fraction_bars": "denominator": parts in the bar (2–24), "answer": {"numerator", "denominator"}
            Every question: {"stem": "...", "interaction": "...", <format fields>, "solution": ["short step", "..."],
            "check_expression": "arithmetic giving the correct value (numbers + - * / ^ % and brackets); required for numeric, number_line and fraction_bars in Mathematics; omit when the answer is not a number",
            "bloom": "recall" | "apply" | "reason", "estimated_seconds": number, "calculator": true if a calculator is allowed,
            "misconceptions": {"optionId or reversed or complement or numeric": "one short, kind sentence for the learner about the likely mistake, e.g. A bigger bottom number means smaller pieces."}, "skills": ["..."], "read_aloud": "the question as it should be read aloud"}
            Reply as {"items": [ ... ]}.{$avoidText}
            TXT;
    }

    public function reviewSystem(): string
    {
        return <<<'TXT'
            You are a strict reviewer of children's learning content for South Africa's CAPS curriculum. Check the item carefully; solve every question yourself.
            Score each criterion from 1 to 5:
            accuracy (facts, answer key and every step are correct; for multiple choice exactly one option is right),
            caps_alignment (fits the subject, grade and topic),
            age_appropriate (language and difficulty suit the age world),
            language (clear, correct grammar and spelling in the target language),
            bias (5 = free of stereotypes and exclusion).
            Also say whether it is safe for children (no violence, sexual content, self-harm, hate, dangerous activities or personal data).
            Reply with JSON only: {"accuracy": n, "caps_alignment": n, "age_appropriate": n, "language": n, "bias": n, "safe": true|false, "problems": ["..."]}
            TXT;
    }
}
