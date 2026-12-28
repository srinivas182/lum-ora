<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Growth\InsightsV2;
use App\Domain\Safety\HqInsights;
use App\Domain\Safety\SafetyQueue;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ → Safety (Trust & Safety centre) and HQ → Insights (Sprint 11D).
 * Safety cases carry metadata only; learners are shown by first name and
 * age world so staff can follow up through Families, never their words.
 */
final class HqSafetyController extends Controller
{
    public function index(Request $request, SafetyQueue $queue): Response
    {
        Gate::authorize('hq.safety');
        $queue->sync();
        $status = in_array($request->query('status'), [...SafetyQueue::STATUSES, 'all'], true) ? (string) $request->query('status') : 'active';
        $cases = DB::table('safety_cases')->leftJoin('learner_profiles', 'learner_profiles.id', '=', 'safety_cases.learner_profile_id')->leftJoin('users', 'users.id', '=', 'safety_cases.owner_user_id')
            ->when($status === 'active', fn ($q) => $q->whereIn('safety_cases.status', ['open', 'in_review']))
            ->when(! in_array($status, ['active', 'all'], true), fn ($q) => $q->where('safety_cases.status', $status))
            ->orderByRaw("case safety_cases.priority when 'urgent' then 0 else 1 end")->orderBy('safety_cases.opened_at')->limit(200)
            ->get(['safety_cases.*', 'learner_profiles.first_name', 'learner_profiles.uuid as learner_uuid', 'users.name as owner']);

        return Inertia::render('hq/Safety', [
            'status' => $status,
            'counts' => DB::table('safety_cases')->select('status', DB::raw('count(*) as n'))->groupBy('status')->pluck('n', 'status'),
            'cases' => $cases->map(fn (object $c): array => [
                'uuid' => $c->uuid, 'source' => $c->source, 'category' => $c->category, 'summary' => $c->summary, 'priority' => $c->priority, 'status' => $c->status,
                'owner' => $c->owner, 'learner' => $c->first_name !== null ? ['name' => $c->first_name, 'uuid' => $c->learner_uuid] : null,
                'opened_at' => (string) $c->opened_at, 'notes' => json_decode((string) ($c->notes ?? '[]'), true),
            ])->values(),
        ]);
    }

    public function update(Request $request, string $case, SafetyQueue $queue): RedirectResponse
    {
        Gate::authorize('hq.safety');
        $data = $request->validate([
            'status' => ['nullable', Rule::in(SafetyQueue::STATUSES)],
            'take' => ['sometimes', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        /** @var User $user */
        $user = $request->user();
        $queue->update($case, $user, $data['status'] ?? null, (bool) ($data['take'] ?? false), $data['note'] ?? null);

        return back()->with('status', 'Case updated.');
    }

    public function insights(Request $request, HqInsights $insights, InsightsV2 $v2): Response
    {
        Gate::authorize('hq.insights');
        $q = $request->validate(['range' => ['nullable', 'in:7,30,90,custom'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        [$from, $to] = InsightsV2::range($q['range'] ?? '30', $q['from'] ?? null, $q['to'] ?? null);

        // Sprint 24B: Insights v2 alongside v1.
        return Inertia::render('hq/Insights', ['data' => $insights->overview(), 'v2' => $v2->report($from, $to), 'range' => $q['range'] ?? '30']);
    }

    /** Sprint 24B: one Insights table as CSV (counts below 5 shown as "fewer than 5"). */
    public function insightsCsv(Request $request, string $table, InsightsV2 $v2): \Symfony\Component\HttpFoundation\Response
    {
        Gate::authorize('hq.insights');
        $q = $request->validate(['range' => ['nullable', 'in:7,30,90,custom'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);
        [$from, $to] = InsightsV2::range($q['range'] ?? '30', $q['from'] ?? null, $q['to'] ?? null);
        $csv = $v2->csv($v2->report($from, $to), $table);
        activity('insights')->causedBy($request->user())->withProperties(['table' => $table, 'from' => $from->toDateString(), 'to' => $to->toDateString()])->event('insights_exported')->log('Insights exported');

        return response($csv, 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="lumora-'.$table.'.csv"', 'Cache-Control' => 'private, no-store']);
    }
}
