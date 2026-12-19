<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiRoutes;
use App\Http\Controllers\Controller;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\LearnerProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ → AI (Sprint 5D): which provider and model does which work, this
 * month's spend against the budget, and the queue of Lum AI conversations
 * flagged for care. Support staff see only the queue.
 */
final class HqAiController extends Controller
{
    public function __construct(private readonly AiRoutes $routes, private readonly AiGateway $ai) {}

    public function index(Request $request): Response
    {
        $admin = Gate::allows('hq.ai');
        abort_unless($admin || Gate::allows('hq.safety'), 403);

        return Inertia::render('hq/Ai', [
            'canManage' => $admin,
            'groups' => collect(AiRoutes::GROUPS)->map(fn (array $g, string $k): array => ['key' => $k] + $g)->values(),
            'routes' => $admin ? $this->routes->all() : [],
            'providers' => $admin ? $this->ai->providers() : [],
            'models' => array_values(array_filter(array_keys((array) config('lumora.ai_prices')), fn (string $m): bool => $m !== 'default')),
            'budget' => $admin ? ['spent' => round($this->routes->monthSpendUsd(), 2), 'limit' => $this->routes->budgetUsd(), 'over' => $this->routes->overBudget()] : null,
            'spend' => $admin ? $this->spend() : null,
            'lum' => $admin ? $this->lumToday() : null,
            'flagged' => $this->flagged(),
            'ratings' => $admin ? $this->ratings() : null,
        ]);
    }

    public function updateRoutes(Request $request): RedirectResponse
    {
        Gate::authorize('hq.ai');
        $providers = array_keys(AiGateway::PROVIDERS);
        $data = $request->validate([
            'routes' => ['required', 'array'],
            'routes.*' => ['array'],
            'routes.*.primary_provider' => ['nullable', Rule::in($providers)],
            'routes.*.primary_model' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9.\-_]+$/i'],
            'routes.*.fallback_provider' => ['nullable', Rule::in($providers)],
            'routes.*.fallback_model' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9.\-_]+$/i'],
        ]);
        $routes = array_intersect_key($data['routes'], AiRoutes::GROUPS);
        $this->routes->save($routes, $request->user()?->id);
        activity('ai')->causedBy($request->user())->event('routes_updated')->withProperties($routes)->log('AI routes updated');

        return back()->with('success', 'AI routes saved. They apply from the next request.');
    }

    public function reviewed(Request $request, AiConversation $conversation): RedirectResponse
    {
        abort_unless(Gate::allows('hq.ai') || Gate::allows('hq.safety'), 403);
        $conversation->update(['reviewed_at' => now(), 'reviewed_by' => $request->user()?->id]);
        activity('safeguarding')->causedBy($request->user())->performedOn($conversation)->event('reviewed')->log('Flagged Lum AI conversation reviewed');

        return back()->with('success', 'Marked as reviewed.');
    }

    /** @return array<string, mixed> */
    private function spend(): array
    {
        $start = now()->startOfMonth();
        $base = fn () => DB::table('ai_usage')->where('created_at', '>=', $start);
        $usd = fn ($v): float => round((int) $v / 1_000_000, 2);

        $byDay = $base()->selectRaw("to_char(created_at AT TIME ZONE 'Africa/Johannesburg', 'YYYY-MM-DD') as day, sum(cost_micro_usd) as cost")->groupBy('day')->orderBy('day')->get()
            ->map(fn (object $r): array => ['day' => $r->day, 'usd' => $usd($r->cost)]);
        $byPurpose = $base()->selectRaw('purpose, sum(cost_micro_usd) as cost, count(*) as calls')->groupBy('purpose')->get()
            ->groupBy(fn (object $r): string => AiRoutes::group((string) $r->purpose))
            ->map(fn ($rows, string $g): array => ['group' => AiRoutes::GROUPS[$g]['label'] ?? $g, 'usd' => $usd($rows->sum('cost')), 'calls' => (int) $rows->sum('calls')])->values();
        $byModel = $base()->selectRaw('provider, model, sum(cost_micro_usd) as cost, count(*) as calls, sum(input_tokens) as tin, sum(output_tokens) as tout')->groupBy('provider', 'model')->orderByDesc('cost')->get()
            ->map(fn (object $r): array => ['provider' => $r->provider, 'model' => $r->model, 'usd' => $usd($r->cost), 'calls' => (int) $r->calls, 'tokens' => (int) $r->tin + (int) $r->tout]);

        // By plan: learner calls by each learner's current plan; content work has no learner.
        $perLearner = $base()->selectRaw('learner_profile_id, sum(cost_micro_usd) as cost')->groupBy('learner_profile_id')->get();
        $plans = DB::table('subscriptions')->join('plans', 'plans.id', '=', 'subscriptions.plan_id')->whereIn('subscriptions.learner_profile_id', $perLearner->pluck('learner_profile_id')->filter())
            ->whereIn('subscriptions.status', ['active', 'past_due'])->orderBy('subscriptions.id')->pluck('plans.name', 'subscriptions.learner_profile_id');
        $byPlan = $perLearner->groupBy(fn (object $r): string => $r->learner_profile_id === null ? 'Content and curriculum' : (string) ($plans[$r->learner_profile_id] ?? 'No plan'))
            ->map(fn ($rows, string $plan): array => ['plan' => $plan, 'usd' => $usd($rows->sum('cost'))])->values();

        return ['by_day' => $byDay, 'by_purpose' => $byPurpose, 'by_model' => $byModel, 'by_plan' => $byPlan];
    }

    /** @return array<string, int|float> */
    private function lumToday(): array
    {
        $start = now('Africa/Johannesburg')->startOfDay()->utc();
        $q = AiMessage::query()->where('role', 'learner')->where('created_at', '>=', $start);

        return [
            'messages' => (clone $q)->count(),
            'learners' => (clone $q)->distinct()->count('learner_profile_id'),
            'cost_usd' => round((int) DB::table('ai_usage')->where('purpose', 'like', 'tutor%')->where('created_at', '>=', $start)->sum('cost_micro_usd') / 1_000_000, 2),
        ];
    }

    /**
     * Thumbs on Lumi's replies (Sprint 6A): this month's counts and the latest
     * replies marked not helpful, with the learner's question, for quality review.
     *
     * @return array<string, mixed>
     */
    private function ratings(): array
    {
        $month = AiMessage::query()->where('role', 'lumi')->whereNotNull('feedback')->where('created_at', '>=', now()->startOfMonth());
        $down = AiMessage::query()->where('role', 'lumi')->where('feedback', 'down')->latest('id')->limit(30)->get();

        return [
            'up' => (clone $month)->where('feedback', 'up')->count(),
            'down' => (clone $month)->where('feedback', 'down')->count(),
            'latest' => $down->map(fn (AiMessage $m): array => [
                'reason' => $m->feedback_reason,
                'question' => AiMessage::query()->where('ai_conversation_id', $m->ai_conversation_id)->where('role', 'learner')->where('id', '<', $m->id)->latest('id')->value('text'),
                'reply' => $m->text, 'model' => $m->model, 'at' => $m->created_at->toIso8601String(),
            ])->all(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function flagged(): array
    {
        return AiConversation::query()->where('flagged', true)->whereNull('reviewed_at')->latest('last_message_at')->limit(50)->get()
            ->map(function (AiConversation $c): array {
                $learner = LearnerProfile::query()->find($c->learner_profile_id);

                return [
                    'uuid' => $c->uuid,
                    'learner' => $learner ? ['first_name' => $learner->first_name, 'world' => $learner->world()->value, 'uuid' => $learner->uuid] : null,
                    'last_message_at' => $c->last_message_at?->toIso8601String(),
                    'messages' => AiMessage::query()->where('ai_conversation_id', $c->id)->orderBy('id')->get(['role', 'text', 'flags', 'created_at'])
                        ->map(fn (AiMessage $m): array => ['role' => $m->role, 'text' => $m->text, 'flags' => array_keys(array_filter((array) $m->flags)), 'at' => $m->created_at->toIso8601String()])->all(),
                ];
            })->all();
    }
}
