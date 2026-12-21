import { Link } from '@inertiajs/react';
import HqLayout from '../../components/HqLayout';
import { Card } from '../../components/ui';

interface Data {
    weeks: { week: string; families: number; learners: number }[];
    active: { d7: number; d30: number; learners: number };
    conversion: { paid: number; learners: number; rate: number; plans: { key: string; name: string; learners: number }[] };
    ai: { spent: number; budget: number; share: number; projected: number; groups: { label: string; usd: number; calls: number }[]; providers: { provider: string; usd: number }[] };
    safety: { open: number; urgent: number };
}

const pct = (n: number) => `${Math.round(n * 1000) / 10}%`;

/** HQ → Insights v1 (Sprint 11D): sign-ups, activity, conversion and AI costs. Counts only. */
export default function Insights({ data }: { data: Data }) {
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
