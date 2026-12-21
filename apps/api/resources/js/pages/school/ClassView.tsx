import { Link } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import SchoolLayout from '../../components/SchoolLayout';
import { Card } from '../../components/ui';

interface Row { uuid: string; name: string; grade: string | null; days_7: number; minutes_7: number; days_30: number; minutes_30: number; last_active: string | null; practising: number; confident: number; mastered: number; weak: number; flags: ('inactive' | 'struggling')[] }
interface View {
    class: { uuid: string; name: string; grade: string | null; code: string };
    summary: { learners: number; active_7: number; minutes_7: number; mastered: number; flagged: number };
    learners: Row[];
    weak_topics: { title: string; subject: string; term: number | null; learners: number; share: number }[];
}

const FLAG = { inactive: { label: 'No learning in 7 days', tone: 'bg-amber-100 text-amber-900' }, struggling: { label: '3+ weak topics', tone: 'bg-red-100 text-red-800' } } as const;

/**
 * A class in School Hub (Sprint 11C): progress, weak topics, engagement and
 * flags. Monitoring only: no chats, safety details, payments or contacts.
 */
export default function ClassView({ school, view }: { school: { name: string }; view: View }) {
    const [sort, setSort] = useState<'name' | 'days_7' | 'weak'>('name');
    const [flaggedOnly, setFlaggedOnly] = useState(false);
    const rows = useMemo(() => [...view.learners].filter((r) => !flaggedOnly || r.flags.length > 0)
        .sort((a, b) => (sort === 'name' ? a.name.localeCompare(b.name) : (b[sort] as number) - (a[sort] as number))), [view.learners, sort, flaggedOnly]);
    const s = view.summary;
    const day = (d: string | null) => (d ? new Date(d).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' }) : 'Never');

    return (
        <SchoolLayout title={view.class.name} school={school.name}>
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div>
                    <Link href="/school" className="text-sm font-bold underline">← All classes</Link>
                    <h1 className="font-display text-4xl font-extrabold tracking-tight">{view.class.name}</h1>
                    <p className="text-lumora-muted">{view.class.grade ?? 'Mixed grades'} · class code <span className="font-mono font-bold tracking-widest">{view.class.code}</span></p>
                </div>
                <a href={`/school/classes/${view.class.uuid}/export.csv`} className="rounded-2xl bg-lumora-charcoal px-4 py-3 font-display font-extrabold text-white">Export CSV</a>
            </div>

            <div className="grid gap-3 sm:grid-cols-5">
                {[['Learners', s.learners], ['Learned this week', `${s.active_7} of ${s.learners}`], ['Minutes this week', s.minutes_7], ['Topics mastered', s.mastered], ['Need attention', s.flagged]].map(([label, value]) => (
                    <div key={String(label)} className="rounded-2xl bg-white p-4 ring-1 ring-lumora-line">
                        <p className="text-xs font-bold uppercase tracking-wide text-lumora-muted">{label}</p>
                        <p className="font-display text-2xl font-extrabold">{value}</p>
                    </div>
                ))}
            </div>

            <Card className="space-y-3">
                <h2 className="font-display text-xl font-extrabold">Weak topics in this class</h2>
                <p className="text-sm text-lumora-muted">Topics where learners got less than 60% right in the last 30 days (at least 3 answers, not yet mastered).</p>
                {view.weak_topics.length === 0 ? <p className="text-sm">No weak topics right now.</p> : (
                    <ul className="space-y-2">
                        {view.weak_topics.map((t) => (
                            <li key={`${t.subject}-${t.title}`} className="grid grid-cols-[1fr_auto] items-center gap-3">
                                <div>
                                    <p className="font-bold">{t.title}</p>
                                    <p className="text-xs text-lumora-muted">{t.subject}{t.term ? ` · Term ${t.term}` : ''}</p>
                                </div>
                                <div className="flex items-center gap-2" aria-label={`${t.learners} learners`}>
                                    <div className="h-2 w-32 overflow-hidden rounded-full bg-lumora-canvas" aria-hidden><div className="h-2 bg-red-500" style={{ width: `${Math.round(t.share * 100)}%` }} /></div>
                                    <span className="w-24 text-right text-sm font-bold">{t.learners} {t.learners === 1 ? 'learner' : 'learners'}</span>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </Card>

            <Card className="space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="font-display text-xl font-extrabold">Learners</h2>
                    <div className="flex flex-wrap items-center gap-3 text-sm">
                        <label className="flex items-center gap-2"><input type="checkbox" checked={flaggedOnly} onChange={(e) => setFlaggedOnly(e.target.checked)} /> Needs attention only</label>
                        <label className="flex items-center gap-2">Sort
                            <select value={sort} onChange={(e) => setSort(e.target.value as typeof sort)} className="min-h-10 rounded-xl border border-lumora-line px-2">
                                <option value="name">Name</option><option value="days_7">Most active</option><option value="weak">Most weak topics</option>
                            </select>
                        </label>
                    </div>
                </div>
                {rows.length === 0 ? <p className="text-sm text-lumora-muted">{view.learners.length === 0 ? 'No learners have joined yet. Share the class code with families.' : 'Nobody needs attention right now.'}</p> : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead>
                                <tr className="text-left text-lumora-muted">
                                    <th className="py-2 pr-3">Learner</th><th className="px-2">Days (7)</th><th className="px-2">Min (7)</th><th className="px-2">Days (30)</th><th className="px-2">Last active</th>
                                    <th className="px-2">Practising</th><th className="px-2">Confident</th><th className="px-2">Mastered</th><th className="px-2">Weak</th><th className="px-2">Flags</th>
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((r) => (
                                    <tr key={r.uuid} className="border-t border-lumora-line">
                                        <td className="py-2 pr-3"><Link href={`/school/classes/${view.class.uuid}/learners/${r.uuid}`} className="font-bold underline">{r.name}</Link><span className="block text-xs text-lumora-muted">{r.grade}</span></td>
                                        <td className="px-2">{r.days_7}</td><td className="px-2">{r.minutes_7}</td><td className="px-2">{r.days_30}</td><td className="px-2">{day(r.last_active)}</td>
                                        <td className="px-2">{r.practising}</td><td className="px-2">{r.confident}</td><td className="px-2">{r.mastered}</td><td className="px-2">{r.weak}</td>
                                        <td className="px-2"><div className="flex flex-wrap gap-1">{r.flags.map((f) => <span key={f} className={`rounded-full px-2 py-0.5 text-xs font-bold ${FLAG[f].tone}`}>{FLAG[f].label}</span>)}</div></td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </Card>
            <p className="text-xs text-lumora-muted">Schools see learning progress only. Chats, safety details, payments and family contact details are never shown.</p>
        </SchoolLayout>
    );
}
