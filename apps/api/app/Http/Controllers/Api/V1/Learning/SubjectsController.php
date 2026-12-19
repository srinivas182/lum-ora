<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Learning;

use App\Domain\Curriculum\CurriculumAccess;
use App\Domain\Curriculum\LearnerSubjects;
use App\Domain\Plan\PlanGenerator;
use App\Http\Controllers\Controller;
use App\Models\Grade;
use App\Models\LearnerProfile;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The learner's subjects and topics (S3-1, S3-2). A learner sees only their
 * own grade's subjects; earlier grades appear only as catch-up in their plan.
 */
final class SubjectsController extends Controller
{
    public function __construct(private readonly LearnerSubjects $subjects, private readonly CurriculumAccess $access) {}

    public function index(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('view', $learner);

        return response()->json(['data' => $this->present($request, $learner)]);
    }

    public function update(Request $request, LearnerProfile $learner): JsonResponse
    {
        Gate::authorize('personalise', $learner);
        $data = $request->validate(['subjects' => ['required', 'array', 'max:20'], 'subjects.*' => ['string', 'max:24']]);
        /** @var User $user */
        $user = $request->user();
        /** @var list<string> $codes */
        $codes = array_values($data['subjects']);

        $this->subjects->choose($learner, $codes, $user, Gate::allows('manage', $learner));
        if ($learner->onboarded_at !== null) {
            app(PlanGenerator::class)->generate($learner, 'subjects');
        }

        return response()->json(['data' => $this->present($request, $learner)]);
    }

    /** The live topics for one of the learner's subjects, by term. */
    public function topics(LearnerProfile $learner, string $subject): JsonResponse
    {
        Gate::authorize('view', $learner);
        $model = $this->subjects->current($learner)->firstWhere('code', $subject);
        abort_if($model === null, 404, 'This subject is not in the learner’s grade.');

        $topics = Topic::query()->active()->where('grade_id', $learner->grade_id)->where('subject_id', $model->id)
            ->orderBy('term')->orderBy('sequence')->get();

        return response()->json(['data' => [
            'subject' => ['code' => $model->code, 'name' => $model->name],
            'terms' => $topics->groupBy('term')->map(fn ($items, $term): array => [
                'term' => (int) $term,
                'topics' => $items->map(fn (Topic $t): array => ['uuid' => $t->uuid, 'title' => $t->title, 'summary' => $t->summary, 'weeks' => $t->weeks])->values(),
            ])->values(),
        ]]);
    }

    public function topic(LearnerProfile $learner, Topic $topic): JsonResponse
    {
        Gate::authorize('view', $learner);
        abort_unless($this->access->canRead($learner, $topic), 404);
        $topic->load(['outcomes', 'subject', 'grade']);

        return response()->json(['data' => [
            'uuid' => $topic->uuid,
            'title' => $topic->title,
            'summary' => $topic->summary,
            'term' => $topic->term,
            'subject' => ['code' => $topic->subject->code, 'name' => $topic->subject->name],
            'grade' => $topic->grade->name,
            'catch_up' => $topic->grade_id !== $learner->grade_id,
            'outcomes' => $topic->outcomes->pluck('statement'),
        ]]);
    }

    /** @return array<string, mixed> */
    private function present(Request $request, LearnerProfile $learner): array
    {
        $grade = $learner->grade_id !== null ? Grade::query()->find($learner->grade_id) : null;
        $options = $grade !== null ? $this->subjects->options($grade) : [];
        $chosen = $this->subjects->hasChosen($learner);
        $row = fn (Subject $s): array => ['code' => $s->code, 'name' => $s->name, 'language' => $s->language];

        return [
            'grade' => $grade?->only(['code', 'name']),
            'chosen' => $chosen,
            'subjects' => $this->subjects->current($learner)->map($row)->values(),
            'options' => collect($options)->map(fn ($list) => $list->map($row)->values()),
            'rules' => ['electives' => isset($options['elective']) ? LearnerSubjects::ELECTIVES : 0],
            // Grades 10–12: once chosen, only a parent can change them.
            'locked' => isset($options['elective']) && $chosen && ! Gate::forUser($request->user())->allows('manage', $learner),
        ];
    }
}
