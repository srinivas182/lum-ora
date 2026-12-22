<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Competitions\Competitions;
use App\Http\Controllers\Controller;
use App\Models\Competition;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** HQ → Competitions (Sprint 19C): set up competitions, add judges, check scores and publish results. */
final class HqCompetitionsController extends Controller
{
    public function __construct(private readonly Competitions $competitions) {}

    public function index(): Response
    {
        Gate::authorize('hq.content');
        $list = Competition::query()->with('challenge')->orderByDesc('opens_at')->get()->map(fn (Competition $c): array => [
            'uuid' => $c->uuid, 'title' => $c->title, 'brief' => $c->brief, 'prize' => $c->prize, 'rules' => $c->rules, 'rubric' => $c->rubric, 'engine' => $c->engine,
            'artboard' => $this->artboard($c), 'age_from' => $c->age_from, 'age_to' => $c->age_to, 'grades' => $c->grades ?? [], 'status' => $c->status,
            'opens_at' => $c->opens_at->toIso8601String(), 'closes_at' => $c->closes_at->toIso8601String(), 'judging_closes_at' => $c->judging_closes_at->toIso8601String(),
            'counts' => DB::table('competition_entries')->where('competition_id', $c->id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'judges' => DB::table('competition_judges')->join('users', 'users.id', '=', 'competition_judges.user_id')->where('competition_id', $c->id)->get(['users.name', 'users.email']),
            'results' => now()->gt($c->closes_at) ? $this->competitions->results($c) : [],
        ])->all();

        return Inertia::render('hq/Competitions', ['canEdit' => Gate::allows('hq.content.edit'), 'competitions' => $list]);
    }

    public function save(Request $request, ?Competition $competition = null): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $text = fn (int $max): array => ['required', 'array:en,zu', 'required_array_keys:en'];
        $data = $request->validate([
            'title' => $text(80), 'title.en' => ['required', 'string', 'max:80'], 'title.zu' => ['nullable', 'string', 'max:80'],
            'brief' => $text(800), 'brief.en' => ['required', 'string', 'max:800'], 'brief.zu' => ['nullable', 'string', 'max:800'],
            'prize' => $text(200), 'prize.en' => ['required', 'string', 'max:200'], 'prize.zu' => ['nullable', 'string', 'max:200'],
            'rules' => $text(1500), 'rules.en' => ['required', 'string', 'max:1500'], 'rules.zu' => ['nullable', 'string', 'max:1500'],
            'engine' => ['required', Rule::in(['design', 'code'])], 'artboard' => ['nullable', Rule::in(array_keys(Competitions::ARTBOARDS))],
            'age_from' => ['required', 'integer', 'between:8,18'], 'age_to' => ['required', 'integer', 'between:8,18', 'gte:age_from'],
            'grades' => ['array'], 'grades.*' => ['string', 'max:4'],
            'opens_at' => ['required', 'date'], 'closes_at' => ['required', 'date', 'after:opens_at'], 'judging_closes_at' => ['required', 'date', 'after:closes_at'],
            'rubric' => ['required', 'array', 'min:2', 'max:6'], 'rubric.*.key' => ['required', 'string', 'alpha_dash', 'max:24', 'distinct'],
            'rubric.*.label.en' => ['required', 'string', 'max:60'], 'rubric.*.label.zu' => ['nullable', 'string', 'max:60'], 'rubric.*.weight' => ['required', 'integer', 'between:1,5'],
            'status' => ['nullable', Rule::in(['draft', 'live'])],
        ]);
        if ($competition !== null && $competition->status === 'published') {
            return back()->withErrors(['status' => 'Results are published; this competition can’t change.']);
        }
        $fill = fn (array $t): array => ['en' => trim((string) $t['en']), 'zu' => trim((string) ($t['zu'] ?? '')) !== '' ? trim((string) $t['zu']) : trim((string) $t['en'])];
        foreach (['title', 'brief', 'prize', 'rules'] as $k) {
            $data[$k] = $fill($data[$k]);
        }
        $data['rubric'] = array_map(fn (array $r): array => ['key' => (string) $r['key'], 'label' => $fill($r['label']), 'weight' => (int) $r['weight']], array_values($data['rubric']));
        $data['grades'] = array_values($data['grades'] ?? []);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->competitions->save($competition, $data, $user);

        return back()->with('status', 'Competition saved.');
    }

    public function judge(Request $request, Competition $competition): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:190'], 'name' => ['required', 'string', 'max:80']]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->competitions->addJudge($competition, $data['email'], $data['name'], $user);

        return back()->with('status', 'Judge added. They’ve been sent a note.');
    }

    public function publish(Request $request, Competition $competition): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $data = $request->validate(['awards' => ['array'], 'awards.*' => ['nullable', Rule::in(['winner', 'runner_up', 'third', 'mention'])]]);
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $this->competitions->publish($competition, (array) ($data['awards'] ?? []), $user);

        return back()->with('status', 'Results published. Entrants and parents have been told.');
    }

    private function artboard(Competition $c): string
    {
        $w = (int) ($c->challenge?->scene['artboard']['w'] ?? 600);
        foreach (Competitions::ARTBOARDS as $k => $a) {
            if ($a['w'] === $w) {
                return $k;
            }
        }

        return 'poster';
    }
}
