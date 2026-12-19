<?php

declare(strict_types=1);

namespace App\Domain\Content;

use App\Domain\Ai\AiException;
use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiRequest;
use App\Domain\Ai\AiResponse;
use App\Domain\Platform\PlatformSettings;
use App\Jobs\RegenerateContentItem;
use App\Models\ContentCheck;
use App\Models\ContentItem;
use App\Models\ContentJob;
use App\Models\ContentVersion;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The fully automatic content engine (S3-9).
 *
 * generate → schema → maths verify → moderation → second-model review →
 * publish. A failing item is regenerated with the problems as feedback up to
 * three times, then left as a draft for HQ. Learners only ever get published
 * versions. Bulk work stops at the monthly AI budget.
 */
final class ContentEngine
{
    public const MAX_ATTEMPTS = 3;

    public const WORKED_EXAMPLES = 2;

    private const BATCH = 8;

    public function __construct(
        private readonly AiGateway $ai,
        private readonly ContentSchema $schema,
        private readonly MathsVerifier $maths,
        private readonly Moderation $moderation,
        private readonly ContentPrompts $prompts,
        private readonly PlatformSettings $settings,
    ) {}

    public function withinBudget(): bool
    {
        return $this->ai->monthSpendUsd() < $this->settings->int('ai_monthly_budget_usd');
    }

    /**
     * What a topic still needs in one language.
     *
     * @return array{explanation: int, worked_example: int, practice: array<int, int>}
     */
    public function needs(Topic $topic, string $language): array
    {
        $have = ContentItem::query()->where('topic_id', $topic->id)->where('language', $language)->whereIn('status', ['published', 'checking'])
            ->selectRaw('type, difficulty, count(*) as n')->groupBy('type', 'difficulty')->get();
        $count = fn (string $type, ?int $d = null): int => (int) $have->filter(fn ($r): bool => $r->getAttribute('type') === $type && ($d === null || (int) $r->getAttribute('difficulty') === $d))->sum('n');

        $perLevel = (int) ceil($this->settings->int('content_items_per_topic') / 5);
        $practice = [];
        foreach (range(1, 5) as $d) {
            $practice[$d] = max(0, $perLevel - $count('practice_item', $d));
        }

        return [
            'explanation' => max(0, 1 - $count('explanation')),
            'worked_example' => max(0, self::WORKED_EXAMPLES - $count('worked_example')),
            'practice' => $practice,
        ];
    }

    /** Runs a bulk job: fills whatever the topic is missing. */
    public function fill(ContentJob $job): void
    {
        $topic = Topic::query()->with(['grade', 'subject', 'outcomes'])->findOrFail($job->topic_id);
        $job->update(['status' => 'running']);
        $needs = $this->needs($topic, $job->language);
        $job->update(['requested' => $needs['explanation'] + $needs['worked_example'] + array_sum($needs['practice'])]);

        try {
            $batches = [];
            if ($needs['explanation'] > 0) {
                $batches[] = ['explanation', null, 1];
            }
            if ($needs['worked_example'] > 0) {
                $batches[] = ['worked_example', null, $needs['worked_example']];
            }
            foreach ($needs['practice'] as $d => $n) {
                for (; $n > 0; $n -= self::BATCH) {
                    $batches[] = ['practice_item', $d, min($n, self::BATCH)];
                }
            }

            foreach ($batches as [$type, $difficulty, $count]) {
                if (! $this->withinBudget()) {
                    $job->update(['status' => 'paused', 'note' => 'Paused at the monthly AI budget. It continues next month or when HQ raises the budget.']);

                    return;
                }
                foreach ($this->generate($topic, $type, $job->language, $difficulty, $count) as $item) {
                    $item->status === 'published' ? $job->increment('published') : $job->increment('failed');
                }
            }
            $job->update(['status' => 'done', 'note' => null]);
        } catch (AiException $e) {
            $job->update(['status' => 'failed', 'note' => mb_substr($e->getMessage(), 0, 300)]);
        }
    }

    /**
     * Generates a batch of new items and runs each through the checks.
     *
     * @return list<ContentItem>
     */
    public function generate(Topic $topic, string $type, string $language, ?int $difficulty, int $count, ?int $replaces = null): array
    {
        [$bodies, $prompt, $response] = $this->ask($topic, $type, $language, $difficulty, $count, null);
        $items = [];
        foreach ($bodies as $body) {
            $item = ContentItem::query()->create([
                'topic_id' => $topic->id, 'type' => $type, 'difficulty' => $type === 'practice_item' ? $difficulty : null,
                'language' => $language, 'status' => 'checking', 'source' => 'ai', 'replaces_id' => $replaces,
            ]);
            $this->addVersion($item, $body, $prompt, $response, count($bodies), null);
            $items[] = $this->process($item->refresh(), $topic);
        }

        return $items;
    }

    /** Checks the item's current version; publishes it, regenerates it or leaves it as a draft. */
    public function process(ContentItem $item, ?Topic $topic = null): ContentItem
    {
        $topic ??= Topic::query()->with(['grade', 'subject', 'outcomes'])->findOrFail($item->topic_id);
        while (true) {
            /** @var ContentVersion $version */
            $version = ContentVersion::query()->findOrFail($item->current_version_id);
            $item->increment('attempts');
            $problems = $this->check($item, $version, $topic);
            if ($problems === []) {
                $this->publish($item, $version);

                return $item->refresh();
            }
            if ($item->attempts >= self::MAX_ATTEMPTS || $item->source === 'human' || ! $this->withinBudget()) {
                $item->update(['status' => 'draft']);

                return $item->refresh();
            }
            try {
                [$bodies, $prompt, $response] = $this->ask($topic, $item->type, $item->language, $item->difficulty, 1, $this->feedback($version, $problems));
            } catch (AiException) {
                $item->update(['status' => 'draft']);

                return $item->refresh();
            }
            if ($bodies === []) {
                $item->update(['status' => 'draft']);

                return $item->refresh();
            }
            $this->addVersion($item, $bodies[0], $prompt, $response, 1, null);
            $item->refresh();
        }
    }

    /**
     * Runs the four checks in order and stores each result. Stops at the
     * first failure so a broken item does not cost a review call.
     *
     * @return list<string> problems; empty means it may be published
     */
    public function check(ContentItem $item, ContentVersion $version, Topic $topic): array
    {
        $record = fn (string $check, bool $pass, array $details, ?string $model = null) => ContentCheck::query()->create([
            'content_version_id' => $version->id, 'check' => $check, 'result' => $pass ? 'pass' : 'fail', 'details' => $details, 'model' => $model, 'created_at' => now(),
        ]);
        $body = $version->body;

        $schema = $this->schema->validate($item->type, $body);
        $record('schema', $schema === [], ['problems' => $schema]);
        if ($schema !== []) {
            return $schema;
        }

        // Sprint 4C: a question too close to one already in the topic's bank is rewritten.
        if ($item->type === 'practice_item' && ($twin = $this->duplicateOf($item)) !== null) {
            $record('duplicate', false, ['note' => 'Too close to an existing question.', 'item' => $twin]);

            return ['This question is too close to one already in the bank. Write a different one.'];
        }

        $maths = $this->verifyMaths($item->type, $body, $this->isMaths($topic));
        $record('maths_verify', $maths['pass'], $maths);
        if (! $maths['pass']) {
            return [$maths['note']];
        }

        $moderation = $this->moderation->check($this->text($body));
        $record('moderation', $moderation['pass'], $moderation);
        if (! $moderation['pass']) {
            return ['The moderation check flagged this item.'];
        }

        try {
            $review = $this->review($item, $version, $topic);
        } catch (AiException $e) {
            $record('ai_review', false, ['problems' => [$e->getMessage()]]);

            return ['The review could not run: '.$e->getMessage()];
        }
        $record('ai_review', $review['pass'], $review, $review['model']);

        return $review['pass'] ? [] : ($review['problems'] !== [] ? $review['problems'] : ['The review scored this item below the pass mark.']);
    }

    /**
     * The second-model review, on a different provider from the one that wrote it when another is set up.
     *
     * @return array{pass: bool, scores: array<string, int>, safe: bool, problems: list<string>, model: string, provider: string}
     */
    public function review(ContentItem $item, ContentVersion $version, Topic $topic, ?string $note = null): array
    {
        $other = collect($this->ai->providers())->first(fn (string $p): bool => $p !== $version->provider);
        $message = $this->prompts->context($topic)
            .'Age world: '.ContentPrompts::world($topic).' · Language: '.ContentPrompts::languageName($item->language)."\nType: {$item->type}"
            .($item->difficulty ? " · difficulty {$item->difficulty} of 5" : '')
            .($note !== null ? "\nA learner reported: {$note}" : '')
            ."\n\nItem:\n".json_encode($version->body, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $response = $this->ai->complete(new AiRequest('content_review', $this->prompts->reviewSystem(), [['role' => 'user', 'content' => $message]], maxTokens: 800, json: true, preferProvider: $other));
        $json = $response->json();

        $threshold = $this->settings->int('content_review_threshold');
        $scores = [];
        foreach (['accuracy', 'caps_alignment', 'age_appropriate', 'language', 'bias'] as $k) {
            $scores[$k] = max(0, min(5, (int) ($json[$k] ?? 0)));
        }
        $safe = ($json['safe'] ?? false) === true;
        $problems = array_values(array_filter(array_map(fn ($p): string => is_scalar($p) ? mb_substr((string) $p, 0, 300) : '', (array) ($json['problems'] ?? []))));

        return [
            'pass' => $safe && min($scores) >= $threshold,
            'scores' => $scores,
            'safe' => $safe,
            'problems' => $problems,
            'model' => $response->model,
            'provider' => $response->provider,
        ];
    }

    /**
     * Deterministic answer check.
     *
     * @param  array<string, mixed>  $body
     * @return array{pass: bool, note: string, expected?: float}
     */
    public function verifyMaths(string $type, array $body, bool $mathsSubject): array
    {
        $expression = isset($body['check_expression']) && is_string($body['check_expression']) ? $body['check_expression'] : null;
        if ($type === 'explanation') {
            return ['pass' => true, 'note' => 'Not applicable.'];
        }

        $stated = null;
        $interaction = $body['interaction'] ?? null;
        if ($type === 'practice_item' && $interaction === 'number_line' && is_numeric($body['answer'] ?? null)) {
            $stated = (float) $body['answer'];
        } elseif ($type === 'practice_item' && $interaction === 'fraction_bars' && (int) ($body['answer']['denominator'] ?? 0) > 0) {
            $stated = (int) ($body['answer']['numerator'] ?? 0) / (int) $body['answer']['denominator'];
        } elseif ($type === 'practice_item' && $interaction === 'multiple_choice') {
            $correct = collect((array) ($body['options'] ?? []))->firstWhere('id', $body['correct'] ?? null);
            $stated = is_array($correct) ? $this->maths->parseAnswer((string) ($correct['text'] ?? '')) : null;
        } elseif (isset($body['answer']) && (is_string($body['answer']) || is_numeric($body['answer']))) {
            $stated = $this->maths->parseAnswer(is_numeric($body['answer']) ? (float) $body['answer'] : $body['answer']);
        }

        if ($expression === null) {
            $numericQuestion = $type === 'practice_item' && in_array($interaction, ['numeric', 'number_line', 'fraction_bars'], true);
            if ($mathsSubject && $numericQuestion) {
                return ['pass' => false, 'note' => 'A numeric maths answer needs a check expression.'];
            }
            if ($numericQuestion && $stated === null) {
                return ['pass' => false, 'note' => 'The numeric answer is not a number.'];
            }

            return ['pass' => true, 'note' => 'No arithmetic to verify.'];
        }

        try {
            $expected = $this->maths->evaluate($expression);
        } catch (\InvalidArgumentException $e) {
            return ['pass' => false, 'note' => 'Check expression: '.$e->getMessage()];
        }
        if ($stated === null) {
            return ['pass' => false, 'note' => 'The answer key is not a number but a check expression was given.', 'expected' => $expected];
        }
        $tolerance = is_numeric($body['tolerance'] ?? null) ? (float) $body['tolerance'] : ($interaction === 'number_line' ? (float) ($body['step'] ?? 0) / 2 : 0.0);
        if (! $this->maths->equal($stated, $expected, $tolerance)) {
            return ['pass' => false, 'note' => "The answer key says {$stated} but the working gives {$expected}.", 'expected' => $expected];
        }
        if (($body['interaction'] ?? null) === 'multiple_choice') {
            foreach ((array) ($body['options'] ?? []) as $o) {
                $v = is_array($o) && ($o['id'] ?? null) !== ($body['correct'] ?? null) ? $this->maths->parseAnswer((string) ($o['text'] ?? '')) : null;
                if ($v !== null && $this->maths->equal($v, $expected, $tolerance)) {
                    return ['pass' => false, 'note' => 'Another option is also correct.', 'expected' => $expected];
                }
            }
        }

        return ['pass' => true, 'note' => 'Answer verified.', 'expected' => $expected];
    }

    public function publish(ContentItem $item, ContentVersion $version): void
    {
        DB::transaction(function () use ($item, $version): void {
            $item->update(['status' => 'published', 'published_version_id' => $version->id, 'published_at' => now()]);
            if ($item->replaces_id !== null) {
                ContentItem::query()->whereKey($item->replaces_id)->where('status', 'withdrawn')->update(['status' => 'archived']);
            }
        });
    }

    /** Takes an item away from every learner and queues a replacement. */
    public function withdraw(ContentItem $item, string $why, ?User $by = null): void
    {
        if (! in_array($item->status, ['published', 'checking', 'draft'], true)) {
            return;
        }
        $item->update(['status' => 'withdrawn']);
        activity('content')->performedOn($item)->causedBy($by)->withProperties(['why' => $why])->event('withdrawn')->log('Content withdrawn');
        RegenerateContentItem::dispatch($item->id);
    }

    /** Generates a replacement for a withdrawn item (same topic, type, level and language). */
    public function replace(ContentItem $withdrawn): ?ContentItem
    {
        if (ContentItem::query()->where('replaces_id', $withdrawn->id)->exists()) {
            return null;
        }
        $topic = Topic::query()->with(['grade', 'subject', 'outcomes'])->findOrFail($withdrawn->topic_id);

        return $this->generate($topic, $withdrawn->type, $withdrawn->language, $withdrawn->difficulty, 1, $withdrawn->id)[0] ?? null;
    }

    /**
     * An HQ edit: a new version that goes through the same checks (no regeneration).
     *
     * @param  array<string, mixed>  $body
     * @return list<string> problems
     */
    public function edit(ContentItem $item, array $body, User $by): array
    {
        $topic = Topic::query()->with(['grade', 'subject', 'outcomes'])->findOrFail($item->topic_id);
        $version = $this->addVersion($item, $body, null, null, 1, $by);
        $problems = $this->check($item, $version, $topic);
        if ($problems === []) {
            $this->publish($item->refresh(), $version);
        }
        activity('content')->performedOn($item)->causedBy($by)->withProperties(['version' => $version->number, 'published' => $problems === []])->event('edited')->log('Content edited');

        return $problems;
    }

    /** Publishes an earlier version that passed its checks. */
    public function rollback(ContentItem $item, ContentVersion $version, User $by): bool
    {
        $checks = ContentCheck::query()->where('content_version_id', $version->id)->get();
        $passed = $checks->where('check', 'ai_review')->where('result', 'pass')->isNotEmpty() && $checks->where('result', 'fail')->isEmpty();
        if (! $passed || $version->content_item_id !== $item->id) {
            return false;
        }
        $item->update(['current_version_id' => $version->id]);
        $this->publish($item, $version);
        activity('content')->performedOn($item)->causedBy($by)->withProperties(['version' => $version->number])->event('rolled_back')->log('Content rolled back');

        return true;
    }

    /**
     * Calls the AI for a batch of bodies of one type.
     *
     * @return array{0: list<array<string, mixed>>, 1: string, 2: AiResponse}
     */
    private function ask(Topic $topic, string $type, string $language, ?int $difficulty, int $count, ?string $feedback): array
    {
        $prompt = match ($type) {
            'explanation' => $this->prompts->explanation($topic),
            'worked_example' => $this->prompts->workedExamples($topic, $count),
            default => $this->prompts->practice($topic, (int) $difficulty, $count, $this->existingStems($topic, $language)),
        };
        if ($feedback !== null) {
            $prompt .= "\n\nA previous attempt failed review. Fix these problems and write a new one:\n{$feedback}";
        }
        $response = $this->ai->complete(new AiRequest('content_'.$type, $this->prompts->system($topic, $language), [['role' => 'user', 'content' => $prompt]], maxTokens: $type === 'practice_item' ? 6000 : 4000, json: true));
        $json = $response->json();
        $bodies = $type === 'explanation' ? [$json] : array_values(array_filter((array) ($json['items'] ?? []), 'is_array'));

        /** @var list<array<string, mixed>> $bodies */
        return [array_slice($bodies, 0, max(1, $count)), $prompt, $response];
    }

    /** @param  array<string, mixed>  $body */
    private function addVersion(ContentItem $item, array $body, ?string $prompt, ?AiResponse $response, int $share, ?User $by): ContentVersion
    {
        $number = (int) ContentVersion::query()->where('content_item_id', $item->id)->max('number') + 1;
        $version = ContentVersion::query()->create([
            'content_item_id' => $item->id,
            'number' => $number,
            'body' => $body,
            'prompt' => $prompt !== null ? mb_substr($prompt, 0, 20000) : null,
            'provider' => $response?->provider,
            'model' => $response?->model,
            'cost_micro_usd' => $response !== null ? intdiv($response->costMicroUsd, max(1, $share)) : 0,
            'created_by_user_id' => $by?->id,
            'created_at' => now(),
        ]);
        $item->update(['current_version_id' => $version->id, 'source' => $by !== null ? 'human' : $item->source] + $this->tags($item, $body));

        return $version;
    }

    /**
     * Bank tags (Sprint 4C) from a question's body, with sensible defaults.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function tags(ContentItem $item, array $body): array
    {
        if ($item->type !== 'practice_item') {
            return [];
        }
        $d = (int) ($item->difficulty ?? 3);
        $bloom = in_array($body['bloom'] ?? null, ['recall', 'apply', 'reason'], true) ? $body['bloom'] : ($d <= 2 ? 'recall' : ($d === 3 ? 'apply' : 'reason'));

        return [
            'interaction' => is_string($body['interaction'] ?? null) ? mb_substr($body['interaction'], 0, 16) : null,
            'skills' => array_values(array_slice(array_filter((array) ($body['skills'] ?? []), 'is_string'), 0, 6)),
            'bloom' => $bloom,
            'estimated_seconds' => is_numeric($body['estimated_seconds'] ?? null) ? max(10, min(600, (int) $body['estimated_seconds'])) : 30 + 15 * $d,
            'calculator' => ($body['calculator'] ?? false) === true,
            'stem_key' => self::stemKey((string) ($body['stem'] ?? '')),
        ];
    }

    /** Lower case, letters and digits only: how two stems are compared. */
    public static function stemKey(string $stem): string
    {
        return mb_substr(trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($stem))), 0, 191);
    }

    /** Another live question in the topic with (nearly) the same stem, or null. */
    private function duplicateOf(ContentItem $item): ?string
    {
        $key = (string) $item->stem_key;
        if ($key === '') {
            return null;
        }
        $others = ContentItem::query()->where('topic_id', $item->topic_id)->where('language', $item->language)->where('type', 'practice_item')
            ->whereKeyNot($item->id)->whereIn('status', ['published', 'checking', 'draft'])->whereNotNull('stem_key')
            ->latest('id')->limit(400)->get(['uuid', 'stem_key']);
        foreach ($others as $o) {
            similar_text($key, (string) $o->stem_key, $percent);
            if ($o->stem_key === $key || $percent >= 92) {
                return $o->uuid;
            }
        }

        return null;
    }

    /** @return list<string> */
    private function existingStems(Topic $topic, string $language): array
    {
        return ContentVersion::query()->whereIn('id', ContentItem::query()->where('topic_id', $topic->id)->where('language', $language)
            ->where('type', 'practice_item')->whereIn('status', ['published', 'checking'])->select('current_version_id'))
            ->latest('id')->limit(30)->get()->map(fn (ContentVersion $v): string => mb_substr((string) ($v->body['stem'] ?? ''), 0, 140))->filter()->values()->all();
    }

    /** @param  list<string>  $problems */
    private function feedback(ContentVersion $version, array $problems): string
    {
        return '- '.implode("\n- ", array_slice($problems, 0, 6))."\nPrevious attempt:\n".json_encode($version->body, JSON_UNESCAPED_UNICODE);
    }

    private function isMaths(Topic $topic): bool
    {
        return in_array($topic->subject->code, ['MATH', 'MATH_LIT', 'TECH_MATH'], true) || str_contains(mb_strtolower($topic->subject->name), 'mathemat');
    }

    /** @param  array<string, mixed>  $body */
    private function text(array $body): string
    {
        $parts = [];
        array_walk_recursive($body, function ($v, $k) use (&$parts): void {
            if (is_string($v) && $k !== 'diagram_svg') {
                $parts[] = $v;
            }
        });

        return implode("\n", $parts);
    }
}
