import { router, useForm } from '@inertiajs/react';
import { Fragment, useState } from 'react';
import HqLayout from '../../components/HqLayout';
import { Button, Card, Select, TextInput } from '../../components/ui';

type Route = { primary_provider: string | null; primary_model: string | null; fallback_provider: string | null; fallback_model: string | null };
interface Props {
    canManage: boolean;
    groups: { key: string; label: string; learner_facing: boolean }[];
    routes: Record<string, Route>;
    providers: string[];
    models: string[];
    budget: { spent: number; limit: number; over: boolean } | null;
    spend: {
        by_day: { day: string; usd: number }[];
        by_purpose: { group: string; usd: number; calls: number }[];
        by_model: { provider: string; model: string; usd: number; calls: number; tokens: number }[];
        by_plan: { plan: string; usd: number }[];
    } | null;
    lum: { messages: number; learners: number; cost_usd: number } | null;
    ratings: { up: number; down: number; latest: { reason: string | null; question: string | null; reply: string; model: string | null; at: string }[] } | null;
    flagged: { uuid: string; learner: { first_name: string; world: string; uuid: string } | null; last_message_at: string | null; messages: { role: string; text: string; flags: string[]; at: string }[] }[];
}

const usd = (n: number) => `US$${n.toFixed(2)}`;
const empty: Route = { primary_provider: null, primary_model: null, fallback_provider: null, fallback_model: null };

/** HQ → AI (Sprint 5D): routes per kind of work, spend and budget, and the care queue for flagged Lum AI chats. */
export default function Ai({ canManage, groups, routes, providers, models, budget, spend, lum, flagged, ratings }: Props) {
    const form = useForm({ routes: Object.fromEntries(groups.map((g) => [g.key, { ...empty, ...(routes[g.key] ?? {}) }])) as Record<string, Route> });
    const set = (g: string, k: keyof Route, v: string) => form.setData('routes', { ...form.data.routes, [g]: { ...form.data.routes[g]!, [k]: v || null } });
    const [open, setOpen] = useState<string | null>(null);
    const pct = budget && budget.limit > 0 ? Math.min(100, (budget.spent / budget.limit) * 100) : 0;
    const maxDay = Math.max(0.01, ...(spend?.by_day ?? []).map((d) => d.usd));

    return (
        <HqLayout title="AI">
            <div className="max-w-5xl space-y-6">
                {canManage && budget && lum && (
                    <div className="grid gap-4 md:grid-cols-3">
                        <Card>
                            <p className="text-sm text-lumora-muted">This month</p>
                            <p className="text-2xl font-semibold">{usd(budget.spent)} <span className="text-base font-normal text-lumora-muted">of US${budget.limit}</span></p>
                            <div className="mt-2 h-2 overflow-hidden rounded-full bg-lumora-canvas" role="meter" aria-valuenow={Math.round(pct)} aria-valuemin={0} aria-valuemax={100} aria-label="Budget used">
                                <div className={`h-full ${pct >= 100 ? 'bg-red-600' : pct >= 80 ? 'bg-amber-500' : 'bg-lumora-charcoal'}`} style={{ width: `${pct}%` }} />
                            </div>
                            <p className="mt-2 text-xs text-lumora-muted">{budget.over ? 'Budget used: Lum AI is on its fallback model and bulk content is paused.' : 'Admins are e-mailed at 80% and 100%. Change the budget in Settings.'}</p>
                        </Card>
                        <Card><p className="text-sm text-lumora-muted">Lum AI today</p><p className="text-2xl font-semibold">{lum.messages} questions</p><p className="text-sm text-lumora-muted">{lum.learners} learners · {usd(lum.cost_usd)}</p></Card>
                        <Card><p className="text-sm text-lumora-muted">Flagged for care</p><p className="text-2xl font-semibold">{flagged.length}</p><p className="text-sm text-lumora-muted">Unreviewed Lum AI chats</p></Card>
                    </div>
                )}

                {flagged.length > 0 && (
                    <Card className="space-y-3">
                        <h2 className="text-lg font-semibold">Flagged chats</h2>
                        <p className="text-sm text-lumora-muted">The child was shown helplines and their parent was alerted. Read with care; follow the safeguarding procedure if a child may be at risk.</p>
                        <ul className="divide-y divide-lumora-line">
                            {flagged.map((f) => (
                                <li key={f.uuid} className="py-3">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <button type="button" className="text-left font-semibold underline-offset-2 hover:underline" onClick={() => setOpen(open === f.uuid ? null : f.uuid)} aria-expanded={open === f.uuid}>
                                            {f.learner?.first_name ?? 'Learner'} · {f.learner?.world} · {f.last_message_at ? new Date(f.last_message_at).toLocaleString('en-ZA') : ''}
                                        </button>
                                        <Button variant="ghost" onClick={() => router.post(`/hq/ai/flagged/${f.uuid}/reviewed`, {}, { preserveScroll: true })}>Mark reviewed</Button>
                                    </div>
                                    {open === f.uuid && (
                                        <ol className="mt-2 space-y-1 rounded-xl bg-lumora-canvas p-3 text-sm">
                                            {f.messages.map((m, i) => <li key={i}><strong>{m.role === 'lumi' ? 'Lumi' : 'Learner'}:</strong> {m.text}{m.flags.length > 0 && <span className="ml-2 rounded bg-amber-100 px-1.5 text-xs">{m.flags.join(', ')}</span>}</li>)}
                                        </ol>
                                    )}
                                </li>
                            ))}
                        </ul>
                    </Card>
                )}

                {canManage && (
                    <form onSubmit={(e) => { e.preventDefault(); form.put('/hq/ai/routes', { preserveScroll: true }); }}>
                        <Card className="space-y-4">
                            <div>
                                <h2 className="text-lg font-semibold">Who does which work</h2>
                                <p className="text-sm text-lumora-muted">Primary and fallback provider and model for each kind of AI work. Providers come from Integrations ({providers.join(', ') || 'none enabled yet'}). Leave blank to use the primary integration. For Lum AI, make the fallback the cheaper model: it is used when the primary fails and once the monthly budget is used.</p>
                            </div>
                            <datalist id="ai-models">{models.map((m) => <option key={m} value={m} />)}</datalist>
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[720px] text-sm">
                                    <thead><tr className="text-left text-lumora-muted"><th className="py-2">Work</th><th>Primary</th><th>Model</th><th>Fallback</th><th>Model</th></tr></thead>
                                    <tbody>
                                        {groups.map((g) => {
                                            const r = form.data.routes[g.key]!;
                                            return (
                                                <tr key={g.key} className="border-t border-lumora-line">
                                                    <th scope="row" className="py-2 pr-2 text-left font-medium">{g.label}{g.learner_facing && <span className="block text-xs font-normal text-lumora-muted">learner-facing</span>}</th>
                                                    {(['primary', 'fallback'] as const).map((side) => (
                                                        <Fragment key={side}>
                                                            <td className="pr-2"><Select aria-label={`${g.label} ${side} provider`} value={r[`${side}_provider`] ?? ''} onChange={(e) => set(g.key, `${side}_provider`, e.target.value)}><option value="">Default</option>{['anthropic', 'openai', 'gemini'].map((p) => <option key={p} value={p}>{p}</option>)}</Select></td>
                                                            <td className="pr-2"><TextInput aria-label={`${g.label} ${side} model`} list="ai-models" value={r[`${side}_model`] ?? ''} onChange={(e) => set(g.key, `${side}_model`, e.target.value)} placeholder="provider default" /></td>
                                                        </Fragment>
                                                    ))}
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>
                            </div>
                            {Object.keys(form.errors).length > 0 && <p role="alert" className="text-sm text-red-700">{Object.values(form.errors)[0]}</p>}
                            <Button type="submit" loading={form.processing}>Save routes</Button>
                        </Card>
                    </form>
                )}

                {canManage && ratings && (
                    <Card className="space-y-3">
                        <h2 className="text-lg font-semibold">Reply quality</h2>
                        <p className="text-sm text-lumora-muted">This month learners rated {ratings.up} replies 👍 and {ratings.down} 👎. The latest 👎 replies are below; repeated problems point to a prompt or model to change.</p>
                        {ratings.latest.length > 0 && (
                            <ul className="divide-y divide-lumora-line text-sm">
                                {ratings.latest.map((r, i) => (
                                    <li key={i} className="py-2">
                                        <p><span className="rounded bg-lumora-canvas px-1.5 text-xs font-bold">{r.reason ?? 'no reason'}</span> <span className="text-lumora-muted">{r.model} · {new Date(r.at).toLocaleDateString('en-ZA')}</span></p>
                                        {r.question && <p className="mt-1"><strong>Asked:</strong> {r.question}</p>}
                                        <p className="mt-1 text-lumora-muted"><strong>Lumi:</strong> {r.reply}</p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>
                )}

                {canManage && spend && (
                    <Card className="space-y-5">
                        <h2 className="text-lg font-semibold">Spend this month</h2>
                        <div className="flex h-32 items-end gap-1" role="img" aria-label="Spend by day">
                            {spend.by_day.map((d) => <div key={d.day} title={`${d.day}: ${usd(d.usd)}`} className="flex-1 rounded-t bg-lumora-charcoal/80" style={{ height: `${Math.max(2, (d.usd / maxDay) * 100)}%` }} />)}
                            {spend.by_day.length === 0 && <p className="text-sm text-lumora-muted">No AI use yet this month.</p>}
                        </div>
                        <div className="grid gap-6 md:grid-cols-3">
                            <Table title="By work" rows={spend.by_purpose.map((r) => [r.group, `${r.calls} calls`, usd(r.usd)])} />
                            <Table title="By plan" rows={spend.by_plan.map((r) => [r.plan, '', usd(r.usd)])} />
                            <Table title="By model" rows={spend.by_model.map((r) => [`${r.provider} · ${r.model}`, `${r.calls} calls`, usd(r.usd)])} />
                        </div>
                    </Card>
                )}
            </div>
        </HqLayout>
    );
}

function Table({ title, rows }: { title: string; rows: string[][] }) {
    return (
        <div>
            <h3 className="mb-1 text-sm font-semibold">{title}</h3>
            {rows.length === 0 ? <p className="text-sm text-lumora-muted">Nothing yet.</p> : (
                <table className="w-full text-sm"><tbody>{rows.map((r, i) => <tr key={i} className="border-t border-lumora-line"><td className="py-1.5 pr-2">{r[0]}</td><td className="text-lumora-muted">{r[1]}</td><td className="text-right font-medium">{r[2]}</td></tr>)}</tbody></table>
            )}
        </div>
    );
}
