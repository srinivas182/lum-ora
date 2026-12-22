<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Judge;

use App\Domain\Access\Role;
use App\Domain\Competitions\Competitions;
use App\Http\Controllers\Controller;
use App\Models\Competition;
use App\Models\CompetitionEntry;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The judging portal (Sprint 19C), website only. A judge sees only the
 * competitions they judge and, for each, the entries assigned to them by an
 * anonymous code: never a name, age, school or photo.
 */
final class JudgePortalController extends Controller
{
    public function __construct(private readonly Competitions $competitions) {}

    public function index(Request $request): Response|RedirectResponse
    {
        $judge = $this->judge($request);
        if ($judge === null) {
            return redirect('/sign-in');
        }
        $ids = DB::table('competition_judges')->where('user_id', $judge->id)->pluck('competition_id');
        $mine = DB::table('judge_scores')->where('user_id', $judge->id)->get()->keyBy('competition_entry_id');
        $list = Competition::query()->whereIn('id', $ids)->orderByDesc('closes_at')->get()->map(function (Competition $c) use ($judge, $mine): array {
            $open = $this->competitions->judgingOpen($c);
            $entries = $open ? $this->competitions->assigned($c, $judge)->map(function (CompetitionEntry $e) use ($mine): array {
                $s = $mine->get($e->id);

                return ['uuid' => $e->uuid, 'code' => $e->code, 'work' => $e->design, 'scores' => $s !== null && $s->scores !== null ? json_decode((string) $s->scores, true) : null,
                    'comment' => $s->comment ?? null, 'conflict' => (bool) ($s->conflict ?? false), 'done' => $s !== null];
            })->all() : [];

            return ['uuid' => $c->uuid, 'title' => (string) ($c->title['en'] ?? ''), 'brief' => (string) ($c->brief['en'] ?? ''), 'engine' => $c->engine, 'scene' => $c->challenge?->scene,
                'closes_at' => $c->closes_at->toIso8601String(), 'judging_closes_at' => $c->judging_closes_at->toIso8601String(),
                'state' => $open ? 'judging' : ($c->status === 'published' ? 'published' : (now()->lte($c->closes_at) ? 'entries_open' : 'closed')),
                'rubric' => array_map(fn (array $r): array => ['key' => $r['key'], 'label' => (string) ($r['label']['en'] ?? $r['key']), 'weight' => $r['weight']], $c->rubric), 'entries' => $entries];
        })->all();

        return Inertia::render('judge/Index', ['name' => $judge->name, 'competitions' => $list]);
    }

    public function score(Request $request, CompetitionEntry $entry): RedirectResponse
    {
        $judge = $this->judge($request);
        abort_if($judge === null, 403);
        $data = $request->validate(['conflict' => ['boolean'], 'scores' => ['array'], 'scores.*' => ['integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:600']]);
        $this->competitions->score($entry, $judge, array_map('intval', (array) ($data['scores'] ?? [])), $data['comment'] ?? null, (bool) ($data['conflict'] ?? false));

        return back()->with('status', ($data['conflict'] ?? false) ? 'Thanks for telling us. Another judge will score it.' : 'Score saved.');
    }

    private function judge(Request $request): ?User
    {
        $u = $request->user();

        return $u instanceof User && $u->hasRole(Role::Judge->value) ? $u : null;
    }
}
