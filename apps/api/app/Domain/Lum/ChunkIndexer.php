<?php

declare(strict_types=1);

namespace App\Domain\Lum;

use App\Models\ContentItem;
use App\Models\ContentVersion;
use Illuminate\Support\Facades\DB;

/**
 * Splits published content into small passages Lum AI can search (Sprint 5C,
 * §5.1): each explanation paragraph, each worked example, and each practice
 * question's worked solution. Re-run on every publish; anything not published
 * has no chunks.
 */
final class ChunkIndexer
{
    public function index(ContentItem $item): int
    {
        DB::table('content_chunks')->where('content_item_id', $item->id)->delete();
        $version = $item->published_version_id !== null ? ContentVersion::query()->find($item->published_version_id) : null;
        if ($item->status !== 'published' || $version === null) {
            return 0;
        }
        $rows = [];
        $now = now();
        foreach ($this->passages($item->type, (array) $version->body) as [$kind, $text]) {
            $text = trim(preg_replace('/\s+/u', ' ', $text) ?? '');
            if (mb_strlen($text) < 12) {
                continue;
            }
            $rows[] = ['content_item_id' => $item->id, 'content_version_id' => $version->id, 'topic_id' => $item->topic_id, 'language' => $item->language,
                'kind' => $kind, 'text' => mb_substr($text, 0, 2000), 'created_at' => $now, 'updated_at' => $now];
        }
        if ($rows !== []) {
            DB::table('content_chunks')->insert($rows);
        }

        return count($rows);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return list<array{0: string, 1: string}>
     */
    private function passages(string $type, array $body): array
    {
        $out = [];
        if ($type === 'explanation') {
            $title = (string) ($body['title'] ?? '');
            foreach ((array) ($body['paragraphs'] ?? []) as $p) {
                $out[] = ['explanation', trim("{$title}: ".(is_array($p) ? (string) ($p['text'] ?? '') : (string) $p))];
            }
            $terms = collect((array) ($body['key_terms'] ?? []))->map(fn ($k): string => is_array($k) ? ($k['term'] ?? '').' means '.($k['meaning'] ?? '') : '')->filter()->implode('. ');
            if ($terms !== '') {
                $out[] = ['explanation', "{$title} key words: {$terms}"];
            }
        } elseif ($type === 'worked_example') {
            $steps = collect((array) ($body['steps'] ?? []))->map(fn ($s): string => is_array($s) ? (string) ($s['text'] ?? '') : (string) $s)->implode(' ');
            $out[] = ['worked_example', 'Example: '.($body['problem'] ?? '').' '.$steps.' Answer: '.($body['answer'] ?? '')];
        } elseif ($type === 'practice_item') {
            $solution = implode(' ', array_map('strval', array_filter((array) ($body['solution'] ?? []), 'is_string')));
            if ($solution !== '') {
                $out[] = ['practice_solution', 'Question: '.($body['stem'] ?? '').' How to solve it: '.$solution];
            }
        }

        return $out;
    }
}
