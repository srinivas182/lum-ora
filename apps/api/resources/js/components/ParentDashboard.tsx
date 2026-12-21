import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { api, MASTERY_LABEL, messageOf, type Approval, type ChildDashboard, type FamilyDashboard } from '../lib/api';
import { Alert, Button, Card } from './ui';
import { tr } from '../lib/i18n';

/** Requests waiting for the parent (Sprint 6D). */
export function Approvals({ items, onDone }: { items: Approval[]; onDone: () => void }) {
    const [error, setError] = useState<string | null>(null);
    if (items.length === 0) return null;
    async function decide(a: Approval, decision: 'approve' | 'decline') {
        try {
            const r = await api<{ data: { status: string; next: string | null } }>('POST', `/api/v1/approvals/${a.uuid}`, { decision });
            if (r.data.next) window.location.assign(r.data.next);
            else onDone();
        } catch (e) {
            setError(messageOf(e));
        }
    }
    return (
        <Card className="space-y-3 ring-2 ring-amber-300">
            <h2 className="font-display text-lg font-extrabold">{tr('ui.waiting-for-you')}</h2>
            <ul className="space-y-2">
                {items.map((a) => (
                    <li key={a.uuid} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-lumora-canvas px-4 py-3">
                        <span>{tr('ui.asked', { name: a.first_name, summary: a.summary })}</span>
                        <span className="flex gap-2">
                            <Button onClick={() => void decide(a, 'approve')}>{a.kind === 'plan' ? tr('ui.yes-choose-plan') : tr('ui.approve')}</Button>
                            <Button variant="ghost" onClick={() => void decide(a, 'decline')}>{tr('ui.not-now')}</Button>
                        </span>
                    </li>
                ))}
            </ul>
            {error && <Alert tone="error">{error}</Alert>}
        </Card>
    );
}

/** All children's week on one screen (Sprint 6D, family overview). */
export function FamilyOverview() {
    const [data, setData] = useState<FamilyDashboard | null>(null);
    const load = () => void api<{ data: FamilyDashboard }>('GET', '/api/v1/parent/dashboard').then((r) => setData(r.data)).catch(() => undefined);
    useEffect(load, []);
    if (!data || data.children.length === 0) return null;
    return (
        <section className="space-y-4" aria-label={tr('ui.this-week')}>
            <Approvals items={data.approvals} onDone={load} />
            <LessonWallet balance={data.wallet_cents ?? 0} />
            <h2 className="font-display text-lg font-extrabold">{tr('ui.this-week')}</h2>
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {data.children.map((c) => (
                    <Link key={c.uuid} href={`/parent/children/${c.uuid}`} className="rounded-2xl bg-white p-4 ring-1 ring-lumora-line hover:shadow-sm">
                        <p className="font-display text-lg font-extrabold">{c.first_name}</p>
                        <p className="text-sm">{tr('ui.child-week-line', { days: c.days, goal: c.goal, minutes: c.minutes, sessions: c.sessions })}</p>
                        <p className="text-sm text-lumora-muted">{c.mastered > 0 ? tr('ui.n-mastered', { n: c.mastered }) : tr('ui.no-new-mastered-topics-yet')}</p>
                        {c.alerts > 0 && <p className="mt-1 text-sm font-bold text-red-700">{tr('ui.safety-alert-check-in')}</p>}
                    </Link>
                ))}
            </div>
        </section>
    );
}

/** One child's dashboard and controls (Sprint 6D). */
export function ChildOverview({ learnerUuid, name }: { learnerUuid: string; name: string }) {
    const [data, setData] = useState<ChildDashboard | null>(null);
    const [saved, setSaved] = useState<string | null>(null);
    const load = () => void api<{ data: ChildDashboard }>('GET', `/api/v1/learners/${learnerUuid}/dashboard`).then((r) => setData(r.data)).catch(() => undefined);
    useEffect(load, [learnerUuid]);
    if (!data) return null;
    const c = data.controls;
    async function saveControls(body: Record<string, unknown>) {
        const r = await api<{ data: ChildDashboard['controls'] }>('PUT', `/api/v1/learners/${learnerUuid}/controls`, { daily_minutes: c.daily_minutes, bedtime: c.bedtime, lum_enabled: c.lum_enabled, ...body });
        setData({ ...data!, controls: r.data });
        setSaved(tr('ui.saved-it-applies-on-the-website'));
    }
    const w = data.week;
    return (
        <div className="space-y-5">
            <Approvals items={data.approvals} onDone={load} />
            <Card className="space-y-4">
                <h2 className="font-display text-lg font-extrabold">{tr('ui.this-week')}</h2>
                <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {[[tr('ui.learning-days'), tr('ui.n-of-goal', { n: w.days, goal: w.goal })], [tr('ui.minutes'), String(w.minutes)], [tr('ui.sessions-finished'), String(w.sessions)], [tr('ui.mastered'), String(w.mastered)]].map(([k, v]) => (
                        <div key={k} className="rounded-2xl bg-lumora-canvas p-3"><dt className="text-xs font-bold text-lumora-muted">{k}</dt><dd className="font-display text-2xl font-extrabold">{v}</dd></div>
                    ))}
                </dl>
                {data.mastery_changes.length > 0 && (
                    <ul className="space-y-1 text-sm">
                        {data.mastery_changes.map((m, i) => <li key={i}><strong>{m.title}</strong>: {MASTERY_LABEL[m.from]} → {MASTERY_LABEL[m.to]} <span className="text-lumora-muted">· {m.reason}</span></li>)}
                    </ul>
                )}
            </Card>
            {data.weak.length > 0 && (
                <Card className="space-y-3">
                    <h2 className="font-display text-lg font-extrabold">{tr('ui.where-needs-help', { name })}</h2>
                    <ul className="space-y-3">
                        {data.weak.map((t) => (
                            <li key={t.topic} className="rounded-2xl bg-lumora-canvas p-4">
                                <p className="font-bold">{t.title} <span className="font-normal text-lumora-muted">· {t.subject} · {t.skill}</span></p>
                                {t.tip && <p className="mt-1 text-sm"><span className="font-bold">{tr('ui.how-to-help-at-home')}</span> {t.tip}</p>}
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
            {data.by_subject.length > 0 && (
                <Card className="space-y-2">
                    <h2 className="font-display text-lg font-extrabold">{tr('ui.mastery-by-subject')}</h2>
                    <table className="w-full text-sm">
                        <thead><tr className="text-left text-lumora-muted"><th className="py-1">{tr('ui.subject')}</th><th>{tr('ui.practising')}</th><th>{tr('ui.confident')}</th><th>{tr('ui.mastered')}</th></tr></thead>
                        <tbody>{data.by_subject.map((s) => <tr key={s.subject} className="border-t border-lumora-line"><td className="py-1.5 font-bold">{s.subject}</td><td>{s.practising}</td><td>{s.confident}</td><td>{s.mastered}</td></tr>)}</tbody>
                    </table>
                    <p className="text-xs text-lumora-muted">{tr('ui.sees-words-not-numbers', { name })}</p>
                </Card>
            )}
            <Card className="space-y-2">
                <h2 className="font-display text-lg font-extrabold">Lum AI</h2>
                <p className="text-sm">{tr('ui.questions-this-week', { n: data.lum.messages_this_week })}{data.lum.topics.length > 0 ? tr('ui.about-topics', { topics: data.lum.topics.join(', ') }) : ''}.{data.lum.safety_alerts > 0 ? ` ${tr('ui.safety-alerts-30-days', { n: data.lum.safety_alerts })}` : ''}</p>
            </Card>
            <Card className="space-y-4">
                <div>
                    <h2 className="font-display text-lg font-extrabold">{tr('ui.learning-time')}</h2>
                    <p className="text-sm text-lumora-muted">{tr('ui.applies-everywhere')} {c.now.resting ? tr('ui.is-resting-now', { name }) : tr('ui.learned-minutes-today', { name, n: c.now.minutes_today })}</p>
                </div>
                <div className="flex flex-wrap items-center gap-3 text-sm">
                    <label className="flex items-center gap-2">{tr('ui.daily-limit')}
                        <select value={c.daily_minutes ?? ''} onChange={(e) => void saveControls({ daily_minutes: e.target.value === '' ? null : Number(e.target.value) })} className="min-h-11 rounded-xl border border-lumora-line px-3">
                            <option value="">{tr('ui.no-limit')}</option>
                            {[15, 30, 45, 60, 90, 120].map((m) => <option key={m} value={m}>{m} minutes</option>)}
                        </select>
                    </label>
                    <label className="flex items-center gap-2">{tr('ui.bedtime')}
                        <input type="time" value={c.bedtime ?? ''} onChange={(e) => setData({ ...data, controls: { ...c, bedtime: e.target.value || null } })} onBlur={() => void saveControls({})} className="min-h-11 rounded-xl border border-lumora-line px-3" />
                    </label>
                    {c.bedtime && <button type="button" className="text-sm font-bold underline" onClick={() => void saveControls({ bedtime: null })}>{tr('ui.no-bedtime')}</button>}
                    <label className="flex items-center gap-2"><input type="checkbox" checked={c.lum_enabled} onChange={(e) => void saveControls({ lum_enabled: e.target.checked })} /> {tr('ui.lum-ai-on')}</label>
                    <label className="flex items-center gap-2">{tr('parent.break')}
                        <select value={c.break_minutes ?? ''} onChange={(e) => void saveControls({ break_minutes: e.target.value === '' ? null : Number(e.target.value) })} className="min-h-11 rounded-xl border border-lumora-line px-3">
                            <option value="">{tr('parent.break.default', { n: c.break_default ?? 25 })}</option>
                            {[10, 15, 20, 25, 30, 40, 45, 60].map((m) => <option key={m} value={m}>{m} minutes</option>)}
                            <option value="0">{tr('parent.break.off')}</option>
                        </select>
                    </label>
                </div>
                <p className="text-xs text-lumora-muted">{tr('parent.break.help')}</p>
                {saved && <p className="text-sm text-lumora-muted">{saved}</p>}
            </Card>
        </div>
    );
}

const GATEWAY_NAME: Record<string, string> = { yoco: 'Card (Yoco)', paystack: 'Card or EFT (Paystack)' };

/** Sprint 17B: the family lesson wallet, with top-ups through the payment gateways. */
function LessonWallet({ balance }: { balance: number }) {
    const [open, setOpen] = useState(false);
    const [info, setInfo] = useState<{ gateways: string[]; amounts: number[]; entries: { amount_cents: number; kind: string; note: string | null; at: string }[] } | null>(null);
    const [amount, setAmount] = useState(20000);
    const [gateway, setGateway] = useState('');
    const [error, setError] = useState<string | null>(null);
    const done = typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('topup') : null;
    useEffect(() => {
        if (!open || info) return;
        void api<{ data: { gateways: string[]; amounts: number[]; entries: { amount_cents: number; kind: string; note: string | null; at: string }[] } }>('GET', '/api/v1/me/wallet').then((r) => { setInfo(r.data); setGateway(r.data.gateways[0] ?? ''); });
    }, [open, info]);
    const pay = async () => {
        setError(null);
        try {
            const r = await api<{ data: { url: string } }>('POST', '/api/v1/me/wallet/topups', { amount_cents: amount, gateway, return_url: `${window.location.origin}/parent` });
            window.location.href = r.data.url;
        } catch (e) { setError(e instanceof Error ? e.message : String(e)); }
    };
    return (
        <div className="space-y-3 rounded-3xl bg-white p-4 ring-1 ring-lumora-line">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <span><span className="block text-sm font-bold text-lumora-muted">Lesson wallet</span><span className="font-display text-2xl font-extrabold">R{(balance / 100).toFixed(2)}</span></span>
                <span className="max-w-sm text-sm text-lumora-muted">Lessons with Lumora teachers are paid from here. The price is held when a lesson is booked and returned if it’s cancelled in time.</span>
                <button type="button" onClick={() => setOpen(!open)} className="rounded-full bg-lumora-charcoal px-4 py-2 text-sm font-bold text-white">{open ? 'Close' : 'Top up'}</button>
            </div>
            {done === 'done' && <p className="text-sm font-bold text-emerald-700">Thank you. The wallet updates as soon as the payment is confirmed, usually within a minute.</p>}
            {open && info && (
                <div className="space-y-3 border-t border-lumora-line pt-3">
                    {info.gateways.length === 0 ? <p className="text-sm">Top-ups aren’t switched on yet. You can pay by EFT; Lumora adds it to the wallet.</p> : (
                        <>
                            <div className="flex flex-wrap gap-2">
                                {info.amounts.map((a) => (
                                    <button key={a} type="button" aria-pressed={amount === a} onClick={() => setAmount(a)} className={`rounded-full px-4 py-2 text-sm font-bold ring-1 ${amount === a ? 'bg-lumora-yellow/50 ring-lumora-charcoal' : 'ring-lumora-line'}`}>R{a / 100}</button>
                                ))}
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {info.gateways.map((g) => (
                                    <button key={g} type="button" aria-pressed={gateway === g} onClick={() => setGateway(g)} className={`rounded-full px-4 py-2 text-sm font-bold ring-1 ${gateway === g ? 'bg-lumora-yellow/50 ring-lumora-charcoal' : 'ring-lumora-line'}`}>{GATEWAY_NAME[g] ?? g}</button>
                                ))}
                            </div>
                            <button type="button" onClick={() => void pay()} className="rounded-full bg-lumora-charcoal px-5 py-2 font-bold text-white">Pay R{amount / 100}</button>
                        </>
                    )}
                    {error && <p role="alert" className="text-sm font-bold text-red-700">{error}</p>}
                    {info.entries.length > 0 && (
                        <ul className="space-y-1 text-sm">
                            {info.entries.slice(0, 8).map((e, i) => <li key={i} className="flex justify-between gap-3"><span>{e.note ?? e.kind} · <span className="text-lumora-muted">{e.at.slice(0, 10)}</span></span><span className={e.amount_cents < 0 ? '' : 'text-emerald-700'}>{e.amount_cents < 0 ? '−' : '+'}R{(Math.abs(e.amount_cents) / 100).toFixed(2)}</span></li>)}
                        </ul>
                    )}
                </div>
            )}
        </div>
    );
}
