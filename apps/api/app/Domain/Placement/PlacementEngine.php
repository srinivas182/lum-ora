<?php

declare(strict_types=1);

namespace App\Domain\Placement;

use App\Domain\Content\MathsVerifier;
use App\Domain\Curriculum\LearnerSubjects;
use App\Domain\Curriculum\SchoolCalendar;
use App\Domain\Learners\AgeWorld;
use App\Domain\Plan\PlanGenerator;
use App\Models\ContentItem;
use App\Models\ContentVersion;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\PlacementSession;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The placement check (S3-4, spec §5.2): short, adaptive, no score shown.
 *
 * It walks a ladder of levels: 0 = this grade's topics up to the current
 * term, -1 and -2 = the grades below. A right answer climbs (or, at the top,
 * gets harder); a wrong one steps down a level and notes the topic as a gap.
 * It stops after 8–12 questions (5–6 for Little Builders) once two answers in
 * a row at the same level agree. The child only ever hears "Thanks!".
 */
final class PlacementEngine
{
    public const MIN = 8;

    public const MAX = 12;

    public const LITTLE_MIN = 5;

    public const LITTLE_MAX = 6;

    /** A subject needs this many published questions before placement is offered. */
    public const MIN_POOL = 6;

    public function __construct(
        private readonly LearnerSubjects $subjects,
        private readonly SchoolCalendar $calendar,
        private readonly MathsVerifier $maths,
        private readonly PlanGenerator $plans,
    ) {}

    /**
     * The learner's subjects with whether placement can run and how far it got.
     *
     * @return list<array{code: string, name: string, status: string, session: string|null}>
     */
    public function overview(LearnerProfile $learner): array
    {
        $sessions = PlacementSession::query()->where('learner_profile_id', $learner->id)->where('grade_id', $learner->grade_id)
            ->latest('id')->get()->unique('subject_id')->keyBy('subject_id');

        return $this->subjects->current($learner)->map(function (Subject $s) use ($learner, $sessions): array {
            $session = $sessions->get($s->id);
            $status = $session !== null ? $session->status : ($this->poolSize($learner, $s) >= self::MIN_POOL ? 'not_started' : 'unavailable');

            return ['code' => $s->code, 'name' => $s->name, 'status' => $status, 'session' => $session?->uuid];
        })->values()->all();
    }

    /** Starts a check for one subject, or resumes the open one. */
    public function start(LearnerProfile $learner, Subject $subject): PlacementSession
    {
        abort_unless($this->subjects->current($learner)->contains('id', $subject->id), 404);
        $open = PlacementSession::query()->where('learner_profile_id', $learner->id)->where('subject_id', $subject->id)
            ->where('grade_id', $learner->grade_id)->where('status', 'in_progress')->first();
        if ($open !== null) {
            return $open;
        }
        if ($this->poolSize($learner, $subject) < self::MIN_POOL) {
            throw ValidationException::withMessages(['subject' => 'This check isn’t ready yet. We’ll ask again later.']);
        }

        $little = $learner->world() === AgeWorld::Little;

        return PlacementSession::query()->create([
            'learner_profile_id' => $learner->id,
            'subject_id' => $subject->id,
            'grade_id' => $learner->grade_id,
            'language' => $this->language($learner, $subject),
            'status' => 'in_progress',
            'state' => ['level' => 0, 'difficulty' => $little ? 2 : 3, 'little' => $little, 'current' => null, 'asked' => []],
            'started_at' => now(),
        ]);
    }

    /**
     * The question to show now (picked once and kept until answered).
     *
     * @return array<string, mixed>|null null when the check is finished
     */
    public function current(PlacementSession $session): ?array
    {
        if ($session->status !== 'in_progress') {
            return null;
        }
        $state = $session->state;
        $item = isset($state['current']) ? ContentItem::query()->with('publishedVersion')->find($state['current']) : null;
        if ($item === null || $item->status !== 'published') {
            $item = $this->pick($session);
            if ($item === null) {
                $this->finish($session);

                return null;
            }
            $state['current'] = $item->id;
            $session->update(['state' => $state]);
        }

        return $this->present($item, $session);
    }

    /**
     * Records an answer and moves on. Returns the next question, or null when done.
     *
     * @return array<string, mixed>|null
     */
    public function answer(PlacementSession $session, string $itemUuid, mixed $answer, ?int $ms): ?array
    {
        abort_unless($session->status === 'in_progress', 409, 'This check is finished.');
        $state = $session->state;
        $item = ContentItem::query()->with('publishedVersion')->where('uuid', $itemUuid)->first();
        if ($item === null || $item->id !== ($state['current'] ?? null) || $item->publishedVersion === null) {
            throw ValidationException::withMessages(['item' => 'That question has changed. Here is the next one.']);
        }

        $correct = $this->isCorrect($item->publishedVersion, $answer);
        $level = (int) $state['level'];
        $difficulty = (int) $state['difficulty'];
        DB::table('placement_answers')->insert([
            'placement_session_id' => $session->id, 'content_item_id' => $item->id, 'content_version_id' => $item->published_version_id,
            'topic_id' => $item->topic_id, 'level' => $level, 'difficulty' => (int) $item->difficulty,
            'answer' => json_encode($answer), 'correct' => $correct, 'ms' => $ms !== null ? min($ms, 3_600_000) : null, 'created_at' => now(),
        ]);

        $state['asked'][] = ['item' => $item->id, 'topic' => $item->topic_id, 'level' => $level, 'correct' => $correct];
        if ($correct) {
            $level < 0 ? $level++ : $difficulty = min(5, $difficulty + 1);
        } else {
            $level > -2 ? $level-- : $difficulty = max(1, $difficulty - 1);
        }
        $state['level'] = $level;
        $state['difficulty'] = $difficulty;
        $state['current'] = null;
        $session->update(['state' => $state]);

        if ($this->shouldStop($state)) {
            $this->finish($session);

            return null;
        }

        return $this->current($session->refresh());
    }

    /** Works out the result: where to start, what is secure and the gaps. */
    public function finish(PlacementSession $session): void
    {
        if ($session->status === 'done') {
            return;
        }
        $asked = collect($this->asked($session));
        $byTopic = $asked->groupBy('topic');
        $gaps = $byTopic->map(function (Collection $answers, int|string $topic): ?array {
            $wrong = $answers->where('correct', false)->count();
            // A topic answered right after being missed is not a gap.
            if ($wrong === 0 || $answers->last()['correct'] === true) {
                return null;
            }

            return ['topic_id' => (int) $topic, 'level' => (int) $answers->first()['level'], 'confidence' => round($wrong / $answers->count(), 2)];
        })->filter()->values();
        $secure = $asked->where('correct', true)->sortByDesc('level')->first();
        $ladder = $this->ladder($session);

        $session->update([
            'status' => 'done',
            'finished_at' => now(),
            'gaps' => $gaps->all(),
            'secure_topic_id' => $secure['topic'] ?? null,
            'start_topic_id' => $gaps->firstWhere('level', 0)['topic_id'] ?? ($ladder[0][0] ?? null),
        ]);

        // A check done after onboarding updates the plan straight away (during onboarding, finishing builds it).
        $learner = LearnerProfile::query()->find($session->learner_profile_id);
        if ($learner !== null && $learner->onboarded_at !== null) {
            $this->plans->generate($learner, 'placement');
        }
    }

    /**
     * The answers so far, as stored in the session state.
     *
     * @return list<array{item: int, topic: int, level: int, correct: bool}>
     */
    private function asked(PlacementSession $session): array
    {
        $out = [];
        foreach ((array) ($session->state['asked'] ?? []) as $a) {
            if (is_array($a)) {
                $out[] = ['item' => (int) ($a['item'] ?? 0), 'topic' => (int) ($a['topic'] ?? 0), 'level' => (int) ($a['level'] ?? 0), 'correct' => ($a['correct'] ?? false) === true];
            }
        }

        return $out;
    }

    /** @param  array<string, mixed>  $state */
    private function shouldStop(array $state): bool
    {
        $asked = $state['asked'];
        $n = count($asked);
        [$min, $max] = ($state['little'] ?? false) ? [self::LITTLE_MIN, self::LITTLE_MAX] : [self::MIN, self::MAX];
        if ($n >= $max) {
            return true;
        }
        if ($n < $min) {
            return false;
        }
        [$a, $b] = [$asked[$n - 2], $asked[$n - 1]];

        return $a['level'] === $b['level'] && $a['correct'] === $b['correct'];
    }

    private function pick(PlacementSession $session): ?ContentItem
    {
        $state = $session->state;
        $ladder = $this->ladder($session);
        $askedItems = array_column($state['asked'], 'item');
        $askedTopics = array_count_values(array_column($state['asked'], 'topic'));

        // Try the current level first, then nearer levels.
        $level = (int) $state['level'];
        foreach ([$level, $level + 1, $level - 1, 0, -1, -2] as $l) {
            $topics = $ladder[-$l] ?? [];
            if ($topics === []) {
                continue;
            }
            usort($topics, fn (int $a, int $b): int => ($askedTopics[$a] ?? 0) <=> ($askedTopics[$b] ?? 0));
            foreach ($topics as $topicId) {
                $item = $this->itemFor($session, $topicId, (int) $state['difficulty'], $askedItems);
                if ($item !== null) {
                    if ($l !== $level) {
                        $state['level'] = $l;
                        $session->update(['state' => $state]);
                    }

                    return $item;
                }
            }
        }

        return null;
    }

    /** @param  list<int>  $exclude */
    private function itemFor(PlacementSession $session, int $topicId, int $difficulty, array $exclude): ?ContentItem
    {
        return ContentItem::query()->with('publishedVersion')->where('topic_id', $topicId)->where('type', 'practice_item')->where('status', 'published')
            ->where('language', $session->language)->whereNotIn('id', $exclude)
            ->orderByRaw('ABS(difficulty - ?)', [$difficulty])->inRandomOrder()->first();
    }

    /**
     * Topic ids per level: [0] this grade up to the current term, [1] one grade below, [2] two below.
     *
     * @return array<int, list<int>>
     */
    private function ladder(PlacementSession $session): array
    {
        $grade = Grade::query()->findOrFail($session->grade_id);
        $below = Grade::query()->where('sort', '<', $grade->sort)->whereNotLike('code', 'EY%')->orderByDesc('sort')->limit(2)->pluck('id')->all();
        $term = $this->calendar->term();
        $topics = fn (int $gradeId, ?int $upToTerm, bool $latestFirst) => Topic::query()->active()->where('grade_id', $gradeId)->where('subject_id', $session->subject_id)
            ->when($upToTerm !== null, fn ($q) => $q->where('term', '<=', $upToTerm))
            ->orderBy('term', $latestFirst ? 'desc' : 'asc')->orderBy('sequence', $latestFirst ? 'desc' : 'asc')->pluck('id')->all();

        return [
            0 => $topics($grade->id, $term, false),
            1 => isset($below[0]) ? $topics($below[0], null, true) : [],
            2 => isset($below[1]) ? $topics($below[1], null, true) : [],
        ];
    }

    private function poolSize(LearnerProfile $learner, Subject $subject): int
    {
        $grade = Grade::query()->find($learner->grade_id);
        if ($grade === null) {
            return 0;
        }
        $grades = Grade::query()->where('sort', '<=', $grade->sort)->whereNotLike('code', 'EY%')->orderByDesc('sort')->limit(3)->pluck('id');

        return ContentItem::query()->where('type', 'practice_item')->where('status', 'published')->where('language', $this->language($learner, $subject))
            ->whereIn('topic_id', Topic::query()->active()->whereIn('grade_id', $grades)->where('subject_id', $subject->id)->select('id'))->count();
    }

    private function language(LearnerProfile $learner, Subject $subject): string
    {
        // A language subject is checked in that language; other subjects in the learner's language when content exists.
        if ($subject->language !== null && $subject->language !== 'sasl') {
            return $subject->language;
        }
        $home = $learner->home_language;

        return $home !== 'en' && ContentItem::query()->where('language', $home)->where('status', 'published')->exists() ? $home : 'en';
    }

    private function isCorrect(ContentVersion $version, mixed $answer): bool
    {
        $body = $version->body;
        if (($body['interaction'] ?? null) === 'multiple_choice') {
            return is_string($answer) && $answer === ($body['correct'] ?? null);
        }
        if (! is_string($answer) && ! is_int($answer) && ! is_float($answer)) {
            return false;
        }
        $given = $this->maths->parseAnswer($answer);
        $key = $this->maths->parseAnswer(is_numeric($body['answer'] ?? null) ? (float) $body['answer'] : (string) ($body['answer'] ?? ''));
        if ($given !== null && $key !== null) {
            return $this->maths->equal($given, $key, is_numeric($body['tolerance'] ?? null) ? (float) $body['tolerance'] : 0.0);
        }

        return mb_strtolower(trim((string) $answer)) === mb_strtolower(trim((string) ($body['answer'] ?? '')));
    }

    /**
     * What the child sees: never the answer, solution or difficulty.
     *
     * @return array<string, mixed>
     */
    private function present(ContentItem $item, PlacementSession $session): array
    {
        $body = $item->publishedVersion !== null ? $item->publishedVersion->body : [];
        $asked = count($session->state['asked'] ?? []);
        $max = ($session->state['little'] ?? false) ? self::LITTLE_MAX : self::MAX;

        return [
            'uuid' => $item->uuid,
            'stem' => $body['stem'] ?? '',
            'interaction' => $body['interaction'] ?? 'multiple_choice',
            'options' => array_map(fn (array $o): array => ['id' => (string) $o['id'], 'text' => (string) $o['text']], array_values(array_filter((array) ($body['options'] ?? []), 'is_array'))),
            'read_aloud' => $body['read_aloud'] ?? $body['stem'] ?? '',
            'progress' => ['answered' => $asked, 'max' => $max],
        ];
    }
}
