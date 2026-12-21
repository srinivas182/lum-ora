<?php

declare(strict_types=1);

namespace App\Domain\Schools;

use App\Domain\Access\Role;
use App\Domain\Consent\ConsentLedger;
use App\Domain\Consent\ConsentPurpose;
use App\Domain\Family\ParentDashboard;
use App\Models\LearnerProfile;
use App\Models\School;
use App\Models\SchoolClass;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * School Hub dashboards (Sprint 11C, S11-5): monitoring only. Progress,
 * weak topics, engagement and simple flags for a class and its learners,
 * never chats, safety details, payments or family contacts. Every read
 * starts from the viewer's own membership (educators: their own classes).
 */
final class SchoolDashboard
{
    /** A topic counts as weak for a learner below this share right, over the last 30 days. */
    public const WEAK_BELOW = 0.6;

    /** And at least this many answers on it. */
    public const WEAK_MIN_ANSWERS = 3;

    public function __construct(private readonly SchoolHub $hub, private readonly ParentDashboard $family, private readonly ConsentLedger $consents) {}

    /** The class if the viewer may see it, else null (404 for the caller). */
    public function classFor(User $viewer, School $school, string $uuid): ?SchoolClass
    {
        $role = $this->hub->membership($viewer, $school);
        if ($role === null) {
            return null;
        }
        $class = SchoolClass::query()->with('grade')->where('school_id', $school->id)->where('uuid', $uuid)->whereNull('archived_at')->first();
        if ($class === null || ($role === Role::SchoolEducator->value && $class->educator_user_id !== $viewer->id)) {
            return null;
        }

        return $class;
    }

    /** @return array<string, mixed> */
    public function classView(SchoolClass $class): array
    {
        $learners = $this->learners($class);
        $ids = $learners->pluck('id')->all();
        $today = Carbon::now('Africa/Johannesburg')->startOfDay();
        $days = DB::table('learning_days')->whereIn('learner_profile_id', $ids)->where('date', '>=', $today->copy()->subDays(29)->toDateString())
            ->get(['learner_profile_id', 'date', 'seconds'])->groupBy('learner_profile_id');
        $last = DB::table('learning_days')->whereIn('learner_profile_id', $ids)->select('learner_profile_id', DB::raw('max(date) as last'))->groupBy('learner_profile_id')->pluck('last', 'learner_profile_id');
        $mastery = DB::table('topic_mastery')->whereIn('learner_profile_id', $ids)->select('learner_profile_id', 'level', DB::raw('count(*) as n'))->groupBy('learner_profile_id', 'level')->get()->groupBy('learner_profile_id');
        $weak = $this->weakPairs($ids);
        $weakByLearner = $weak->groupBy('learner');
        $since7 = $today->copy()->subDays(6)->toDateString();

        $rows = $learners->map(function (LearnerProfile $l) use ($days, $last, $mastery, $weakByLearner, $since7): array {
            $d = collect($days->get($l->id, []));
            $levels = collect($mastery->get($l->id, []))->pluck('n', 'level');
            $lastDate = $last->get($l->id);
            $weakTopics = collect($weakByLearner->get($l->id, []));
            $flags = [];
            if ($lastDate === null || (string) $lastDate < $since7) {
                $flags[] = 'inactive';
            }
            if ($weakTopics->count() >= 3) {
                $flags[] = 'struggling';
            }

            return [
                'uuid' => $l->uuid, 'name' => $l->first_name, 'grade' => $l->grade?->name,
                'days_7' => $d->where('date', '>=', $since7)->count(), 'minutes_7' => (int) ceil($d->where('date', '>=', $since7)->sum('seconds') / 60),
                'days_30' => $d->count(), 'minutes_30' => (int) ceil($d->sum('seconds') / 60),
                'last_active' => $lastDate !== null ? (string) $lastDate : null,
                'practising' => (int) $levels->get('practising', 0), 'confident' => (int) $levels->get('confident', 0), 'mastered' => (int) $levels->get('mastered', 0),
                'weak' => $weakTopics->count(), 'flags' => $flags,
            ];
        })->values();

        $topics = $weak->groupBy('topic')->map(fn (Collection $g, $topic): array => ['topic' => (int) $topic, 'learners' => $g->count()])
            ->sortByDesc('learners')->take(10)->values();
        $meta = DB::table('topics')->join('subjects', 'subjects.id', '=', 'topics.subject_id')->whereIn('topics.id', $topics->pluck('topic'))->get(['topics.id', 'topics.title', 'topics.term', 'subjects.name as subject'])->keyBy('id');

        return [
            'class' => ['uuid' => $class->uuid, 'name' => $class->name, 'grade' => $class->grade?->name, 'code' => $class->code],
            'summary' => [
                'learners' => $rows->count(),
                'active_7' => $rows->where('days_7', '>', 0)->count(),
                'minutes_7' => $rows->sum('minutes_7'),
                'mastered' => $rows->sum('mastered'),
                'flagged' => $rows->filter(fn (array $r): bool => $r['flags'] !== [])->count(),
            ],
            'learners' => $rows->all(),
            'weak_topics' => $topics->map(fn (array $t): array => ['title' => (string) ($meta[$t['topic']]->title ?? ''), 'subject' => (string) ($meta[$t['topic']]->subject ?? ''), 'term' => $meta[$t['topic']]->term ?? null,
                'learners' => $t['learners'], 'share' => $rows->count() > 0 ? round($t['learners'] / $rows->count(), 2) : 0])->all(),
        ];
    }

    /**
     * One learner, for their educator: the family's learning view without
     * chats, Lum AI, controls, approvals or home tips.
     *
     * @return array<string, mixed>|null
     */
    public function learnerView(SchoolClass $class, string $uuid): ?array
    {
        $learner = $this->learners($class)->firstWhere('uuid', $uuid);
        if ($learner === null) {
            return null;
        }
        $view = $this->family->child($learner);

        return [
            'learner' => ['uuid' => $learner->uuid, 'first_name' => $learner->first_name, 'grade' => $learner->grade?->name],
            'week' => $view['week'],
            'mastery_changes' => $view['mastery_changes'],
            'by_subject' => $view['by_subject'],
            'weak' => array_map(fn (array $w): array => array_diff_key($w, ['tip' => true]), (array) $view['weak']),
        ];
    }

    /** CSV of the class view (what the screen shows, nothing more). */
    public function csv(SchoolClass $class): string
    {
        $view = $this->classView($class);
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            return '';
        }
        fputcsv($out, ['Learner', 'Grade', 'Learning days (7)', 'Minutes (7)', 'Learning days (30)', 'Minutes (30)', 'Last active', 'Practising', 'Confident', 'Mastered', 'Weak topics', 'Flags'], escape: '');
        foreach ($view['learners'] as $r) {
            fputcsv($out, [self::cell($r['name']), $r['grade'], $r['days_7'], $r['minutes_7'], $r['days_30'], $r['minutes_30'], $r['last_active'], $r['practising'], $r['confident'], $r['mastered'], $r['weak'], implode(' ', $r['flags'])], escape: '');
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }

    /**
     * Learners linked to the class now, with the school-sharing consent in force.
     *
     * @return EloquentCollection<int, LearnerProfile>
     */
    private function learners(SchoolClass $class): EloquentCollection
    {
        $ids = DB::table('school_learners')->where('school_class_id', $class->id)->whereNull('left_at')->pluck('learner_profile_id');

        // Sorted in PHP so the order is the same whatever the database collation.
        return LearnerProfile::query()->with('grade')->whereIn('id', $ids)->get()
            ->filter(fn (LearnerProfile $l): bool => $this->consents->isGranted($l, ConsentPurpose::SchoolSharing))
            ->sortBy(fn (LearnerProfile $l): string => mb_strtolower($l->first_name).'|'.$l->uuid, SORT_STRING)->values();
    }

    /**
     * Learner–topic pairs that are weak over the last 30 days.
     *
     * @param  list<int>  $ids
     * @return Collection<int, array{learner: int, topic: int}>
     */
    private function weakPairs(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }
        $mastered = DB::table('topic_mastery')->whereIn('learner_profile_id', $ids)->where('level', 'mastered')->get(['learner_profile_id', 'topic_id'])
            ->map(fn (object $r): string => $r->learner_profile_id.'|'.$r->topic_id)->flip();

        return DB::table('assessment_responses')->whereIn('learner_profile_id', $ids)->where('answered_at', '>', now()->subDays(30))
            ->select('learner_profile_id', 'topic_id', DB::raw('count(*) as n'), DB::raw('avg(case when correct then 1 else coalesce(partial, 0) end) as score'))
            ->groupBy('learner_profile_id', 'topic_id')->get()
            ->filter(fn (object $r): bool => (int) $r->n >= self::WEAK_MIN_ANSWERS && (float) $r->score < self::WEAK_BELOW && ! $mastered->has($r->learner_profile_id.'|'.$r->topic_id))
            ->map(fn (object $r): array => ['learner' => (int) $r->learner_profile_id, 'topic' => (int) $r->topic_id])->values();
    }

    /** Stops spreadsheet formulas in names (CSV injection). */
    private static function cell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
