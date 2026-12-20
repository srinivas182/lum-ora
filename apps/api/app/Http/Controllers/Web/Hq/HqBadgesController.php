<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Badges\Badges;
use App\Http\Controllers\Controller;
use App\Models\AvatarItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * HQ → Badges (Sprint 10C, S10-5): wording in English and isiZulu, the rule
 * that earns a badge, the avatar item it unlocks, and how many learners hold
 * it. Learning-code badges (first session, term champion) keep their rule.
 */
final class HqBadgesController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('hq.content');
        $earned = DB::table('learner_badges')->select('badge_id', DB::raw('count(*) as n'))->groupBy('badge_id')->pluck('n', 'badge_id');

        return Inertia::render('hq/Badges', [
            'canEdit' => Gate::allows('hq.content.edit'),
            'events' => Badges::EVENTS,
            'fixedEvents' => Badges::FIXED_EVENTS,
            'items' => AvatarItem::query()->where('unlock_rule', 'milestone')->where('active', true)->orderBy('sort')->get(['key', 'name'])->map(fn (AvatarItem $i): array => ['key' => $i->key, 'name' => $i->name])->values(),
            'badges' => DB::table('badges')->orderBy('sort')->get()->map(fn (object $b): array => [
                'id' => (int) $b->id, 'key' => (string) $b->key, 'icon' => (string) $b->icon, 'sort' => (int) $b->sort, 'active' => (bool) $b->active, 'source' => (string) $b->source,
                'rule' => json_decode((string) ($b->rule ?? 'null'), true), 'avatar_item_key' => $b->avatar_item_key, 'learners' => (int) ($earned[$b->id] ?? 0),
            ] + Badges::words($b))->values(),
        ]);
    }

    public function save(Request $request, ?int $badge = null): RedirectResponse
    {
        Gate::authorize('hq.content.edit');
        $existing = $badge !== null ? DB::table('badges')->where('id', $badge)->first() : null;
        abort_if($badge !== null && $existing === null, 404);
        $fixed = $existing !== null && in_array(json_decode((string) ($existing->rule ?? 'null'), true)['event'] ?? null, Badges::FIXED_EVENTS, true);
        $data = $request->validate([
            'key' => [Rule::requiredIf($existing === null), 'nullable', 'string', 'regex:/^[a-z][a-z0-9_]{2,39}$/', Rule::unique('badges', 'key')->ignore($badge)],
            'icon' => ['required', 'string', 'max:16'],
            'title.en' => ['required', 'string', 'max:60'], 'title.zu' => ['nullable', 'string', 'max:60'],
            'about.en' => ['required', 'string', 'max:200'], 'about.zu' => ['nullable', 'string', 'max:200'],
            'rule.event' => [Rule::requiredIf(! $fixed), 'nullable', Rule::in(Badges::EVENTS)],
            'rule.count' => [Rule::requiredIf(! $fixed), 'nullable', 'integer', 'min:1', 'max:500'],
            'avatar_item_key' => ['nullable', Rule::exists('avatar_items', 'key')->where('unlock_rule', 'milestone')],
            'sort' => ['required', 'integer', 'min:0', 'max:999'],
            'active' => ['required', 'boolean'],
        ]);
        $title = ['en' => $data['title']['en'], 'zu' => (string) ($data['title']['zu'] ?? '') ?: $data['title']['en']];
        $about = ['en' => $data['about']['en'], 'zu' => (string) ($data['about']['zu'] ?? '') ?: $data['about']['en']];
        $values = [
            'icon' => $data['icon'], 'name' => $title['en'], 'description' => $about['en'], 'title' => json_encode($title), 'about' => json_encode($about),
            'avatar_item_key' => $data['avatar_item_key'] ?? null, 'sort' => $data['sort'], 'active' => $data['active'], 'source' => 'hq', 'updated_at' => now(),
        ] + ($fixed ? [] : ['rule' => json_encode(['event' => $data['rule']['event'], 'count' => (int) $data['rule']['count']])]);
        if ($existing === null) {
            DB::table('badges')->insert($values + ['key' => $data['key'], 'created_at' => now()]);
        } else {
            DB::table('badges')->where('id', $existing->id)->update($values);
        }
        activity('hq')->causedBy($request->user())->withProperties(['badge' => $existing->key ?? $data['key']])->event($existing === null ? 'badge_created' : 'badge_updated')->log('Badge saved');

        return back()->with('status', 'Badge saved. Learners who already meet the rule receive it at their next step.');
    }
}
