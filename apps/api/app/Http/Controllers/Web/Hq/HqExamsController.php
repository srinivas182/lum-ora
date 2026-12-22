<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Http\Controllers\Controller;
use App\Models\Subject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ → Exams (Sprint 18B): matric mock paper outlines (time, marks, sections
 * with the topic words they draw questions from) and how mocks are going.
 */
final class HqExamsController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('hq.content');
        $counts = DB::table('exam_attempts')->whereNotNull('exam_paper_id')->where('status', 'done')->select('exam_paper_id', DB::raw('count(*) as n'), DB::raw('avg(score) as avg'))->groupBy('exam_paper_id')->get()->keyBy('exam_paper_id');

        return Inertia::render('hq/Exams', [
            'canEdit' => Gate::allows('hq.content.edit'),
            'papers' => DB::table('exam_papers')->join('subjects', 'subjects.id', '=', 'exam_papers.subject_id')->orderBy('subjects.name')->orderBy('exam_papers.code')
                ->get(['exam_papers.*', 'subjects.name as subject', 'subjects.code as subject_code'])
                ->map(fn (object $p): array => ['id' => (int) $p->id, 'subject' => (string) $p->subject, 'subject_code' => (string) $p->subject_code, 'grade' => (string) $p->grade_code, 'code' => (string) $p->code, 'title' => (string) $p->title,
                    'minutes' => (int) $p->minutes, 'total_marks' => (int) $p->total_marks, 'sections' => json_decode((string) $p->sections, true), 'active' => (bool) $p->active,
                    'sat' => (int) ($counts[$p->id]->n ?? 0), 'average' => isset($counts[$p->id]) ? round((float) $counts[$p->id]->avg) : null])->all(),
            'subjects' => Subject::query()->orderBy('name')->get(['code', 'name']),
            'week' => ['started' => DB::table('exam_attempts')->where('created_at', '>', now()->subWeek())->count(), 'finished' => DB::table('exam_attempts')->where('finished_at', '>', now()->subWeek())->count()],
        ]);
    }

    public function save(Request $request, ?int $paper = null): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $data = $request->validate([
            'subject' => [$paper === null ? 'required' : 'nullable', 'string', 'exists:subjects,code'], 'code' => [$paper === null ? 'required' : 'nullable', 'string', 'max:8'],
            'title' => ['required', 'string', 'max:120'], 'minutes' => ['required', 'integer', 'between:15,240'], 'active' => ['boolean'],
            'sections' => ['required', 'array', 'min:1', 'max:12'], 'sections.*.title' => ['required', 'string', 'max:120'], 'sections.*.marks' => ['required', 'integer', 'between:1,200'],
            'sections.*.keywords' => ['array', 'max:20'], 'sections.*.keywords.*' => ['string', 'max:40'],
        ]);
        $sections = array_map(fn (array $s): array => ['title' => $s['title'], 'marks' => (int) $s['marks'], 'keywords' => array_values(array_filter(array_map(fn ($k): string => mb_strtolower(trim((string) $k)), (array) ($s['keywords'] ?? []))))], $data['sections']);
        $total = array_sum(array_column($sections, 'marks'));
        if ($total > 300) {
            throw ValidationException::withMessages(['sections' => 'A paper can have at most 300 marks.']);
        }
        $row = ['title' => $data['title'], 'minutes' => $data['minutes'], 'total_marks' => $total, 'sections' => json_encode($sections), 'active' => (bool) ($data['active'] ?? true), 'updated_at' => now()];
        if ($paper === null) {
            DB::table('exam_papers')->insert($row + ['subject_id' => Subject::query()->where('code', $data['subject'])->value('id'), 'grade_code' => '12', 'code' => strtoupper((string) $data['code']), 'created_at' => now()]);
        } else {
            DB::table('exam_papers')->where('id', $paper)->update($row);
        }
        activity('content')->causedBy($request->user())->withProperties(['paper' => $paper, 'title' => $data['title']])->event('exam_paper_saved')->log('Exam paper outline saved');

        return back()->with('status', 'Paper saved.');
    }
}
