<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Curriculum\LearnerSubjects;
use App\Domain\Mastery\MasteryService;
use App\Domain\Plan\PlanGenerator;
use App\Http\Controllers\Controller;
use App\Models\LearnerProfile;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** The personal plan (§5.3), for the learner and the parent ("Why this?"). */
final class LearningPlanController extends Controller
{
    public function __construct(private readonly PlanGenerator $plans) {}

    public function show(LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);
        $this->plans->refreshIfTermChanged($learner);
        $plan = DB::table('learner_plans')->where('learner_profile_id', $learner->id)->where('status', 'active')->first();
        if ($plan === null && $learner->onboarded_at !== null && $this->plans->generate($learner, 'onboarding') !== null) {
            $plan = DB::table('learner_plans')->where('learner_profile_id', $learner->id)->where('status', 'active')->first();
        }
        if ($plan === null) {
            return response()->json(['data' => ['available' => false, 'subjects' => [], 'today' => []]]);
        }

        $items = DB::table('plan_items')->where('learner_plan_id', $plan->id)->orderBy('subject_id')->orderBy('position')->get();
        $topics = Topic::query()->with('grade:id,name')->whereIn('id', $items->pluck('topic_id')->merge($items->pluck('needed_for_topic_id'))->filter()->unique())->get()->keyBy('id');
        $published = DB::table('content_items')->whereIn('topic_id', $items->pluck('topic_id'))->where('status', 'published')->whereIn('type', ['explanation', 'worked_example'])->distinct()->pluck('topic_id')->flip();

        $levels = app(MasteryService::class)->forLearner($learner);
        $present = fn (object $i): array => $this->item($i, $topics, $published) + ['mastery' => $levels[(int) $i->topic_id]['level'] ?? 'not_started', 'review_due' => $levels[(int) $i->topic_id]['review_due'] ?? false];

        // S3-6: every subject the learner takes is listed; one without topics yet says "Coming soon".
        $grouped = $items->groupBy('subject_id');
        $bySubject = app(LearnerSubjects::class)->current($learner)->map(function (Subject $s) use ($grouped, $present): array {
            $list = $grouped->get($s->id, collect());

            return [
                'code' => $s->code,
                'name' => $s->name,
                'items' => $list->map($present)->values(),
                'done' => $list->where('status', 'done')->count(),
                'total' => $list->count(),
            ];
        })->values();

        // "Today": the next unfinished item from up to three subjects, catch-up first.
        $today = $items->where('status', 'todo')->groupBy('subject_id')->map(fn ($list) => $list->first())->sortBy(fn ($i) => $i->kind === 'catch_up' ? 0 : 1)->take(3)->map($present)->values();

        return response()->json(['data' => [
            'available' => true,
            'year' => (int) $plan->year,
            'term' => (int) $plan->term,
            'updated_at' => $plan->updated_at,
            'subjects' => $bySubject,
            'today' => $today,
        ]]);
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Collection<int, Topic>  $topics
     * @param  Collection<int|string, int>  $published
     * @return array<string, mixed>
     */
    private function item(object $i, \Illuminate\Database\Eloquent\Collection $topics, Collection $published): array
    {
        $topicId = (int) ($i->topic_id ?? 0);
        $t = $topics->get($topicId);

        return [
            'topic' => $t?->uuid, 'title' => $t?->title, 'grade' => $t?->grade->name, 'term' => $t?->term,
            'kind' => $i->kind ?? 'grade', 'reason' => $i->reason ?? null, 'needs_work' => (bool) ($i->needs_work ?? false), 'status' => $i->status ?? 'todo',
            'ready' => $published->has($topicId),
        ];
    }
}
