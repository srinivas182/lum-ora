<?php

declare(strict_types=1);

namespace App\Domain\Strengths;

use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiRequest;
use App\Domain\Content\Moderation;
use App\Models\SparkCard;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Writes Spark Cards automatically (Sprint 7D, S7-5): the content model
 * writes cards for an area in English and isiZulu; moderation and a second
 * model (fits the area, suits ages 1–7, assumes nothing about money or
 * family, the isiZulu means the same) decide whether they are published.
 * `topUp` keeps at least 5 published cards per area.
 */
final class SparkCardGenerator
{
    public const PER_AREA = 5;

    public function __construct(private readonly AiGateway $ai, private readonly Moderation $moderation) {}

    public function available(): bool
    {
        return $this->ai->available();
    }

    /** @return array<string, int> published per area */
    public function topUp(): array
    {
        $made = [];
        foreach (DB::table('strength_areas')->where('active', true)->orderBy('sort')->pluck('key') as $area) {
            $need = self::PER_AREA - SparkCard::query()->where('area', $area)->where('status', 'published')->count();
            $made[(string) $area] = $need > 0 ? $this->generate((string) $area, min(3, $need)) : 0;
        }

        return $made;
    }

    public function generate(string $area, int $count = 2): int
    {
        $existing = SparkCard::query()->where('area', $area)->pluck('prompt')->map(fn ($p): string => (string) ($p['en'] ?? ''))->implode("\n");
        try {
            $r = $this->ai->complete(AiRequest::single('content_spark_cards',
                'You write “Spark Cards” for parents of children aged 1–7 in South Africa. Each is one yes/no question about something the child did this week at home, that hints at a strength area. '
                .'Use “{name}” for the child. Everyday, free activities only: never assume money, a garden, a car, books or both parents. Warm and simple. English and isiZulu with the same meaning. '
                .'Reply only with JSON: {"cards": [{"icon": one emoji, "prompt": {"en": "This week, did {name} …?", "zu": "Kuleli sonto, ingabe u-{name} …?"}, "noticed": {"en": "short past-tense phrase", "zu": "…"}}]}',
                "Area: {$area}. Write {$count} new cards, different from these:\n{$existing}", json: true, maxTokens: 1500));
            $cards = (array) ($r->json()['cards'] ?? []);
        } catch (Throwable $e) {
            report($e);

            return 0;
        }

        $published = 0;
        foreach (array_slice($cards, 0, $count) as $c) {
            $prompt = (array) ($c['prompt'] ?? []);
            $noticed = (array) ($c['noticed'] ?? []);
            if (! is_string($prompt['en'] ?? null) || ! is_string($prompt['zu'] ?? null) || ! str_contains($prompt['en'], '{name}') || ! str_contains($prompt['zu'], '{name}')
                || ! is_string($noticed['en'] ?? null) || ! is_string($noticed['zu'] ?? null) || mb_strlen($prompt['en']) > 160) {
                continue;
            }
            $text = implode("\n", [$prompt['en'], $prompt['zu'], $noticed['en'], $noticed['zu']]);
            $moderation = $this->moderation->check($text);
            $review = $moderation['pass'] ? $this->review($area, $prompt, $noticed, $r->provider) : ['pass' => false];
            $pass = $moderation['pass'] && $review['pass'];
            SparkCard::create(['area' => $area, 'icon' => mb_substr((string) ($c['icon'] ?? '✨'), 0, 8), 'prompt' => ['en' => $prompt['en'], 'zu' => $prompt['zu']], 'noticed' => ['en' => $noticed['en'], 'zu' => $noticed['zu']],
                'status' => $pass ? 'published' : 'rejected', 'source' => 'ai', 'checks' => ['moderation' => $moderation, 'review' => $review, 'model' => $r->model]]);
            $published += $pass ? 1 : 0;
        }

        return $published;
    }

    /**
     * @param  array<mixed>  $prompt
     * @param  array<mixed>  $noticed
     * @return array{pass: bool, problems?: list<string>, model?: string}
     */
    private function review(string $area, array $prompt, array $noticed, string $writer): array
    {
        $other = collect($this->ai->providers())->first(fn (string $p): bool => $p !== $writer);
        try {
            $r = $this->ai->complete(new AiRequest('content_review',
                'You are the second reviewer of Spark Cards (yes/no questions for parents of children aged 1–7 in South Africa). Reply only with JSON: {"fits_area": bool, "age_ok": bool, "assumes_nothing": bool, "isizulu_same": bool, "kind": bool, "problems": [string]}.',
                [['role' => 'user', 'content' => json_encode(['area' => $area, 'prompt' => $prompt, 'noticed' => $noticed], JSON_UNESCAPED_UNICODE) ?: '']], maxTokens: 400, json: true, preferProvider: $other));
            $j = $r->json();
        } catch (Throwable $e) {
            report($e);

            return ['pass' => false, 'problems' => ['The second review could not run.']];
        }
        $pass = true;
        foreach (['fits_area', 'age_ok', 'assumes_nothing', 'isizulu_same', 'kind'] as $k) {
            $pass = $pass && ($j[$k] ?? false) === true;
        }

        return ['pass' => $pass, 'problems' => array_values(array_map('strval', array_filter((array) ($j['problems'] ?? []), 'is_scalar'))), 'model' => $r->model];
    }
}
