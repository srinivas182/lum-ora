<?php

declare(strict_types=1);

namespace App\Domain\Content;

use App\Jobs\GenerateTopicContent;
use App\Models\ContentItem;
use App\Models\ContentJob;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Support\Collection;

/** Coverage per topic, and queuing generation (by hand in HQ or the daily top-up). */
final class ContentCoverage
{
    /** Subjects filled first (S3-6): Mathematics, languages, then the sciences. */
    public const PRIORITY = ['MATH', 'MATH_LIT', 'TECH_MATH', 'EN_HL', 'EN_FAL', 'NST', 'NAT_SCI', 'PHYS_SCI', 'LIFE_SCI'];

    public function __construct(private readonly ContentEngine $engine) {}

    /**
     * Published items per topic for a set of topics, in one language.
     *
     * @param  Collection<int, Topic>  $topics
     * @return array<int, array{explanation: int, worked_example: int, practice: array<int, int>, draft: int, withdrawn: int}>
     */
    public function forTopics(Collection $topics, string $language): array
    {
        $rows = ContentItem::query()->whereIn('topic_id', $topics->pluck('id'))->where('language', $language)
            ->selectRaw('topic_id, type, difficulty, status, count(*) as n')->groupBy('topic_id', 'type', 'difficulty', 'status')->get();
        $out = [];
        foreach ($topics as $t) {
            $out[$t->id] = ['explanation' => 0, 'worked_example' => 0, 'practice' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0], 'draft' => 0, 'withdrawn' => 0];
        }
        foreach ($rows as $r) {
            $id = (int) $r->getAttribute('topic_id');
            $n = (int) $r->getAttribute('n');
            $status = (string) $r->getAttribute('status');
            if ($status === 'draft') {
                $out[$id]['draft'] += $n;
            } elseif ($status === 'withdrawn') {
                $out[$id]['withdrawn'] += $n;
            } elseif ($status === 'published') {
                $type = (string) $r->getAttribute('type');
                if ($type === 'practice_item') {
                    $out[$id]['practice'][(int) $r->getAttribute('difficulty')] += $n;
                } elseif ($type === 'explanation' || $type === 'worked_example') {
                    $out[$id][$type] += $n;
                }
            }
        }

        return $out;
    }

    /** Queues a fill for a topic unless one is already waiting or running. */
    public function queue(Topic $topic, string $language, ?User $by): ?ContentJob
    {
        $open = ContentJob::query()->where('topic_id', $topic->id)->where('language', $language)->whereIn('status', ['queued', 'running'])->exists();
        if ($open) {
            return null;
        }
        $job = ContentJob::query()->create(['topic_id' => $topic->id, 'language' => $language, 'status' => 'queued', 'requested_by_user_id' => $by?->id]);
        GenerateTopicContent::dispatch($job->id);

        return $job;
    }

    /** Daily top-up: live topics below target, priority subjects first, within the budget. */
    public function topUp(int $limit, string $language = 'en'): int
    {
        if (! $this->engine->withinBudget()) {
            return 0;
        }
        $order = 'CASE '.collect(self::PRIORITY)->map(fn (string $c, int $i): string => "WHEN subjects.code = '{$c}' THEN {$i}")->implode(' ').' ELSE 99 END';
        $queued = 0;
        Topic::query()->active()->join('subjects', 'subjects.id', '=', 'topics.subject_id')->join('grades', 'grades.id', '=', 'topics.grade_id')
            ->select('topics.*')->orderByRaw($order)->orderBy('grades.sort')->orderBy('topics.term')->orderBy('topics.sequence')
            ->with(['grade', 'subject'])
            ->chunk(200, function (Collection $topics) use (&$queued, $limit, $language): bool {
                foreach ($topics as $topic) {
                    $needs = $this->engine->needs($topic, $language);
                    if ($needs['explanation'] + $needs['worked_example'] + array_sum($needs['practice']) > 0 && $this->queue($topic, $language, null) !== null) {
                        $queued++;
                    }
                    if ($queued >= $limit) {
                        return false;
                    }
                }

                return true;
            });

        return $queued;
    }
}
