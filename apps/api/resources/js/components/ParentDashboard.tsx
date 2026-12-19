import { Link } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { api, MASTERY_LABEL, messageOf, type Approval, type ChildDashboard, type FamilyDashboard } from '../lib/api';
import { Alert, Button, Card } from './ui';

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
            <h2 className="font-display text-lg font-extrabold">Waiting for you</h2>
            <ul className="space-y-2">
                {items.map((a) => (
                    <li key={a.uuid} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-lumora-canvas px-4 py-3">
                        <span><strong>{a.first_name}</strong> asked: {a.summary}</span>
                        <span className="flex gap-2">
                            <Button onClick={() => void decide(a, 'approve')}>{a.kind === 'plan' ? 'Yes, choose plan' : 'Approve'}</Button>
                            <Button variant="ghost" onClick={() => void decide(a, 'decline')}>Not now</Button>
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
        <section className="space-y-4" aria-label="This week">
            <Approvals items={data.approvals} onDone={load} />
            <h2 className="font-display text-lg font-extrabold">This week</h2>
            <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {data.children.map((c) => (
                    <Link key={c.uuid} href={`/parent/children/${c.uuid}`} className="rounded-2xl bg-white p-4 ring-1 ring-lumora-line hover:shadow-sm">
                        <p className="font-display text-lg font-extrabold">{c.first_name}</p>
                        <p className="text-sm">{c.days} of {c.goal} learning days · {c.minutes} min · {c.sessions} sessions</p>
                        <p className="text-sm text-lumora-muted">{c.mastered > 0 ? `★ ${c.mastered} topic${c.mastered === 1 ? '' : 's'} mastered` : 'No new mastered topics yet'}</p>
                        {c.alerts > 0 && <p className="mt-1 text-sm font-bold text-red-700">⚑ Safety alert: please check in</p>}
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
        setSaved('Saved. It applies on the website and the apps straight away.');
    }
    const w = data.week;
    return (
        <div className="space-y-5">
            <Approvals items={data.approvals} onDone={load} />
            <Card className="space-y-4">
                <h2 className="font-display text-lg font-extrabold">This week</h2>
                <dl className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {[['Learning days', `${w.days} of ${w.goal}`], ['Minutes', String(w.minutes)], ['Sessions finished', String(w.sessions)], ['Mastered', String(w.mastered)]].map(([k, v]) => (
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
                    <h2 className="font-display text-lg font-extrabold">Where {name} needs help</h2>
                    <ul className="space-y-3">
                        {data.weak.map((t) => (
                            <li key={t.topic} className="rounded-2xl bg-lumora-canvas p-4">
                                <p className="font-bold">{t.title} <span className="font-normal text-lumora-muted">· {t.subject} · {t.skill}</span></p>
                                {t.tip && <p className="mt-1 text-sm"><span className="font-bold">How to help at home:</span> {t.tip}</p>}
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
            {data.by_subject.length > 0 && (
                <Card className="space-y-2">
                    <h2 className="font-display text-lg font-extrabold">Mastery by subject</h2>
                    <table className="w-full text-sm">
                        <thead><tr className="text-left text-lumora-muted"><th className="py-1">Subject</th><th>Practising</th><th>Confident</th><th>Mastered</th></tr></thead>
                        <tbody>{data.by_subject.map((s) => <tr key={s.subject} className="border-t border-lumora-line"><td className="py-1.5 font-bold">{s.subject}</td><td>{s.practising}</td><td>{s.confident}</td><td>{s.mastered}</td></tr>)}</tbody>
                    </table>
                    <p className="text-xs text-lumora-muted">{name} sees words like “Confident”, never these numbers.</p>
                </Card>
            )}
            <Card className="space-y-2">
                <h2 className="font-display text-lg font-extrabold">Lum AI</h2>
                <p className="text-sm">{data.lum.messages_this_week} questions this week{data.lum.topics.length > 0 ? `, about ${data.lum.topics.join(', ')}` : ''}.{data.lum.safety_alerts > 0 ? ` ${data.lum.safety_alerts} safety alert${data.lum.safety_alerts === 1 ? '' : 's'} in the last 30 days.` : ''}</p>
            </Card>
            <Card className="space-y-4">
                <div>
                    <h2 className="font-display text-lg font-extrabold">Learning time</h2>
                    <p className="text-sm text-lumora-muted">Applies on the website and the apps, by South African time. {c.now.resting ? `${name} is resting now.` : `${name} has learned ${c.now.minutes_today} minutes today.`}</p>
                </div>
                <div className="flex flex-wrap items-center gap-3 text-sm">
                    <label className="flex items-center gap-2">Daily limit
                        <select value={c.daily_minutes ?? ''} onChange={(e) => void saveControls({ daily_minutes: e.target.value === '' ? null : Number(e.target.value) })} className="min-h-11 rounded-xl border border-lumora-line px-3">
                            <option value="">No limit</option>
                            {[15, 30, 45, 60, 90, 120].map((m) => <option key={m} value={m}>{m} minutes</option>)}
                        </select>
                    </label>
                    <label className="flex items-center gap-2">Bedtime
                        <input type="time" value={c.bedtime ?? ''} onChange={(e) => setData({ ...data, controls: { ...c, bedtime: e.target.value || null } })} onBlur={() => void saveControls({})} className="min-h-11 rounded-xl border border-lumora-line px-3" />
                    </label>
                    {c.bedtime && <button type="button" className="text-sm font-bold underline" onClick={() => void saveControls({ bedtime: null })}>No bedtime</button>}
                    <label className="flex items-center gap-2"><input type="checkbox" checked={c.lum_enabled} onChange={(e) => void saveControls({ lum_enabled: e.target.checked })} /> Lum AI on</label>
                </div>
                {saved && <p className="text-sm text-lumora-muted">{saved}</p>}
            </Card>
        </div>
    );
}
