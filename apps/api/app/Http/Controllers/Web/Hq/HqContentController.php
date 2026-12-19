<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Ai\AiGateway;
use App\Domain\Content\ContentCoverage;
use App\Domain\Content\ContentEngine;
use App\Domain\Platform\PlatformSettings;
use App\Http\Controllers\Controller;
use App\Jobs\BuildGlossary;
use App\Jobs\ProcessContentItem;
use App\Models\ContentCheck;
use App\Models\ContentItem;
use App\Models\ContentJob;
use App\Models\ContentVersion;
use App\Models\Grade;
use App\Models\Subject;
use App\Models\Topic;
use App\Models\User;
use Database\Seeders\CurriculumSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ → Content (S3-9): coverage per topic, the AI budget, bulk generation,
 * and every item with its versions, checks and reports. Items publish
 * themselves; HQ can edit, withdraw, roll back or try a draft again.
 */
final class HqContentController extends Controller
{
    public function __construct(private readonly ContentEngine $engine, private readonly ContentCoverage $coverage) {}

    public function index(Request $request, AiGateway $ai, PlatformSettings $settings): Response
    {
        Gate::authorize('hq.content');
        $language = $this->language($request);
        $grades = Grade::query()->orderBy('sort')->get(['id', 'code', 'name']);
        $grade = $grades->firstWhere('code', $request->query('grade')) ?? $grades->firstWhere('code', '4') ?? $grades->first();
        abort_if($grade === null, 404);
        $subjects = $grade->subjects()->orderBy('sort')->orderBy('name')->get(['subjects.id', 'subjects.code', 'subjects.name']);
        $subject = $subjects->firstWhere('code', $request->query('subject')) ?? $subjects->firstWhere('code', 'MATH') ?? $subjects->first();

        $topics = $subject === null ? collect() : Topic::query()->active()->where('grade_id', $grade->id)->where('subject_id', $subject->id)->orderBy('term')->orderBy('sequence')->get();
        $cov = $this->coverage->forTopics($topics, $language);
        $jobs = ContentJob::query()->whereIn('topic_id', $topics->pluck('id'))->where('language', $language)->latest('id')->get()->unique('topic_id')->keyBy('topic_id');

        $selected = $topics->firstWhere('uuid', $request->query('topic'));

        return Inertia::render('hq/Content', [
            'grades' => $grades,
            'grade' => $grade->only(['id', 'code', 'name']),
            'subjects' => $subjects->map(fn (Subject $s): array => $s->only(['id', 'code', 'name'])),
            'subject' => $subject?->only(['id', 'code', 'name']),
            'glossary' => $subject === null ? [] : DB::table('glossary_terms')->where('subject_id', $subject->id)->where('language', 'zu')->orderBy('term')
                ->get(['id', 'term', 'translation', 'source', 'status', 'reports'])->map(fn (object $g): array => (array) $g),
            'keepEnglishTerms' => $subject === null ? true : (bool) DB::table('subjects')->where('id', $subject->id)->value('keep_english_terms'),
            'language' => $language,
            'languages' => collect(CurriculumSeeder::LANGUAGES)->except('sasl')->map(fn (string $n, string $c): array => ['code' => $c, 'name' => $n])->values(),
            'target' => $settings->int('content_items_per_topic'),
            'budget' => ['spent' => round($ai->monthSpendUsd(), 2), 'limit' => $settings->int('ai_monthly_budget_usd')],
            'aiReady' => $ai->available(),
            'topics' => $topics->map(fn (Topic $t): array => [
                'uuid' => $t->uuid, 'id' => $t->id, 'term' => $t->term, 'title' => $t->title,
                'coverage' => $cov[$t->id],
                'job' => ($j = $jobs->get($t->id)) !== null ? ['status' => $j->status, 'published' => $j->published, 'failed' => $j->failed, 'note' => $j->note, 'at' => $j->updated_at->diffForHumans()] : null,
            ])->values(),
            'selected' => $selected === null ? null : $this->items($selected, $language),
            'blueprints' => DB::table('test_blueprints')->where(fn ($q) => $q->whereNull('topic_id')->when($selected !== null, fn ($q2) => $q2->orWhere('topic_id', $selected?->id)))
                ->orderByRaw('topic_id IS NOT NULL')->orderBy('kind')->get()
                ->map(fn ($b): array => ['id' => $b->id, 'topic' => $b->topic_id !== null, 'kind' => $b->kind, 'bands' => json_decode($b->bands, true), 'minutes' => $b->minutes, 'calculator' => (bool) $b->calculator, 'pass_percent' => $b->pass_percent]),
        ]);
    }

    /** Test blueprints (Sprint 4C): the defaults, or an override for one topic. */
    public function saveBlueprint(Request $request): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $data = $request->validate([
            'topic_id' => ['nullable', 'exists:topics,id'],
            'kind' => ['required', Rule::in(['check', 'test'])],
            'bands.easy' => ['required', 'integer', 'min:0', 'max:20'],
            'bands.medium' => ['required', 'integer', 'min:0', 'max:20'],
            'bands.hard' => ['required', 'integer', 'min:0', 'max:20'],
            'minutes' => ['required', 'integer', 'min:2', 'max:120'],
            'calculator' => ['boolean'],
            'pass_percent' => ['required', 'integer', 'min:40', 'max:100'],
        ]);
        $total = array_sum($data['bands']);
        if ($total < 3 || $total > 30) {
            return back()->withErrors(['bands.easy' => 'A test needs 3–30 questions.']);
        }
        DB::table('test_blueprints')->updateOrInsert(['topic_id' => $data['topic_id'] ?? null, 'kind' => $data['kind']], [
            'bands' => json_encode($data['bands']), 'minutes' => $data['minutes'], 'calculator' => (bool) ($data['calculator'] ?? false),
            'pass_percent' => $data['pass_percent'], 'updated_at' => now(), 'created_at' => now(),
        ]);
        activity('content')->causedBy($request->user())->withProperties($data)->event('blueprint_saved')->log('Test blueprint saved');

        return back()->with('status', 'Blueprint saved.');
    }

    public function deleteBlueprint(int $blueprint): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        abort_unless(DB::table('test_blueprints')->where('id', $blueprint)->whereNotNull('topic_id')->delete() === 1, 404);

        return back()->with('status', 'This topic uses the default blueprint again.');
    }

    public function fill(Request $request, Topic $topic): RedirectResponse
    {
        Gate::authorize('hq.content');
        $this->ensureAi();
        $queued = $this->coverage->queue($topic, $this->language($request), $this->user($request));

        return back()->with('status', $queued !== null ? "Generating content for “{$topic->title}”." : 'That topic is already being generated.');
    }

    /** Sprint 6B: build the subject's isiZulu glossary (two models agree), or change how terms are shown. */
    public function glossary(Request $request): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $data = $request->validate(['subject_id' => ['required', 'exists:subjects,id'], 'action' => ['required', 'in:build,keep_english,translate_terms']]);
        if ($data['action'] === 'build') {
            $this->ensureAi();
            BuildGlossary::dispatch((int) $data['subject_id'], 'zu');

            return back()->with('status', 'Building the isiZulu glossary. Terms appear here once a second model has checked them.');
        }
        DB::table('subjects')->where('id', $data['subject_id'])->update(['keep_english_terms' => $data['action'] === 'keep_english']);
        activity('content')->causedBy($request->user())->event('glossary_terms_mode')->withProperties($data)->log('Subject term display changed');

        return back()->with('status', 'Saved.');
    }

    public function withdrawTerm(Request $request, int $term): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        DB::table('glossary_terms')->where('id', $term)->update(['status' => 'withdrawn', 'updated_at' => now()]);
        activity('content')->causedBy($request->user())->event('glossary_term_withdrawn')->withProperties(['id' => $term])->log('Glossary term withdrawn');

        return back()->with('status', 'Term withdrawn.');
    }

    public function fillSubject(Request $request): RedirectResponse
    {
        Gate::authorize('hq.content');
        $this->ensureAi();
        $data = $request->validate(['grade_id' => ['required', 'exists:grades,id'], 'subject_id' => ['required', 'exists:subjects,id']]);
        $count = 0;
        foreach (Topic::query()->active()->where('grade_id', $data['grade_id'])->where('subject_id', $data['subject_id'])->get() as $topic) {
            $count += $this->coverage->queue($topic, $this->language($request), $this->user($request)) !== null ? 1 : 0;
        }

        return back()->with('status', "Generating content for {$count} topics.");
    }

    public function update(Request $request, ContentItem $item): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $data = $request->validate(['body' => ['required', 'string', 'max:30000']]);
        $body = json_decode($data['body'], true);
        if (! is_array($body)) {
            return back()->withErrors(['body' => 'That is not valid JSON.']);
        }
        $problems = $this->engine->edit($item, $body, $this->user($request));

        return $problems === []
            ? back()->with('status', 'Saved and published.')
            : back()->with('error', 'Saved as a new version but not published: '.implode(' ', array_slice($problems, 0, 3)));
    }

    public function withdraw(Request $request, ContentItem $item): RedirectResponse
    {
        Gate::authorize('hq.content');
        $this->engine->withdraw($item, 'Withdrawn in HQ', $this->user($request));

        return back()->with('status', 'Withdrawn. A replacement is being written.');
    }

    public function rollback(Request $request, ContentItem $item, ContentVersion $version): RedirectResponse
    {
        Gate::authorize('hq.content.edit');

        return $this->engine->rollback($item, $version, $this->user($request))
            ? back()->with('status', "Version {$version->number} is live again.")
            : back()->with('error', 'Only a version that passed every check can go live.');
    }

    public function retry(ContentItem $item): RedirectResponse
    {
        Gate::authorize('hq.content');
        $this->ensureAi();
        abort_unless($item->status === 'draft', 422, 'Only drafts can be tried again.');
        $item->update(['status' => 'checking', 'attempts' => 0]);
        ProcessContentItem::dispatch($item->id);

        return back()->with('status', 'Trying again.');
    }

    /** @return array<string, mixed> */
    private function items(Topic $topic, string $language): array
    {
        $items = ContentItem::query()->where('topic_id', $topic->id)->where('language', $language)->whereNot('status', 'archived')
            ->with(['versions'])->orderByRaw("CASE type WHEN 'explanation' THEN 0 WHEN 'worked_example' THEN 1 ELSE 2 END")->orderBy('difficulty')->orderBy('id')->get();
        $checks = ContentCheck::query()->whereIn('content_version_id', $items->pluck('current_version_id')->filter())->get()->groupBy('content_version_id');

        return [
            'uuid' => $topic->uuid,
            'title' => $topic->title,
            'items' => $items->map(function (ContentItem $i) use ($checks): array {
                $current = $i->versions->firstWhere('id', $i->current_version_id);

                return [
                    'uuid' => $i->uuid, 'type' => $i->type, 'difficulty' => $i->difficulty, 'status' => $i->status, 'reports' => $i->reports_count,
                    'interaction' => $i->interaction, 'skills' => $i->skills ?? [], 'bloom' => $i->bloom,
                    'source' => $i->source, 'published_version' => $i->versions->firstWhere('id', $i->published_version_id)?->number,
                    'body' => $current?->body,
                    'checks' => ($checks->get($i->current_version_id) ?? collect())->map(fn (ContentCheck $c): array => ['check' => $c->check, 'result' => $c->result, 'details' => $c->details])->values(),
                    'versions' => $i->versions->map(fn (ContentVersion $v): array => ['id' => $v->id, 'number' => $v->number, 'model' => $v->model, 'by_human' => $v->created_by_user_id !== null, 'at' => $v->created_at->toDateTimeString()])->values(),
                ];
            })->values(),
        ];
    }

    private function language(Request $request): string
    {
        $language = (string) $request->input('language', 'en');

        return array_key_exists($language, CurriculumSeeder::LANGUAGES) && $language !== 'sasl' ? $language : 'en';
    }

    private function ensureAi(): void
    {
        abort_unless(app(AiGateway::class)->available(), 422, 'Set up an AI provider in HQ → Integrations first.');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
