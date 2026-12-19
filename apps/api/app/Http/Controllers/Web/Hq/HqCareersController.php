<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Careers\CareerLibrary;
use App\Domain\Careers\CareerWriter;
use App\Http\Controllers\Controller;
use App\Models\Career;
use App\Models\CareerPath;
use App\Models\Subject;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ → Careers (Sprint 8B, spec §4.2): the library with filters, the balance
 * check, and an editor for every field in English and isiZulu. Records are
 * written and fact-checked automatically; HQ can edit (source becomes `hq`
 * and the yearly automatic rewrite then leaves it alone), withdraw, or ask
 * for one to be written now.
 */
final class HqCareersController extends Controller
{
    public function index(Request $request, CareerLibrary $library, CareerWriter $writer): Response
    {
        Gate::authorize('hq.content');
        $status = (string) $request->query('status', '');
        $area = (string) $request->query('area', '');
        $q = trim((string) $request->query('q', ''));

        $query = Career::query()->orderBy('title');
        if (in_array($status, ['draft', 'published', 'withdrawn'], true)) {
            $query->where('status', $status);
        }
        if ($area !== '') {
            $query->whereIn('id', DB::table('career_areas')->where('area', $area)->where('weight', '>=', 0.7)->select('career_id'));
        }
        if ($q !== '') {
            $query->where(fn ($w) => $w->where('title', 'ilike', "%{$q}%")->orWhere('ofo_code', 'like', "{$q}%"));
        }
        if ($request->query('helpers') === '1') {
            $query->whereNotNull('helper_icon');
        }

        $selected = null;
        if (is_string($request->query('career')) && ($c = Career::query()->where('slug', $request->query('career'))->first()) !== null) {
            $selected = [
                'slug' => $c->slug, 'ofo_code' => $c->ofo_code, 'demand' => $c->demand, 'status' => $c->status, 'source_type' => $c->source_type, 'helper_icon' => $c->helper_icon,
                'name' => $c->name ?? ['en' => $c->title], 'about' => $c->about, 'day' => $c->day, 'skills' => $c->skills, 'little' => $c->checks['little'] ?? null,
                'nqf_min' => $c->nqf_min, 'nqf_max' => $c->nqf_max, 'sources' => $c->sources ?? [], 'checked_at' => $c->checked_at?->toDateString(), 'checks' => $c->checks,
                'areas' => $c->areaWeights(),
                'subjects' => DB::table('career_subjects')->where('career_id', $c->id)->pluck('need', 'subject_id')->all(),
                'paths' => CareerPath::query()->where('career_id', $c->id)->orderBy('position')->get(['route', 'nqf', 'description', 'duration'])->toArray(),
            ];
        }

        return Inertia::render('hq/Careers', [
            'canEdit' => Gate::allows('hq.content.edit'),
            'filters' => ['status' => $status, 'area' => $area, 'q' => $q, 'helpers' => $request->query('helpers') === '1'],
            'careers' => $query->limit(300)->get()->map(fn (Career $c): array => [
                'slug' => $c->slug, 'title' => $c->title, 'ofo_code' => $c->ofo_code, 'status' => $c->status, 'demand' => $c->demand, 'source_type' => $c->source_type,
                'helper_icon' => $c->helper_icon, 'checked_at' => $c->checked_at?->toDateString(), 'nqf' => $c->nqf_min === null ? null : ($c->nqf_min === $c->nqf_max ? (string) $c->nqf_min : "{$c->nqf_min}–{$c->nqf_max}"),
                'problems' => $c->status !== 'published' || ($c->checks['review']['pass'] ?? true) === false ? array_slice((array) ($c->checks['review']['problems'] ?? $c->checks['problems'] ?? []), 0, 2) : [],
            ])->values(),
            'selected' => $selected,
            'areas' => DB::table('strength_areas')->orderBy('sort')->get(['key', 'icon', 'name'])->map(fn (object $a): array => ['key' => $a->key, 'icon' => $a->icon, 'name' => (string) (json_decode((string) $a->name, true)['en'] ?? $a->key)])->values(),
            'subjects' => Subject::query()->where('is_active', true)->where('code', 'not like', 'ELDA_%')->orderBy('name')->get(['id', 'name'])->map(fn (Subject $s): array => ['id' => $s->id, 'name' => $s->name])->values(),
            'balance' => $library->balance(),
            'ai' => $writer->available(),
        ]);
    }

    public function update(Request $request, Career $career): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $data = $request->validate([
            'name' => ['required', 'array:en,zu'], 'name.en' => ['required', 'string', 'max:80'], 'name.zu' => ['nullable', 'string', 'max:120'],
            'about' => ['required', 'array:en,zu'], 'about.en' => ['required', 'string', 'max:260'], 'about.zu' => ['required', 'string', 'max:420'],
            'day' => ['required', 'array:en,zu'], 'day.en' => ['required', 'string', 'max:420'], 'day.zu' => ['required', 'string', 'max:680'],
            'skills' => ['required', 'array:en,zu'], 'skills.en' => ['required', 'array', 'min:2', 'max:5'], 'skills.en.*' => ['string', 'max:60'], 'skills.zu' => ['required', 'array', 'max:5'], 'skills.zu.*' => ['string', 'max:90'],
            'helper_icon' => ['nullable', 'string', 'max:16'],
            'areas' => ['required', 'array', 'min:1'], 'areas.*' => ['numeric', 'between:0,1'],
            'subjects' => ['present', 'array'], 'subjects.*' => [Rule::in(['required', 'helpful'])],
            'paths' => ['required', 'array', 'min:1', 'max:4'], 'paths.*.route' => ['required', Rule::in(CareerPath::ROUTES)], 'paths.*.nqf' => ['required', 'integer', 'between:1,10'],
            'paths.*.description' => ['required', 'array:en,zu'], 'paths.*.description.en' => ['required', 'string', 'max:200'], 'paths.*.description.zu' => ['nullable', 'string', 'max:320'], 'paths.*.duration' => ['nullable', 'string', 'max:40'],
            'sources' => ['present', 'array'], 'sources.*.label' => ['required', 'string', 'max:160'], 'sources.*.url' => ['nullable', 'url:https', 'max:300'],
        ]);
        $areaKeys = DB::table('strength_areas')->pluck('key')->all();
        abort_if(array_diff(array_keys($data['areas']), $areaKeys) !== [], 422);
        abort_if(Subject::query()->whereIn('id', array_keys($data['subjects']))->count() !== count($data['subjects']), 422);

        DB::transaction(function () use ($career, $data): void {
            $career->forceFill([
                'name' => $data['name'], 'title' => $data['name']['en'], 'about' => $data['about'], 'summary' => $data['about']['en'], 'day' => $data['day'],
                'skills' => ['en' => array_values($data['skills']['en']), 'zu' => array_values($data['skills']['zu'])], 'helper_icon' => $data['helper_icon'] ?: null,
                'sources' => array_values(array_map(fn (array $s): array => ['label' => $s['label'], 'url' => (string) ($s['url'] ?? '')], $data['sources'])),
                'nqf_min' => min(array_column($data['paths'], 'nqf')), 'nqf_max' => max(array_column($data['paths'], 'nqf')),
                'strengths' => array_keys(array_filter($data['areas'], fn ($w): bool => (float) $w >= 0.5)),
                'source_type' => 'hq', 'status' => 'published', 'checked_at' => now()->toDateString(),
            ])->save();
            DB::table('career_areas')->where('career_id', $career->id)->delete();
            foreach ($data['areas'] as $area => $w) {
                if ((float) $w > 0) {
                    DB::table('career_areas')->insert(['career_id' => $career->id, 'area' => $area, 'weight' => (float) $w]);
                }
            }
            DB::table('career_subjects')->where('career_id', $career->id)->delete();
            foreach ($data['subjects'] as $id => $need) {
                DB::table('career_subjects')->insert(['career_id' => $career->id, 'subject_id' => (int) $id, 'need' => $need]);
            }
            CareerPath::query()->where('career_id', $career->id)->delete();
            foreach (array_values($data['paths']) as $i => $p) {
                CareerPath::create(['career_id' => $career->id, 'route' => $p['route'], 'nqf' => (int) $p['nqf'], 'description' => ['en' => $p['description']['en'], 'zu' => (string) ($p['description']['zu'] ?? '')], 'duration' => $p['duration'] ?? null, 'position' => $i + 1]);
            }
        });
        activity('careers')->causedBy($request->user())->withProperties(['career' => $career->slug])->event('career_saved')->log('Career saved');

        return back()->with('success', 'Career saved and published.');
    }

    public function status(Request $request, Career $career): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $data = $request->validate(['status' => ['required', Rule::in(['published', 'withdrawn'])]]);
        abort_if($data['status'] === 'published' && $career->about === null, 422, 'This career has not been written yet.');
        $career->forceFill(['status' => $data['status']])->save();
        activity('careers')->causedBy($request->user())->withProperties(['career' => $career->slug, 'status' => $data['status']])->event('career_status')->log('Career status changed');

        return back()->with('success', $data['status'] === 'withdrawn' ? 'Career withdrawn.' : 'Career published.');
    }

    public function write(Request $request, Career $career, CareerWriter $writer): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        abort_unless($writer->available(), 422, 'No AI provider is connected.');
        $ok = $writer->write($career);
        activity('careers')->causedBy($request->user())->withProperties(['career' => $career->slug, 'passed' => $ok])->event('career_written')->log('Career written now');

        return back()->with($ok ? 'success' : 'error', $ok ? 'Written, checked and published.' : 'Written, but it did not pass the checks yet. See the problems below.');
    }
}
