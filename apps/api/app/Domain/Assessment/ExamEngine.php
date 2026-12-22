<?php

declare(strict_types=1);

namespace App\Domain\Assessment;

use App\Domain\Billing\EntitlementService;
use App\Domain\Content\Interactions;
use App\Domain\Curriculum\LearnerSubjects;
use App\Domain\Plan\RevisionPlanner;
use App\Domain\Progress\LearningDays;
use App\Domain\Universities\Aps;
use App\Models\ContentItem;
use App\Models\ExamAttempt;
use App\Models\LearnerProfile;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Exams (Sprint 18B, S18-3): term tests, timed tests and Grade 12 matric mocks.
 *
 * - Built from the published question bank. A question is worth its
 *   difficulty + 1 marks (2–6), so a paper adds up to its outline's marks.
 * - Timed on the server: the deadline is fixed at the start; answers after it
 *   are not accepted and the paper is handed in automatically.
 * - One pause per sitting (a power cut, say): the time left is kept.
 * - No hints and Lum AI is off while an exam is open (shares
 *   AssessmentEngine::inProgress).
 * - Results: marks, percent, NSC level, a breakdown by section and topic, and
 *   the memo (solution) to every question.
 */
final class ExamEngine
{
    public const TIMED_MINUTES = [20, 40, 60];

    public const TERM_MINUTES = 60;

    /** Marks a learner can earn per minute (NSC papers are about 150 marks in 180 minutes). */
    private const MARKS_PER_MINUTE = 0.85;

    public function __construct(
        private readonly Interactions $interactions,
        private readonly EntitlementService $entitlements,
        private readonly LearnerSubjects $subjects,
    ) {}

    /** @return array<string, mixed> */
    public function options(LearnerProfile $learner): array
    {
        $grade = (string) $learner->grade?->code;
        $subjects = $this->subjects->current($learner)->map(fn (Subject $s): array => ['code' => (string) $s->code, 'name' => (string) $s->name])->values();
        $papers = $grade === '12' ? DB::table('exam_papers')->join('subjects', 'subjects.id', '=', 'exam_papers.subject_id')->where('exam_papers.grade_code', '12')->where('exam_papers.active', true)
            ->whereIn('subjects.code', $subjects->pluck('code'))->orderBy('subjects.name')->orderBy('exam_papers.code')
            ->get(['exam_papers.id', 'exam_papers.title', 'exam_papers.minutes', 'exam_papers.total_marks', 'subjects.code as subject'])
            ->map(fn (object $p): array => ['id' => (int) $p->id, 'title' => (string) $p->title, 'minutes' => (int) $p->minutes, 'marks' => (int) $p->total_marks, 'subject' => (string) $p->subject])->all() : [];
        $open = $this->open($learner);

        return [
            'allowed' => $this->entitlements->allows($learner, 'tests.full'),
            'subjects' => $subjects->all(),
            'timed_minutes' => self::TIMED_MINUTES,
            'term_minutes' => self::TERM_MINUTES,
            'papers' => $papers,
            'open' => $open !== null ? $this->summary($open) : null,
            'history' => ExamAttempt::query()->where('learner_profile_id', $learner->id)->where('status', 'done')->latest('id')->limit(10)->get()->map(fn (ExamAttempt $a): array => $this->summary($a))->all(),
        ];
    }

    /**
     * Topics of one subject for the timed-test picker.
     *
     * @return list<array{uuid: string, title: string, term: int}>
     */
    public function topics(LearnerProfile $learner, string $subjectCode): array
    {
        return $this->topicQuery($learner, $subjectCode)->orderBy('term')->orderBy('sequence')->get(['uuid', 'title', 'term'])
            ->map(fn (Topic $t): array => ['uuid' => (string) $t->uuid, 'title' => (string) $t->title, 'term' => (int) $t->term])->values()->all();
    }

    public function startTerm(LearnerProfile $learner, string $subjectCode, int $term): ExamAttempt
    {
        $subject = $this->subject($learner, $subjectCode);
        $topics = $this->topicQuery($learner, $subjectCode)->where('term', $term)->get();
        $target = (int) round(self::TERM_MINUTES * self::MARKS_PER_MINUTE);
        $weight = max(1, (int) $topics->sum('weight'));
        $sections = $topics->map(fn (Topic $t): array => ['title' => (string) $t->title, 'marks' => max(4, (int) round($target * max(1, (int) $t->weight) / $weight)), 'topics' => collect([$t])])->all();

        return $this->create($learner, 'term', $subject, null, $term, "{$subject->name} · Term {$term} test", self::TERM_MINUTES, $sections);
    }

    /** @param list<string> $topicUuids */
    public function startTimed(LearnerProfile $learner, string $subjectCode, array $topicUuids, int $minutes): ExamAttempt
    {
        if (! in_array($minutes, self::TIMED_MINUTES, true)) {
            throw ValidationException::withMessages(['minutes' => 'Choose 20, 40 or 60 minutes.']);
        }
        $subject = $this->subject($learner, $subjectCode);
        $topics = $this->topicQuery($learner, $subjectCode)->whereIn('uuid', array_slice($topicUuids, 0, 8))->get();
        if ($topics->isEmpty()) {
            throw ValidationException::withMessages(['topics' => 'Choose at least one topic.']);
        }
        $target = (int) round($minutes * self::MARKS_PER_MINUTE);
        $sections = $topics->map(fn (Topic $t): array => ['title' => (string) $t->title, 'marks' => (int) max(4, round($target / $topics->count())), 'topics' => collect([$t])])->all();

        return $this->create($learner, 'timed', $subject, null, null, "{$subject->name} · {$minutes}-minute test", $minutes, $sections);
    }

    public function startMock(LearnerProfile $learner, int $paperId): ExamAttempt
    {
        $paper = DB::table('exam_papers')->where('id', $paperId)->where('active', true)->first() ?? abort(404);
        if ((string) $learner->grade?->code !== (string) $paper->grade_code) {
            throw ValidationException::withMessages(['paper' => 'Matric mock exams are for Grade 12.']);
        }
        $subject = Subject::query()->findOrFail($paper->subject_id);
        $this->subject($learner, (string) $subject->code);
        $all = $this->topicQuery($learner, (string) $subject->code)->get();
        $sections = [];
        foreach ((array) json_decode((string) $paper->sections, true) as $s) {
            $keywords = array_map('mb_strtolower', array_filter((array) ($s['keywords'] ?? []), 'is_string'));
            $match = $all->filter(fn (Topic $t): bool => collect($keywords)->contains(fn (string $k): bool => $k !== '' && str_contains(mb_strtolower((string) $t->title), $k)));
            $sections[] = ['title' => (string) ($s['title'] ?? 'Section'), 'marks' => (int) ($s['marks'] ?? 0), 'topics' => $match->isNotEmpty() ? $match->values() : $all];
        }

        return $this->create($learner, 'mock', $subject, (int) $paper->id, null, (string) $paper->title, (int) $paper->minutes, $sections);
    }

    /** The open sitting, if any (finishing it first when its time is up). */
    public function open(LearnerProfile $learner): ?ExamAttempt
    {
        $a = ExamAttempt::query()->where('learner_profile_id', $learner->id)->whereIn('status', ['in_progress', 'paused'])->latest('id')->first();
        if ($a !== null && $a->status === 'in_progress' && $a->deadline_at->isPast()) {
            $this->finish($a);

            return null;
        }

        return $a;
    }

    /** @return array<string, mixed> */
    public function view(ExamAttempt $a): array
    {
        if ($a->status === 'in_progress' && $a->deadline_at->isPast()) {
            $this->finish($a);
            $a->refresh();
        }

        return $this->summary($a) + ['question' => $a->status === 'in_progress' ? $this->current($a) : null, 'result' => $a->status === 'done' ? $a->result : null];
    }

    /**
     * Records an answer (no feedback) and moves on. After the deadline the paper is handed in instead.
     *
     * @param  array<string, mixed>  $response
     */
    public function answer(ExamAttempt $a, string $itemUuid, array $response, ?int $ms): void
    {
        if ($a->status !== 'in_progress') {
            throw ValidationException::withMessages(['exam' => $a->status === 'paused' ? 'Carry on with the exam first.' : 'This exam is finished.']);
        }
        if ($a->deadline_at->isPast()) {
            $this->finish($a);
            throw ValidationException::withMessages(['exam' => 'Time is up. Your paper has been handed in.']);
        }
        $slot = $a->items[$a->position] ?? null;
        $item = ContentItem::query()->with('publishedVersion')->where('uuid', $itemUuid)->first();
        if ($slot === null || $item === null || $item->id !== $slot['id'] || $item->publishedVersion === null) {
            throw ValidationException::withMessages(['item' => 'That question has changed. Here is the next one.']);
        }
        $body = $item->publishedVersion->body;
        $mark = $this->interactions->mark($body, $response);
        DB::table('assessment_responses')->insert([
            'learner_profile_id' => $a->learner_profile_id, 'exam_attempt_id' => $a->id, 'topic_id' => $slot['topic_id'], 'content_item_id' => $item->id,
            'content_version_id' => (int) $item->published_version_id, 'difficulty' => (int) $item->difficulty, 'response' => json_encode($response),
            'correct' => $mark['correct'], 'partial' => round($mark['partial'], 3), 'misconception' => isset($mark['misconception']) ? mb_substr($mark['misconception'], 0, 300) : null,
            'skills' => json_encode(array_values(array_filter((array) ($body['skills'] ?? []), 'is_string'))), 'ms' => $ms !== null ? min($ms, 3_600_000) : null, 'answered_at' => now(),
        ]);
        app(LearningDays::class)->answered($a->learner_profile_id, now(), $ms);
        $a->increment('position');
        if ($a->position >= count($a->items)) {
            $this->finish($a->refresh());
        }
    }

    /** One pause per sitting; the clock stops until the learner carries on. */
    public function pause(ExamAttempt $a): void
    {
        if ($a->status !== 'in_progress' || $a->paused_once) {
            throw ValidationException::withMessages(['exam' => 'You can pause an exam once.']);
        }
        $a->forceFill(['status' => 'paused', 'paused_once' => true, 'seconds_left_when_paused' => max(0, (int) now()->diffInSeconds($a->deadline_at, false))])->save();
    }

    public function resume(ExamAttempt $a): void
    {
        if ($a->status === 'paused') {
            $a->forceFill(['status' => 'in_progress', 'deadline_at' => now()->addSeconds((int) $a->seconds_left_when_paused), 'seconds_left_when_paused' => null])->save();
        }
    }

    /**
     * Marks the paper. Unanswered questions score 0.
     *
     * @return array<string, mixed>
     */
    public function finish(ExamAttempt $a): array
    {
        if ($a->status === 'done') {
            return $a->result ?? [];
        }
        $responses = DB::table('assessment_responses')->where('exam_attempt_id', $a->id)->get()->keyBy('content_item_id');
        $items = ContentItem::query()->with('publishedVersion')->whereIn('id', array_column($a->items, 'id'))->get()->keyBy('id');
        $topics = Topic::query()->whereIn('id', array_unique(array_column($a->items, 'topic_id')))->get()->keyBy('id');
        $got = 0.0;
        $total = 0;
        $sections = [];
        $byTopic = [];
        $review = [];
        foreach ($a->items as $slot) {
            $item = $items->get($slot['id']);
            $body = $item?->publishedVersion !== null ? $item->publishedVersion->body : null;
            $r = $responses->get($slot['id']);
            $earned = $r === null ? 0.0 : ((bool) $r->correct ? (float) $slot['marks'] : round((float) $r->partial * $slot['marks'], 1));
            $got += $earned;
            $total += $slot['marks'];
            $sections[$slot['section']] ??= ['section' => $slot['section'], 'got' => 0.0, 'marks' => 0];
            $sections[$slot['section']]['got'] += $earned;
            $sections[$slot['section']]['marks'] += $slot['marks'];
            $topic = $topics->get($slot['topic_id']);
            $key = (string) $slot['topic_id'];
            $byTopic[$key] ??= ['topic' => $topic?->uuid, 'title' => (string) $topic?->title, 'got' => 0.0, 'marks' => 0];
            $byTopic[$key]['got'] += $earned;
            $byTopic[$key]['marks'] += $slot['marks'];
            $review[] = ['section' => $slot['section'], 'stem' => (string) ($body['stem'] ?? ''), 'marks' => $slot['marks'], 'got' => $earned, 'answered' => $r !== null,
                'memo' => array_values(array_filter((array) ($body['solution'] ?? []), 'is_string')), 'tip' => $r?->misconception];
        }
        $percent = $total > 0 ? round($got / $total * 100, 1) : 0.0;
        $pct = fn (array $x): int => $x['marks'] > 0 ? (int) round($x['got'] / $x['marks'] * 100) : 0;
        $topicRows = collect($byTopic)->map(fn (array $t): array => $t + ['percent' => $pct($t)])->sortBy('percent')->values();
        $result = [
            'marks' => round($got, 1), 'total' => $total, 'percent' => $percent, 'level' => Aps::level((int) floor($percent)),
            'answered' => $responses->count(), 'questions' => count($a->items), 'out_of_time' => $a->position < count($a->items) && $a->deadline_at->isPast(),
            'sections' => collect($sections)->map(fn (array $s): array => ['section' => $s['section'], 'got' => round($s['got'], 1), 'marks' => $s['marks'], 'percent' => $pct($s)])->values()->all(),
            'topics' => $topicRows->map(fn (array $t): array => ['topic' => $t['topic'], 'title' => $t['title'], 'got' => round($t['got'], 1), 'marks' => $t['marks'], 'percent' => $t['percent']])->all(),
            'review' => $review,
        ];
        $a->forceFill(['status' => 'done', 'finished_at' => now(), 'marks_got' => round($got, 2), 'marks_total' => $total, 'score' => $percent, 'result' => $result])->save();
        app(LearningDays::class)->completed($a->learner_profile_id, now());
        app(RevisionPlanner::class)->afterResults($a->learner_profile_id); // Sprint 18C

        return $result;
    }

    /** Hands in papers whose time ran out (every 5 minutes). */
    public function sweep(): int
    {
        $n = 0;
        ExamAttempt::query()->where('status', 'in_progress')->where('deadline_at', '<', now()->subMinute())->each(function (ExamAttempt $a) use (&$n): void {
            $this->finish($a);
            $n++;
        });

        return $n;
    }

    /** @return array<string, mixed> */
    public function summary(ExamAttempt $a): array
    {
        return ['uuid' => $a->uuid, 'kind' => $a->kind, 'title' => $a->title, 'status' => $a->status, 'minutes' => $a->minutes, 'questions' => count($a->items), 'marks_total' => array_sum(array_column($a->items, 'marks')),
            'started_at' => $a->started_at->toIso8601String(), 'seconds_left' => $a->status === 'paused' ? (int) $a->seconds_left_when_paused : max(0, (int) now()->diffInSeconds($a->deadline_at, false)),
            'can_pause' => $a->status === 'in_progress' && ! $a->paused_once, 'percent' => $a->score !== null ? (float) $a->score : null, 'level' => $a->score !== null ? Aps::level((int) floor((float) $a->score)) : null,
            'finished_at' => $a->finished_at?->toIso8601String()];
    }

    /** @return array<string, mixed>|null */
    private function current(ExamAttempt $a): ?array
    {
        while ($a->position < count($a->items)) {
            $slot = $a->items[$a->position];
            $item = ContentItem::query()->with('publishedVersion')->find($slot['id']);
            if ($item !== null && $item->publishedVersion !== null) {
                $body = $item->publishedVersion->body;

                return ['uuid' => $item->uuid, 'read_aloud' => $body['read_aloud'] ?? $body['stem'] ?? '', 'section' => $slot['section'], 'marks' => $slot['marks']]
                    + $this->interactions->forLearner($body, $item->uuid.$a->uuid)
                    + ['progress' => ['answered' => $a->position, 'total' => count($a->items)]];
            }
            $a->increment('position'); // a question withdrawn mid-exam is skipped
        }

        return null;
    }

    /** @param list<array{title: string, marks: int, topics: Collection<int, Topic>}> $sections */
    private function create(LearnerProfile $learner, string $kind, Subject $subject, ?int $paperId, ?int $term, string $title, int $minutes, array $sections): ExamAttempt
    {
        if (! $this->entitlements->allows($learner, 'tests.full')) {
            throw ValidationException::withMessages(['exam' => 'Tests and mock exams are part of Premium and Platinum.']);
        }
        if ($this->open($learner) !== null) {
            throw ValidationException::withMessages(['exam' => 'Finish the exam you started first.']);
        }
        $language = 'en';
        $items = [];
        $used = [];
        foreach ($sections as $s) {
            foreach ($this->fill($s['topics'], $s['marks'], $language, $used) as $slot) {
                $items[] = $slot + ['section' => $s['title']];
                $used[] = $slot['id'];
            }
        }
        $wanted = array_sum(array_column($sections, 'marks'));
        if ($items === [] || array_sum(array_column($items, 'marks')) < $wanted * 0.4) {
            throw ValidationException::withMessages(['exam' => 'There aren’t enough questions for this exam yet. Lumora is adding more; try a topic test for now.']);
        }

        return ExamAttempt::query()->create(['learner_profile_id' => $learner->id, 'kind' => $kind, 'subject_id' => $subject->id, 'exam_paper_id' => $paperId, 'term' => $term, 'title' => $title,
            'language' => $language, 'minutes' => $minutes, 'items' => $items, 'position' => 0, 'status' => 'in_progress', 'started_at' => now(), 'deadline_at' => now()->addMinutes($minutes)]);
    }

    /**
     * Questions from these topics adding up to about $marks, easy to hard, never repeating one already on the paper.
     *
     * @param  Collection<int, Topic>  $topics
     * @param  list<int>  $used
     * @return list<array{id: int, marks: int, topic_id: int}>
     */
    private function fill(Collection $topics, int $marks, string $language, array $used): array
    {
        $pool = ContentItem::query()->whereIn('topic_id', $topics->pluck('id'))->where('type', 'practice_item')->where('status', 'published')->where('language', $language)
            ->whereNotIn('id', $used)->inRandomOrder()->limit(200)->get(['id', 'topic_id', 'difficulty']);
        $byDifficulty = $pool->groupBy(fn (ContentItem $i): int => (int) $i->difficulty)->sortKeys();
        $picked = [];
        $sum = 0;
        while ($sum < $marks && $byDifficulty->isNotEmpty()) {
            foreach ($byDifficulty->keys() as $d) {
                $group = $byDifficulty->get($d);
                $next = $group?->shift();
                if ($next !== null && $sum < $marks) {
                    $value = (int) $next->difficulty + 1;
                    $picked[] = ['id' => (int) $next->id, 'marks' => $value, 'topic_id' => (int) $next->topic_id, 'difficulty' => (int) $next->difficulty];
                    $sum += $value;
                }
                if ($group === null || $group->isEmpty()) {
                    $byDifficulty->forget($d);
                }
            }
        }
        // Round-robin can overshoot: drop the biggest questions that still leave the section full.
        usort($picked, fn (array $x, array $y): int => $y['marks'] <=> $x['marks']);
        foreach ($picked as $i => $p) {
            if ($sum - $p['marks'] >= $marks) {
                $sum -= $p['marks'];
                unset($picked[$i]);
            }
        }
        $picked = array_values($picked);
        usort($picked, fn (array $x, array $y): int => $x['difficulty'] <=> $y['difficulty']);

        return array_map(fn (array $p): array => ['id' => $p['id'], 'marks' => $p['marks'], 'topic_id' => $p['topic_id']], $picked);
    }

    private function subject(LearnerProfile $learner, string $code): Subject
    {
        $subject = $this->subjects->current($learner)->first(fn (Subject $s): bool => $s->code === $code);

        return $subject ?? throw ValidationException::withMessages(['subject' => 'Choose one of your subjects.']);
    }

    /** @return Builder<Topic> */
    private function topicQuery(LearnerProfile $learner, string $subjectCode): Builder
    {
        return Topic::query()->active()->where('grade_id', $learner->grade_id)->whereHas('subject', fn ($q) => $q->where('code', $subjectCode));
    }
}
