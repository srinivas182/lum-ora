<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Hq;

use App\Domain\Growth\Referrals;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Referral;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** HQ → Growth (Sprint 24B, S24-5, S24-6): campaigns with their funnels, and referral totals. */
final class HqGrowthController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('hq.insights');

        return Inertia::render('hq/Growth', [
            'canEdit' => Gate::allows('hq.growth.edit'),
            'campaigns' => Campaign::query()->orderByDesc('id')->get()->map(fn (Campaign $c): array => [
                'uuid' => $c->uuid, 'code' => $c->code, 'name' => $c->name, 'source' => $c->source, 'reward_plan' => $c->reward_plan, 'reward_days' => $c->reward_days,
                'starts_on' => $c->starts_on?->toDateString(), 'ends_on' => $c->ends_on?->toDateString(), 'max_uses' => $c->max_uses, 'status' => $c->status, 'open' => $c->isOpen(),
                'link' => url("/r/{$c->code}"),
                'funnel' => Referrals::funnel(Referral::query()->where('campaign_id', $c->id)->pluck('referred_user_id')->map(fn ($v): int => (int) $v)->all()),
                'rewarded' => Referral::query()->where('campaign_id', $c->id)->where('status', 'rewarded')->count(),
            ]),
            'referrals' => [
                'codes' => DB::table('referral_codes')->count(),
                'joined' => Referral::query()->whereNull('campaign_id')->count(),
                'rewarded' => Referral::query()->whereNull('campaign_id')->where('status', 'rewarded')->count(),
                'void' => Referral::query()->whereNull('campaign_id')->where('status', 'void')->count(),
                'funnel' => Referrals::funnel(Referral::query()->whereNull('campaign_id')->pluck('referred_user_id')->map(fn ($v): int => (int) $v)->all()),
                'reward' => Referrals::REWARD_DAYS.' days of '.ucfirst(Referrals::REWARD_PLAN).' for one child on each side, after the new family’s first payment (up to '.Referrals::YEARLY_CAP.' a year per parent).',
            ],
            'sources' => Referrals::SOURCES,
        ]);
    }

    public function save(Request $request, ?Campaign $campaign = null): RedirectResponse
    {
        Gate::authorize('hq.growth.edit');
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:/^[A-Za-z][A-Za-z0-9-]{3,23}$/', Rule::unique('campaigns', 'code')->ignore($campaign?->id), Rule::unique('referral_codes', 'code')],
            'name' => ['required', 'string', 'max:120'],
            'source' => ['required', Rule::in(Referrals::SOURCES)],
            'reward_plan' => ['nullable', Rule::in(['premium', 'platinum'])],
            'reward_days' => ['nullable', 'integer', 'between:0,365', 'required_with:reward_plan'],
            'starts_on' => ['nullable', 'date'], 'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'status' => ['required', Rule::in(['active', 'paused', 'ended'])],
        ]);
        $data['code'] = strtoupper($data['code']);
        $data['reward_days'] = $data['reward_plan'] === null ? 0 : (int) ($data['reward_days'] ?? 0);
        $campaign ??= new Campaign(['uuid' => (string) Str::uuid(), 'created_by' => $request->user()?->id]);
        $campaign->fill($data)->save();
        activity('growth')->causedBy($request->user())->performedOn($campaign)->withProperties($data)->event('campaign_saved')->log("Campaign {$campaign->code} saved");

        return back()->with('status', "Campaign {$campaign->code} saved.");
    }
}
