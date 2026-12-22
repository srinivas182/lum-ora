<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use App\Domain\Curriculum\LearnerSubjects;
use App\Domain\Curriculum\SchoolCalendar;
use App\Domain\Learners\AgeWorld;
use App\Domain\Mastery\MasteryService;
use App\Domain\Progress\LearningDays;
use App\Models\LearnerProfile;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The revision planner (Sprint 18C, S18-4).
 *
 * Up to each exam date it lays out short sessions (20–30 minutes, at most 2 a
 * day). Weakest topics come first, ranked by test and mock answers in the last
 * 60 days, mastery level and CAPS weight. Each topic comes back after 2–3
 * days and again after a week (spaced repetition) while there is time. The
 * plan is rebuilt after every test or mock and whenever exam dates change;
 * sessions already done, skipped or moved by the learner are kept.
 */
final class RevisionPlanner
{
    public const PER_DAY = 2;

    private const MASTERY_WEAKNESS = ['not_started' => 0.7, 'practising' => 0.9, 'confident' => 0.4, 'mastered' => 0.15];

    public function __construct(private readonly LearnerSubjects $subjects, private readonly SchoolCalendar $calendar, private readonly MasteryService $mastery) {}

    /** @return array<string, mixed> */
    public function view(LearnerProfile $learner): array
    {
        $today = $this->today();
        $sessions = DB::table('revision_sessions')->join('topics', 'topics.id', '=', 'revision_sessions.topic_id')->join('subjects', 'subjects.id', '=', 'revision_sessions.subject_id')
            ->where('revision_sessions.learner_profile_id', $learner->id)->where('revision_sessions.date', '>=', $today->copy()->subDays(7)->toDateString())->orderBy('revision_sessions.date')->orderBy('revision_sessions.id')
            ->get(['revision_sessions.*', 'topics.uuid as topic_uuid', 'topics.title as topic', 'subjects.name as subject'])
            ->map(fn (object $s): array => ['uuid' => (string) $s->uuid, 'date' => (string) $s->date, 'minutes' => (int) $s->minutes, 'round' => (string) $s->round, 'reason' => $s->reason, 'status' => (string) $s->status,
                'topic' => ['uuid' => (string) $s->topic_uuid, 'title' => (string) $s->topic], 'subject' => (string) $s->subject])->all();

        return ['exams' => $this->exams($learner), 'suggested' => $this->suggest($learner), 'sessions' => $sessions,
            'today' => array_values(array_filter($sessions, fn (array $s): bool => $s['date'] === $today->toDateString())), 'per_day' => self::PER_DAY];
    }

    /** @return list<array{id: int, subject: string, subject_code: string, label: ?string, date: string, days: int, source: string}> */
    public function exams(LearnerProfile $learner): array
    {
        $today = $this->today();

        return DB::table('exam_dates')->join('subjects', 'subjects.id', '=', 'exam_dates.subject_id')->where('exam_dates.learner_profile_id', $learner->id)
            ->where('exam_dates.date', '>=', $today->toDateString())->orderBy('exam_dates.date')
            ->get(['exam_dates.*', 'subjects.name as subject', 'subjects.code as subject_code'])
            ->map(fn (object $e): array => ['id' => (int) $e->id, 'subject' => (string) $e->subject, 'subject_code' => (string) $e->subject_code, 'label' => $e->label, 'date' => (string) $e->date,
                'days' => (int) $today->diffInDays(Carbon::parse((string) $e->date)), 'source' => (string) $e->source])->all();
    }

    /**
     * Exam dates from the school calendar for the learner's subjects: the last
     * 10 school days of the current term (the June and November exams fall there).
     *
     * @return list<array{subject: string, subject_code: string, date: string}>
     */
    public function suggest(LearnerProfile $learner): array
    {
        $end = $this->termEnd();
        $date = $end->copy()->subWeekdays(10);
        if ($date->lte($this->today()->copy()->addDays(6))) {
            return [];
        }
        $have = collect($this->exams($learner))->pluck('subject_code')->all();

        return $this->subjects->current($learner)->reject(fn (Subject $s): bool => in_array($s->code, $have, true) || in_array($s->code, ['LO', 'LIFE_SKILLS'], true))
            ->map(fn (Subject $s): array => ['subject' => (string) $s->name, 'subject_code' => (string) $s->code, 'date' => $date->toDateString()])->values()->all();
    }

    /**
     * Replaces the learner's exam dates and rebuilds the plan.
     *
     * @param  list<array{subject: string, label?: ?string, date: string}>  $exams
     */
    public function setExams(LearnerProfile $learner, array $exams, string $source = 'learner'): void
    {
        $mine = $this->subjects->current($learner)->keyBy('code');
        $today = $this->today();
        $rows = [];
        foreach (array_slice($exams, 0, 20) as $e) {
            $subject = $mine->get($e['subject']) ?? throw ValidationException::withMessages(['exams' => 'Choose one of your subjects.']);
            $date = Carbon::parse($e['date']);
            if ($date->lte($today) || $date->gt($today->copy()->addMonths(9))) {
                throw ValidationException::withMessages(['exams' => 'Exam dates must be in the next 9 months.']);
            }
            $rows[] = ['learner_profile_id' => $learner->id, 'subject_id' => $subject->id, 'label' => isset($e['label']) ? mb_substr(trim($e['label']), 0, 60) : null,
                'date' => $date->toDateString(), 'source' => $source, 'created_at' => now(), 'updated_at' => now()];
        }
        DB::transaction(function () use ($learner, $rows): void {
            DB::table('revision_sessions')->where('learner_profile_id', $learner->id)->where('status', 'planned')->delete();
            DB::table('exam_dates')->where('learner_profile_id', $learner->id)->delete();
            DB::table('exam_dates')->insert($rows);
        });
        $this->build($learner);
    }

    /** Rebuilds future planned sessions (done, skipped and learner-moved ones stay). Returns how many were planned. */
    public function build(LearnerProfile $learner): int
    {
        $today = $this->today();
        $exams = DB::table('exam_dates')->where('learner_profile_id', $learner->id)->where('date', '>', $today->toDateString())->orderBy('date')->get();
        DB::table('revision_sessions')->where('learner_profile_id', $learner->id)->where('status', 'planned')->where('moved', false)->where('date', '>', $today->toDateString())->delete();
        if ($exams->isEmpty()) {
            return 0;
        }
        $minutes = $learner->world() === AgeWorld::Future ? 30 : 20;
        $load = DB::table('revision_sessions')->where('learner_profile_id', $learner->id)->where('date', '>', $today->toDateString())->select('date', DB::raw('count(*) as n'))->groupBy('date')->pluck('n', 'date')->map(fn ($n): int => (int) $n)->all();
        $rows = [];
        // Topics already planned (two papers in one subject share them; also sessions the learner moved).
        $planned = DB::table('revision_sessions')->where('learner_profile_id', $learner->id)->where('date', '>', $today->toDateString())->pluck('topic_id')->map(fn ($id): int => (int) $id)->flip()->all();

        // Earliest exam first: it gets the first free days.
        foreach ($exams as $exam) {
            $last = Carbon::parse((string) $exam->date)->subDay();
            $topics = $this->ranked($learner, (int) $exam->subject_id, Carbon::parse((string) $exam->date))->reject(fn (array $t): bool => isset($planned[$t['id']]))->values();
            foreach ($topics as $rank => $t) {
                $planned[$t['id']] = true;
                $first = $this->freeDay($load, $today->copy()->addDay(), $last);
                if ($first === null) {
                    break;
                }
                $plan = [[$first, 'first'], [$first->copy()->addDays(3), 'again'], [$first->copy()->addDays(10), 'last']];
                foreach ($plan as [$day, $round]) {
                    $slot = $this->freeDay($load, $day, $last);
                    if ($slot === null) {
                        break;
                    }
                    $rows[] = ['uuid' => (string) Str::uuid(), 'learner_profile_id' => $learner->id, 'exam_date_id' => (int) $exam->id, 'subject_id' => (int) $exam->subject_id, 'topic_id' => $t['id'],
                        'date' => $slot->toDateString(), 'minutes' => $minutes, 'round' => $round, 'reason' => $round === 'first' ? $t['reason'] : null, 'status' => 'planned', 'moved' => false, 'created_at' => now(), 'updated_at' => now()];
                    $load[$slot->toDateString()] = ($load[$slot->toDateString()] ?? 0) + 1;
                }
                if ($rank >= 11) {
                    break; // 12 topics per exam is plenty in the time
                }
            }
        }
        foreach (array_chunk($rows, 300) as $chunk) {
            DB::table('revision_sessions')->insert($chunk);
        }

        return count($rows);
    }

    /** The learner moves a session to another day (before its exam, at most 2 a day). */
    public function move(LearnerProfile $learner, string $uuid, string $date): void
    {
        $s = DB::table('revision_sessions')->where('learner_profile_id', $learner->id)->where('uuid', $uuid)->first() ?? abort(404);
        $examDate = $s->exam_date_id !== null ? DB::table('exam_dates')->where('id', $s->exam_date_id)->value('date') : null;
        $day = Carbon::parse($date);
        if ($day->lt($this->today()) || ($examDate !== null && $day->gte(Carbon::parse((string) $examDate)))) {
            throw ValidationException::withMessages(['date' => 'Pick a day from today until the day before the exam.']);
        }
        if (DB::table('revision_sessions')->where('learner_profile_id', $learner->id)->where('date', $day->toDateString())->where('id', '!=', $s->id)->count() >= self::PER_DAY) {
            throw ValidationException::withMessages(['date' => 'That day already has 2 revision sessions.']);
        }
        DB::table('revision_sessions')->where('id', $s->id)->update(['date' => $day->toDateString(), 'moved' => true, 'updated_at' => now()]);
    }

    public function mark(LearnerProfile $learner, string $uuid, string $status): void
    {
        $n = DB::table('revision_sessions')->where('learner_profile_id', $learner->id)->where('uuid', $uuid)->update(['status' => $status, 'updated_at' => now()]);
        abort_if($n === 0, 404);
        if ($status === 'done') {
            app(LearningDays::class)->completed($learner->id, now());
        }
    }

    /** @return list<string> Dates in this month with planned revision (for the learning calendar). */
    public function plannedDays(LearnerProfile $learner, string $month): array
    {
        return DB::table('revision_sessions')->where('learner_profile_id', $learner->id)->where('status', 'planned')->where('date', 'like', $month.'-%')
            ->distinct()->orderBy('date')->pluck('date')->map(fn ($d): string => substr((string) $d, 0, 10))->values()->all();
    }

    /** Rebuild after a test or mock, if the learner has exam dates. */
    public function afterResults(int $learnerId): void
    {
        $learner = LearnerProfile::query()->find($learnerId);
        if ($learner !== null && DB::table('exam_dates')->where('learner_profile_id', $learnerId)->where('date', '>', $this->today()->toDateString())->exists()) {
            $this->build($learner);
        }
    }

    /**
     * Topics for an exam, weakest first.
     *
     * @return Collection<int, array{id: int, score: float, reason: string}>
     */
    private function ranked(LearnerProfile $learner, int $subjectId, Carbon $examDate): Collection
    {
        $examTerm = $this->calendar->term($examDate);
        $topics = Topic::query()->active()->where('grade_id', $learner->grade_id)->where('subject_id', $subjectId)->where('term', '<=', $examTerm)->get();
        $answers = DB::table('assessment_responses')->where('learner_profile_id', $learner->id)->whereIn('topic_id', $topics->pluck('id'))->where('answered_at', '>', now()->subDays(60))
            ->whereNotNull(DB::raw('coalesce(assessment_attempt_id, exam_attempt_id)'))
            ->select('topic_id', DB::raw('count(*) as n'), DB::raw('avg(case when correct then 1 else partial end) as got'))->groupBy('topic_id')->get()->keyBy('topic_id');

        return $topics->map(function (Topic $t) use ($learner, $answers): array {
            $level = $this->mastery->level($learner, $t);
            $m = self::MASTERY_WEAKNESS[$level] ?? 0.6;
            $a = $answers->get($t->id);
            $miss = $a !== null && (int) $a->n >= 3 ? 1 - (float) $a->got : null;
            $score = ($miss !== null ? 0.6 * $miss + 0.4 * $m : $m) * (1 + min(10, max(1, (int) $t->weight)) / 10);
            $reason = $miss !== null && $miss >= 0.4 ? sprintf('You got %d%% in recent tests', (int) round((1 - $miss) * 100)) : match ($level) {
                'not_started' => 'Not practised yet', 'practising' => 'Still practising', 'confident' => 'Keep it fresh', default => 'Quick check',
            };

            return ['id' => (int) $t->id, 'score' => round($score, 4), 'reason' => $reason];
        })->sortByDesc('score')->values();
    }

    /** @param array<string, int> $load */
    private function freeDay(array $load, Carbon $from, Carbon $last): ?Carbon
    {
        for ($d = $from->copy(); $d->lte($last); $d->addDay()) {
            if (($load[$d->toDateString()] ?? 0) < self::PER_DAY) {
                return $d->copy();
            }
        }

        return null;
    }

    private function today(): Carbon
    {
        return Carbon::now(LearningDays::ZONE)->startOfDay();
    }

    private function termEnd(): Carbon
    {
        $now = $this->calendar->current($this->today());
        $row = DB::table('school_terms')->where('year', $now['year'])->where('term', $now['term'])->first();

        return $row !== null ? Carbon::parse((string) $row->ends_on) : Carbon::create($now['year'], $now['term'] * 3, 1)->endOfMonth();
    }
}
