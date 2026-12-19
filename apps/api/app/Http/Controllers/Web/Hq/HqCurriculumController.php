<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Ai\AiGateway;
use App\Domain\Curriculum\CurriculumBuilder;
use App\Domain\Curriculum\SchoolCalendar;
use App\Http\Controllers\Controller;
use App\Jobs\BuildCurriculumFromDocument;
use App\Models\CurriculumVersion;
use App\Models\Grade;
use App\Models\Subject;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ → Curriculum (S3-8): every grade's subjects, the live topic list per
 * subject, versions, DBE document reading, CSV import, topic editing and
 * prerequisites. Admins and content editors.
 */
final class HqCurriculumController extends Controller
{
    public function __construct(private readonly CurriculumBuilder $builder) {}

    public function index(Request $request, AiGateway $ai): Response
    {
        Gate::authorize('hq.curriculum');
        $grades = Grade::query()->orderBy('sort')->get(['id', 'code', 'name']);
        $grade = $grades->firstWhere('code', $request->query('grade')) ?? $grades->firstWhere('code', '4') ?? $grades->first();
        abort_if($grade === null, 404);

        $live = CurriculumVersion::query()->where('grade_id', $grade->id)->where('status', 'active')->withCount('topics')->get()->keyBy('subject_id');
        $subjects = $grade->subjects()->orderBy('sort')->orderBy('name')->get()->map(fn (Subject $s): array => [
            'id' => $s->id,
            'code' => $s->code,
            'name' => $s->name,
            'selection' => (string) $s->pivot?->getAttribute('selection'),
            'topics' => (int) ($live->get($s->id)->topics_count ?? 0),
        ])->sortBy(fn (array $s): string => array_search($s['selection'], ['fixed', 'maths', 'elective', 'home_language', 'additional_language'], true).$s['name'])->values();
        $subject = $subjects->firstWhere('code', $request->query('subject')) ?? $subjects->first();

        $versions = [];
        $topics = [];
        if ($subject !== null) {
            $versions = CurriculumVersion::query()->where('grade_id', $grade->id)->where('subject_id', $subject['id'])->latest('id')->limit(10)->get()
                ->map(fn (CurriculumVersion $v): array => [
                    'id' => $v->id, 'label' => $v->label, 'status' => $v->status, 'source' => $v->source, 'file' => $v->source_file,
                    'checks' => $v->checks, 'created_at' => $v->created_at->toDateTimeString(),
                ]);
            $version = CurriculumVersion::query()->find($request->integer('version')) ?? $live->get($subject['id']) ?? CurriculumVersion::query()->where('grade_id', $grade->id)->where('subject_id', $subject['id'])->latest('id')->first();
            $topics = $version === null ? [] : Topic::query()->where('curriculum_version_id', $version->id)->with(['outcomes', 'prerequisites.grade'])->orderBy('term')->orderBy('sequence')->get()
                ->map(fn (Topic $t): array => [
                    'id' => $t->id, 'term' => $t->term, 'sequence' => $t->sequence, 'title' => $t->title, 'weeks' => $t->weeks,
                    'caps_reference' => $t->caps_reference, 'summary' => $t->summary,
                    'outcomes' => $t->outcomes->pluck('statement'),
                    'prerequisites' => $t->prerequisites->map(fn (Topic $p): array => ['id' => $p->id, 'title' => $p->title, 'grade' => $p->grade->name, 'strength' => $p->pivot?->getAttribute('strength')]),
                ]);
            $versions = ['list' => $versions, 'shown' => $version?->id];
        }

        return Inertia::render('hq/Curriculum', [
            'grades' => $grades,
            'grade' => $grade->only(['id', 'code', 'name']),
            'subjects' => $subjects,
            'subject' => $subject,
            'versions' => $versions,
            'topics' => $topics,
            'aiReady' => $ai->available(),
            'calendar' => collect([now()->year, now()->year + 1])->map(fn (int $y): array => [
                'year' => $y,
                'terms' => DB::table('school_terms')->where('year', $y)->orderBy('term')->get(['term', 'starts_on', 'ends_on'])
                    ->map(fn ($t): array => ['term' => (int) $t->term, 'starts_on' => (string) $t->starts_on, 'ends_on' => (string) $t->ends_on])->values(),
            ]),
            'currentTerm' => app(SchoolCalendar::class)->current(),
        ]);
    }

    /** HQ → Curriculum → School calendar: the four term dates for a year. */
    public function calendar(Request $request): RedirectResponse
    {
        Gate::authorize('hq.curriculum');
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2026', 'max:2040'],
            'terms' => ['required', 'array', 'size:4'],
            'terms.*.starts_on' => ['required', 'date_format:Y-m-d'],
            'terms.*.ends_on' => ['required', 'date_format:Y-m-d'],
        ]);
        $previousEnd = null;
        foreach (array_values($data['terms']) as $i => $t) {
            $n = $i + 1;
            if (substr($t['starts_on'], 0, 4) !== (string) $data['year'] || substr($t['ends_on'], 0, 4) !== (string) $data['year']) {
                return back()->withErrors(["terms.{$i}.starts_on" => "Term {$n} must fall in {$data['year']}."]);
            }
            if ($t['ends_on'] <= $t['starts_on'] || ($previousEnd !== null && $t['starts_on'] <= $previousEnd)) {
                return back()->withErrors(["terms.{$i}.starts_on" => "Term {$n} must start after the previous term ends and end after it starts."]);
            }
            $previousEnd = $t['ends_on'];
        }
        DB::transaction(function () use ($data): void {
            foreach (array_values($data['terms']) as $i => $t) {
                DB::table('school_terms')->updateOrInsert(['year' => $data['year'], 'term' => $i + 1], ['starts_on' => $t['starts_on'], 'ends_on' => $t['ends_on'], 'updated_at' => now(), 'created_at' => now()]);
            }
        });
        activity('curriculum')->causedBy($request->user())->withProperties(['year' => $data['year']])->event('calendar_updated')->log('School calendar updated');

        return back()->with('status', "School calendar for {$data['year']} saved. Plans move to a new term the night it starts.");
    }

    public function upload(Request $request): RedirectResponse
    {
        Gate::authorize('hq.curriculum');
        $data = $request->validate([
            'grade_id' => ['required', 'exists:grades,id'],
            'subject_id' => ['required', 'exists:subjects,id'],
            'file' => ['required', 'file', 'max:30720', 'mimes:pdf,csv,txt'],
        ]);
        $file = $request->file('file');
        abort_if($file === null || is_array($file), 422);
        $grade = Grade::query()->findOrFail($data['grade_id']);
        $subject = Subject::query()->findOrFail($data['subject_id']);
        $name = Str::limit($file->getClientOriginalName(), 180, '');

        if ($file->getClientOriginalExtension() === 'pdf' || $file->getMimeType() === 'application/pdf') {
            $path = $file->store('curriculum-uploads', 'local');
            abort_if($path === false, 500);
            BuildCurriculumFromDocument::dispatch($grade->id, $subject->id, $path, $name, $request->user()?->id);

            return back()->with('status', 'Reading the document. The new version appears here in a few minutes.');
        }

        $draft = $this->builder->draftFromCsv((string) $file->get());
        if ($request->boolean('dry_run')) {
            $checks = $draft->check();

            return back()->with($checks['errors'] === [] ? 'status' : 'error', $checks['errors'] === []
                ? "The CSV is fine: {$checks['topics']} topics over ".count($checks['terms']).' terms.'
                : 'The CSV has problems: '.implode(' ', array_slice($checks['errors'], 0, 3)));
        }
        $version = $this->builder->save($grade, $subject, $draft, 'csv', $name, $request->user());

        return back()->with($version->status === 'active' ? 'status' : 'error', $version->status === 'active' ? "{$version->label} is live." : "{$version->label} did not pass the checks.");
    }

    public function activate(Request $request, CurriculumVersion $version): RedirectResponse
    {
        Gate::authorize('hq.curriculum');
        $this->builder->activate($version, $request->user());

        return back()->with('status', "{$version->label} is live.");
    }

    public function updateTopic(Request $request, Topic $topic): RedirectResponse
    {
        Gate::authorize('hq.curriculum');
        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:160'],
            'weeks' => ['nullable', 'integer', 'min:0', 'max:20'],
            'summary' => ['nullable', 'string', 'max:1000'],
            'caps_reference' => ['nullable', 'string', 'max:60'],
            'outcomes' => ['array', 'max:20'],
            'outcomes.*' => ['string', 'min:3', 'max:500'],
        ]);
        DB::transaction(function () use ($topic, $data): void {
            $topic->update(collect($data)->only(['title', 'weeks', 'summary', 'caps_reference'])->all());
            $topic->outcomes()->delete();
            foreach (array_values($data['outcomes'] ?? []) as $i => $statement) {
                $topic->outcomes()->create(['statement' => $statement, 'sort' => $i]);
            }
        });
        activity('curriculum')->performedOn($topic)->causedBy($request->user())->event('topic_updated')->log('Topic updated');

        return back()->with('status', 'Topic saved.');
    }

    public function addPrerequisite(Request $request, Topic $topic): RedirectResponse
    {
        Gate::authorize('hq.curriculum');
        $data = $request->validate([
            'requires_topic_id' => ['required', 'integer', 'exists:topics,id'],
            'strength' => ['required', Rule::in(['essential', 'helpful'])],
        ]);
        $this->builder->addPrerequisite($topic, Topic::query()->findOrFail($data['requires_topic_id']), $data['strength']);

        return back()->with('status', 'Prerequisite added.');
    }

    public function removePrerequisite(Topic $topic, Topic $requires): RedirectResponse
    {
        Gate::authorize('hq.curriculum');
        $topic->prerequisites()->detach($requires->id);

        return back()->with('status', 'Prerequisite removed.');
    }

    /** Topic search for the prerequisite picker (same subject, this grade and below). */
    public function search(Request $request, Topic $topic): JsonResponse
    {
        Gate::authorize('hq.curriculum');
        $sort = (int) Grade::query()->whereKey($topic->grade_id)->value('sort');
        $results = Topic::query()->active()->where('subject_id', $topic->subject_id)->whereKeyNot($topic->id)
            ->whereHas('grade', fn ($g) => $g->where('sort', '<=', $sort))
            ->when($request->string('q')->toString() !== '', fn ($q) => $q->where('title', 'ilike', '%'.$request->string('q')->toString().'%'))
            ->with('grade:id,name')->limit(20)->get()
            ->map(fn (Topic $t): array => ['id' => $t->id, 'title' => $t->title, 'grade' => $t->grade->name, 'term' => $t->term]);

        return response()->json(['data' => $results]);
    }
}
