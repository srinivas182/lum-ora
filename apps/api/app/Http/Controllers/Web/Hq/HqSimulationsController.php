<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Http\Controllers\Controller;
use App\Models\CareerSimulation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ → Simulations (Sprint 13B): the career simulations, their scenes and
 * characters, how many learners started and finished them, and a publish
 * switch. Scripts are seeded drafts for Lumora to approve.
 */
final class HqSimulationsController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('hq.content');
        $runs = DB::table('simulation_runs')->select('career_simulation_id', DB::raw('count(*) as started'), DB::raw('count(finished_at) as finished'), DB::raw('sum(case when flagged then 1 else 0 end) as flagged'))
            ->groupBy('career_simulation_id')->get()->keyBy('career_simulation_id');

        return Inertia::render('hq/Simulations', [
            'canEdit' => Gate::allows('hq.content.edit'),
            'simulations' => CareerSimulation::query()->with('career')->orderBy('sort')->get()->map(fn (CareerSimulation $s): array => [
                'key' => $s->key, 'title' => $s->title['en'] ?? $s->key, 'summary' => $s->summary['en'] ?? '', 'career' => $s->career?->label('en'), 'worlds' => $s->worlds, 'minutes' => $s->minutes,
                'outfit' => array_values($s->outfit), 'status' => $s->status,
                'scenes' => array_map(fn (array $sc): array => [
                    'kind' => $sc['kind'], 'place' => $sc['place']['en'] ?? '', 'text' => $sc['text']['en'] ?? ($sc['opening']['en'] ?? ''),
                    'character' => isset($sc['character']) ? $sc['character']['icon'].' '.$sc['character']['name'].' · '.($sc['character']['role']['en'] ?? '') : null,
                    'goal' => $sc['goal'] ?? null, 'options' => isset($sc['options']) ? array_map(fn (array $o): string => ($o['best'] ?? false ? '★ ' : '').($o['text']['en'] ?? ''), $sc['options']) : null,
                ], $s->scenes),
                'started' => (int) ($runs[$s->id]->started ?? 0), 'finished' => (int) ($runs[$s->id]->finished ?? 0), 'flagged' => (int) ($runs[$s->id]->flagged ?? 0),
            ])->values(),
        ]);
    }

    public function update(Request $request, CareerSimulation $simulation): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $data = $request->validate(['status' => ['required', 'in:draft,published']]);
        $simulation->forceFill(['status' => $data['status']])->save();
        activity('content')->causedBy($request->user())->withProperties(['simulation' => $simulation->key, 'status' => $data['status']])->event('simulation_status')->log('Career simulation '.$data['status']);

        return back()->with('status', $data['status'] === 'published' ? 'Published to learners.' : 'Taken off learner pages.');
    }
}
