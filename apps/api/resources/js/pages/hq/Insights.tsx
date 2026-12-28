import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { FunnelBars } from './Growth';
import HqLayout from '../../components/HqLayout';
import { Card } from '../../components/ui';

interface Data {
    weeks: { week: string; families: number; learners: number }[];
    active: { d7: number; d30: number; learners: number };
    conversion: { paid: number; learners: number; rate: number; plans: { key: string; name: string; learners: number }[] };
    ai: { spent: number; budget: number; share: number; projected: number; groups: { label: string; usd: number; calls: number }[]; providers: { provider: string; usd: number }[] };
    safety: { open: number; urgent: number };
}

type Funnel = { signups: number; child: number; onboarded: number; active_week1: number; paid: number };
interface V2 {
    from: string; to: string; funnel: Funnel;
    cohorts: { week: string; size: number; weeks: (number | null)[] }[];
    breakdowns: Record<'world' | 'province' | 'grade' | 'voice', { label: string; learners: number }[]>;
    paid: { children: number; own: number; family: number; plans: { name: string; children: number }[] };
    family: { plans: number; two: number; three: number; children: number };
    referrals: { joined: number; rewarded: number; void: number; campaigns: (Funnel & { code: string; name: string; source: string })[]; referrers: { name: string; families: number; rewarded: number }[] };
}

const pct = (n: number) => `${Math.round(n * 1000) / 10}%`;

/** HQ → Insights v1 (Sprint 11D): sign-ups, activity, conversion and AI costs. Counts only. */
export default function Insights({ data, v2, range }: { data: Data; v2: V2; range: string }) {
    const max = Math.max(1, ...data.weeks.map((w) => Math.max(w.families, w.learners)));
    const over = data.ai.budget > 0 && data.ai.projected > data.ai.budget;
    return (
        <HqLayout title="Insights">
            <div className="max-w-6xl space-y-6">
                <div className="grid gap-3 sm:grid-cols-5">
                    {[['Learners', data.active.learners], ['Active (7 days)', data.active.d7], ['Active (30 days)', data.active.d30], ['Paid', `${data.conversion.paid} (${pct(data.conversion.rate)})`], ['AI this month', `$${data.ai.spent.toFixed(2)}`]].map(([l, v]) => (
                        <div key={String(l)} className="rounded-2xl bg-white p-4 ring-1 ring-lumora-line"><p className="text-xs font-bold uppercase tracking-wide text-lumora-muted">{l}</p><p className="font-display text-2xl font-extrabold">{v}</p></div>
                    ))}
                </div>
                {data.safety.open > 0 && <Link href="/hq/safety" className="block rounded-2xl bg-red-50 p-4 font-bold text-red-800 ring-1 ring-red-200">{data.safety.open} safety cases open{data.safety.urgent ? `, ${data.safety.urgent} urgent` : ''} →</Link>}

                <Card className="space-y-3">
                    <h2 className="font-display text-xl font-extrabold">Sign-ups by week</h2>
                    <div className="flex h-48 items-end gap-2" role="img" aria-label={`Sign-ups over 12 weeks: ${data.weeks.map((w) => `${w.week} ${w.families} families, ${w.learners} learners`).join('; ')}`}>
                        {data.weeks.map((w) => (
                            <div key={w.week} className="flex flex-1 flex-col items-center gap-1">
                                <div className="flex h-40 w-full items-end justify-center gap-0.5">
                                    <div className="w-1/2 rounded-t bg-lumora-charcoal" style={{ height: `${(w.families / max) * 100}%` }} title={`${w.families} families`} />
                                    <div className="w-1/2 rounded-t bg-amber-400" style={{ height: `${(w.learners / max) * 100}%` }} title={`${w.learners} learners`} />
                                </div>
                                <span className="text-[10px] text-lumora-muted">{new Date(w.week).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' })}</span>
                            </div>
                        ))}
                    </div>
                    <p className="flex gap-4 text-xs"><span><span className="mr-1 inline-block h-2 w-3 bg-lumora-charcoal" />Families</span><span><span className="mr-1 inline-block h-2 w-3 bg-amber-400" />Learners</span></p>
                </Card>

                <InsightsV2 v2={v2} range={range} />

                <div className="grid gap-4 lg:grid-cols-2">
                    <Card className="space-y-3">
                        <h2 className="font-display text-xl font-extrabold">Paid plans</h2>
                        <p className="text-sm text-lumora-muted">{data.conversion.paid} of {data.conversion.learners} learners are on a paid plan ({pct(data.conversion.rate)}). HQ gifts are not counted.</p>
                        {data.conversion.plans.map((p) => <p key={p.key} className="flex justify-between text-sm"><span>{p.name}</span><b>{p.learners}</b></p>)}
                    </Card>
                    <Card className="space-y-3">
                        <h2 className="font-display text-xl font-extrabold">AI costs this month</h2>
                        <div className="h-3 overflow-hidden rounded-full bg-lumora-canvas" aria-hidden><div className={`h-3 ${over ? 'bg-red-500' : 'bg-emerald-500'}`} style={{ width: `${Math.min(100, data.ai.share * 100)}%` }} /></div>
                        <p className="text-sm">${data.ai.spent.toFixed(2)} of ${data.ai.budget} budget · on track for <b className={over ? 'text-red-700' : ''}>${data.ai.projected.toFixed(2)}</b> this month</p>
                        {data.ai.groups.map((g) => <p key={g.label} className="flex justify-between text-sm"><span>{g.label} <span className="text-lumora-muted">({g.calls} calls)</span></span><b>${g.usd.toFixed(2)}</b></p>)}
                        {data.ai.providers.length > 0 && <p className="text-xs text-lumora-muted">By provider: {data.ai.providers.map((p) => `${p.provider} $${p.usd.toFixed(2)}`).join(' · ')}</p>}
                    </Card>
                </div>
            </div>
        </HqLayout>
    );
}

/** Insights v2 (Sprint 24B): a date range, the funnel, weekly cohorts, breakdowns, paid children, family plans and referrals, each exportable as CSV. */
function InsightsV2({ v2, range }: { v2: V2; range: string }) {
    const [custom, setCustom] = useState({ from: v2.from, to: v2.to });
    const q = range === 'custom' ? `range=custom&from=${v2.from}&to=${v2.to}` : `range=${range}`;
    const csv = (table: string) => <a className="text-xs font-bold underline" href={`/hq/insights/${table}.csv?${q}`}>CSV</a>;
    const go = (r: string, extra: Record<string, string> = {}) => router.get('/hq/insights', { range: r, ...extra }, { preserveScroll: true });
    const shade = (p: number | null) => (p === null ? 'transparent' : `rgba(244, 183, 64, ${0.15 + p * 0.85})`);
    return (
        <>
            <Card className="flex flex-wrap items-center gap-2">
                <span className="text-sm font-bold">Range:</span>
                {[['7', '7 days'], ['30', '30 days'], ['90', '90 days']].map(([k, l]) => (
                    <button key={k} type="button" aria-pressed={range === k} onClick={() => go(k!)} className={`rounded-full px-3 py-1.5 text-sm font-bold ring-1 ring-lumora-line ${range === k ? 'bg-lumora-charcoal text-white' : ''}`}>{l}</button>
                ))}
                <input type="date" aria-label="From" value={custom.from} onChange={(e) => setCustom({ ...custom, from: e.target.value })} className="rounded-lg border px-2 py-1 text-sm" />
                <input type="date" aria-label="To" value={custom.to} onChange={(e) => setCustom({ ...custom, to: e.target.value })} className="rounded-lg border px-2 py-1 text-sm" />
                <button type="button" onClick={() => go('custom', custom)} className={`rounded-full px-3 py-1.5 text-sm font-bold ring-1 ring-lumora-line ${range === 'custom' ? 'bg-lumora-charcoal text-white' : ''}`}>Apply</button>
                <span className="ml-auto text-sm text-lumora-muted">{v2.from} to {v2.to}</span>
            </Card>
            <div className="grid gap-4 lg:grid-cols-2">
                <Card className="space-y-3">
                    <div className="flex items-center justify-between"><h2 className="font-display text-xl font-extrabold">Funnel: families who signed up</h2>{csv('funnel')}</div>
                    <FunnelBars f={v2.funnel} />
                </Card>
                <Card className="space-y-2">
                    <h2 className="font-display text-xl font-extrabold">Paid children now</h2>
                    <p className="text-sm text-lumora-muted">Counted per child, family-plan children included; HQ gifts and rewards not counted.</p>
                    <p className="font-display text-3xl font-extrabold">{v2.paid.children}</p>
                    <p className="text-sm">{v2.paid.own} on their own plan · {v2.paid.family} on a family plan</p>
                    {v2.paid.plans.map((p) => <p key={p.name} className="flex justify-between text-sm"><span>{p.name}</span><b>{p.children}</b></p>)}
                    <p className="border-t border-lumora-line pt-2 text-sm">Family plans: <b>{v2.family.plans}</b> ({v2.family.two} for 2, {v2.family.three} for 3) covering <b>{v2.family.children}</b> children</p>
                </Card>
            </div>
            <Card className="space-y-3">
                <div className="flex items-center justify-between"><h2 className="font-display text-xl font-extrabold">Weekly cohorts: still active after joining</h2>{csv('cohorts')}</div>
                <div className="overflow-x-auto">
                    <table className="w-full text-center text-sm">
                        <thead><tr className="text-xs text-lumora-muted"><th className="text-left">Joined week of</th><th>Learners</th>{[1, 2, 3, 4, 5, 6, 7, 8].map((k) => <th key={k}>Wk {k}</th>)}</tr></thead>
                        <tbody>{v2.cohorts.map((c) => (
                            <tr key={c.week} className="border-t border-lumora-line"><td className="py-1 text-left">{c.week}</td><td>{c.size}</td>{c.weeks.map((p, i) => <td key={i} style={{ background: shade(p) }}>{p === null ? '' : `${Math.round(p * 100)}%`}</td>)}</tr>
                        ))}</tbody>
                    </table>
                </div>
            </Card>
            <div className="grid gap-4 lg:grid-cols-2">
                {([['world', 'Active learners by age world'], ['province', 'By province'], ['grade', 'By grade band'], ['voice', 'By voice language']] as const).map(([k, title]) => (
                    <Card key={k} className="space-y-2">
                        <div className="flex items-center justify-between"><h2 className="font-display text-lg font-extrabold">{title}</h2>{csv(k)}</div>
                        {v2.breakdowns[k].length === 0 && <p className="text-sm text-lumora-muted">No activity in this range.</p>}
                        {v2.breakdowns[k].map((r) => <p key={r.label} className="flex justify-between text-sm"><span>{r.label}</span><b>{r.learners}</b></p>)}
                    </Card>
                ))}
            </div>
            <Card className="space-y-3">
                <h2 className="font-display text-xl font-extrabold">Referrals and campaigns</h2>
                <p className="text-sm">{v2.referrals.joined} families joined with a code · {v2.referrals.rewarded} rewarded · {v2.referrals.void} not rewarded (fair use) · <Link href="/hq/growth" className="font-bold underline">Manage campaigns →</Link></p>
                <div className="grid gap-4 lg:grid-cols-2">
                    <div className="space-y-1">
                        <div className="flex items-center justify-between"><h3 className="font-bold">Campaigns</h3>{csv('campaigns')}</div>
                        {v2.referrals.campaigns.map((c) => <p key={c.code} className="flex justify-between text-sm"><span>{c.code} <span className="text-lumora-muted">({c.source})</span></span><span>{c.signups} joined · {c.paid} paid</span></p>)}
                    </div>
                    <div className="space-y-1">
                        <div className="flex items-center justify-between"><h3 className="font-bold">Top referrers</h3>{csv('referrers')}</div>
                        {v2.referrals.referrers.map((r, i) => <p key={i} className="flex justify-between text-sm"><span>{r.name}</span><span>{r.families} families · {r.rewarded} rewarded</span></p>)}
                    </div>
                </div>
            </Card>
        </>
    );
}
