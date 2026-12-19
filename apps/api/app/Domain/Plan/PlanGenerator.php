<?php

declare(strict_types=1);

namespace App\Domain\Plan;

use App\Domain\Curriculum\LearnerSubjects;
use App\Domain\Curriculum\SchoolCalendar;
use App\Models\LearnerProfile;
use App\Models\PlacementSession;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The personal plan (spec §5.3).
 *
 * Per subject: this term's topics in CAPS order (the grade path), plus
 * catch-up topics from placement gaps, each inserted just before the first
 * grade topic that needs it ("Needed for Fractions"). Regenerated when
 * placement, grade, subjects or term change; finished items stay finished.
 */
final class PlanGenerator
{
    public function __construct(private readonly LearnerSubjects $subjects, private readonly SchoolCalendar $calendar) {}

    public function generate(LearnerProfile $learner, string $reason): ?int
    {
        if ($learner->grade_id === null || str_starts_with((string) DB::table('grades')->where('id', $learner->grade_id)->value('code'), 'EY')) {
            return null; // Ages 1–3: "Play and explore", no plan.
        }
        ['year' => $year, 'term' => $term] = $this->calendar->current();

        return DB::transaction(function () use ($learner, $reason, $year, $term): int {
            $old = DB::table('learner_plans')->where('learner_profile_id', $learner->id)->where('status', 'active')->pluck('id');
            $finished = DB::table('plan_items')->whereIn('learner_plan_id', $old)->where('status', 'done')->pluck('done_at', 'topic_id');
            DB::table('learner_plans')->whereIn('id', $old)->update(['status' => 'replaced', 'updated_at' => now()]);

            $planId = DB::table('learner_plans')->insertGetId([
                'learner_profile_id' => $learner->id, 'grade_id' => $learner->grade_id, 'year' => $year, 'term' => $term,
                'status' => 'active', 'reason' => $reason, 'created_at' => now(), 'updated_at' => now(),
            ]);

            $rows = [];
            foreach ($this->subjects->current($learner) as $subject) {
                foreach ($this->itemsFor($learner, $subject, $term) as $position => $item) {
                    $done = $finished->get($item['topic_id']);
                    $rows[] = $item + [
                        'learner_plan_id' => $planId, 'subject_id' => $subject->id, 'position' => $position,
                        'status' => $done !== null ? 'done' : 'todo', 'done_at' => $done, 'created_at' => now(), 'updated_at' => now(),
                    ];
                }
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('plan_items')->insert($chunk);
            }

            return $planId;
        });
    }

    /** Regenerates a plan whose term has passed (daily). */
    public function refreshIfTermChanged(LearnerProfile $learner): bool
    {
        $plan = DB::table('learner_plans')->where('learner_profile_id', $learner->id)->where('status', 'active')->first();
        $now = $this->calendar->current();
        if ($plan === null || ((int) $plan->year === $now['year'] && (int) $plan->term === $now['term'] && (int) $plan->grade_id === $learner->grade_id)) {
            return false;
        }
        $this->generate($learner, (int) $plan->grade_id !== $learner->grade_id ? 'grade' : 'term');

        return true;
    }

    /**
     * @return list<array{topic_id: int, kind: string, reason: string|null, needed_for_topic_id: int|null, needs_work: bool}>
     */
    private function itemsFor(LearnerProfile $learner, Subject $subject, int $term): array
    {
        $topics = Topic::query()->active()->where('grade_id', $learner->grade_id)->where('subject_id', $subject->id)->orderBy('term')->orderBy('sequence')->get();
        // This term's topics; if the map has none for it yet, the next term that has.
        $path = $topics->where('term', $term)->values();
        if ($path->isEmpty()) {
            $path = $topics->where('term', '>', $term)->groupBy('term')->first() ?? new Collection;
            $path = $path->values();
        }

        $session = PlacementSession::query()->where('learner_profile_id', $learner->id)->where('subject_id', $subject->id)
            ->where('grade_id', $learner->grade_id)->where('status', 'done')->latest('id')->first();
        $gaps = collect($session !== null ? ($session->gaps ?? []) : []);
        $needsWork = $gaps->where('level', 0)->pluck('topic_id')->all();
        // Catch-up: gaps in earlier grades, and this grade's topics from earlier terms.
        $catchUp = Topic::query()->with('grade')->whereIn('id', $gaps->pluck('topic_id'))->get()
            ->filter(fn (Topic $t): bool => $t->grade_id !== $learner->grade_id || $t->term < $term)
            ->sortBy(fn (Topic $t): string => sprintf('%03d-%d-%03d', $t->grade->sort, $t->term, $t->sequence))->values();

        $prereqs = DB::table('topic_prerequisites')->whereIn('topic_id', $path->pluck('id'))->get()->groupBy('topic_id');
        $placed = [];
        $items = [];
        foreach ($path as $index => $topic) {
            $needed = $catchUp->filter(fn (Topic $c): bool => ! isset($placed[$c->id]) && (
                ($prereqs->get($topic->id)?->contains('requires_topic_id', $c->id) ?? false)
                // Without a prerequisite link, unplaced catch-up goes before the first grade topic.
                || ($index === 0 && ! $this->linkedLater($c->id, $path, $prereqs))
            ));
            foreach ($needed as $c) {
                $placed[$c->id] = true;
                $items[] = ['topic_id' => $c->id, 'kind' => 'catch_up', 'reason' => "Needed for {$topic->title}", 'needed_for_topic_id' => $topic->id, 'needs_work' => true];
            }
            $items[] = ['topic_id' => $topic->id, 'kind' => 'grade', 'reason' => null, 'needed_for_topic_id' => null, 'needs_work' => in_array($topic->id, $needsWork, true)];
        }

        return $items;
    }

    /**
     * @param  Collection<int, Topic>  $path
     * @param  Collection<int|string, Collection<int, \stdClass>>  $prereqs
     */
    private function linkedLater(int $catchUpId, Collection $path, Collection $prereqs): bool
    {
        return $path->contains(fn (Topic $t): bool => $prereqs->get($t->id)?->contains('requires_topic_id', $catchUpId) ?? false);
    }
}
