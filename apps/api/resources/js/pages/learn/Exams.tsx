import { router } from '@inertiajs/react';
import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { api, messageOf, type ExamOptions, type ExamView } from '../../lib/api';
import { useT } from '../../lib/i18n';

/** Sprint 18B: tests and mock exams. Term test, timed test, and (Grade 12) matric mocks. Same as the app. */
export default function Exams({ learner }: LearnPageProps) {
    const t = useT();
    const w = worlds[learner.world.key];
    const base = `/api/v1/learners/${learner.uuid}/exams`;
    const [o, setO] = useState<ExamOptions | null>(null);
    const [subject, setSubject] = useState('');
    const [term, setTerm] = useState(1);
    const [minutes, setMinutes] = useState(40);
    const [topics, setTopics] = useState<{ uuid: string; title: string; term: number }[]>([]);
    const [picked, setPicked] = useState<string[]>([]);
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    useEffect(() => { void api<{ data: ExamOptions }>('GET', base).then((r) => { setO(r.data); setSubject(r.data.subjects[0]?.code ?? ''); }).catch((e) => setError(messageOf(e))); }, [base]);
    useEffect(() => {
        if (!subject) return;
        setPicked([]);
        void api<{ data: { uuid: string; title: string; term: number }[] }>('GET', `${base}/topics?subject=${subject}`).then((r) => setTopics(r.data)).catch(() => setTopics([]));
    }, [base, subject]);

    const start = async (body: Record<string, unknown>) => {
        setBusy(true);
        setError(null);
        try {
            const r = await api<{ data: ExamView }>('POST', base, body);
            router.visit(`/learn/exams/${r.data.uuid}`);
        } catch (e) { setError(messageOf(e)); } finally { setBusy(false); }
    };
    const card = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    const btn = { background: w.colors.primary, color: w.colors.onPrimary };
    const select = 'mt-1 block w-full rounded-xl border px-2 py-2 font-normal';

    return (
        <LearnLayout title={t('exam.open')} active="learn">
            <h1 className="font-display text-3xl font-extrabold">{t('exam.open')}</h1>
            <p className="mt-1 max-w-3xl">{t('exam.intro')}</p>
            <a href="/learn/revision" className="mt-2 inline-block font-bold underline">🗓️ {t('rev.open')}</a>
            {error && <p role="alert" className="mt-3 rounded-xl p-3 font-bold" style={{ background: w.colors.accentSoft }}>{error}</p>}
            {o && !o.allowed && <p className="mt-3 rounded-xl p-3 font-bold" style={{ background: w.colors.accentSoft }}>{t('exam.premium')}</p>}
            {o?.open && (
                <a href={`/learn/exams/${o.open.uuid}`} className="mt-4 block rounded-2xl p-4 font-display text-lg font-extrabold" style={btn}>▶ {t('exam.carryOn', { title: o.open.title })}</a>
            )}
            {o && o.allowed && !o.open && (
                <div className="mt-5 grid gap-4 lg:grid-cols-3">
                    <section className="space-y-3 border p-5" style={card}>
                        <h2 className="font-display text-xl font-extrabold">📅 {t('exam.term')}</h2>
                        <p className="text-sm">{t('exam.termBody', { n: o.term_minutes })}</p>
                        <label className="block text-sm font-bold">{t('exam.subject')}
                            <select value={subject} onChange={(e) => setSubject(e.target.value)} className={select} style={{ borderColor: w.colors.border }}>{o.subjects.map((s) => <option key={s.code} value={s.code}>{s.name}</option>)}</select>
                        </label>
                        <fieldset><legend className="text-sm font-bold">{t('exam.termPick')}</legend>
                            <div className="mt-1 flex gap-2">{[1, 2, 3, 4].map((n) => <button key={n} type="button" aria-pressed={term === n} onClick={() => setTerm(n)} className="h-10 w-10 rounded-full border font-bold" style={{ borderColor: term === n ? w.colors.primary : w.colors.border, background: term === n ? w.colors.accentSoft : w.colors.surface }}>{n}</button>)}</div>
                        </fieldset>
                        <button type="button" disabled={busy || !subject} onClick={() => void start({ kind: 'term', subject, term })} className="rounded-2xl px-5 py-2 font-bold disabled:opacity-50" style={btn}>{t('exam.start')}</button>
                    </section>
                    <section className="space-y-3 border p-5" style={card}>
                        <h2 className="font-display text-xl font-extrabold">⏱️ {t('exam.timed')}</h2>
                        <p className="text-sm">{t('exam.timedBody')}</p>
                        <label className="block text-sm font-bold">{t('exam.subject')}
                            <select value={subject} onChange={(e) => setSubject(e.target.value)} className={select} style={{ borderColor: w.colors.border }}>{o.subjects.map((s) => <option key={s.code} value={s.code}>{s.name}</option>)}</select>
                        </label>
                        <fieldset><legend className="text-sm font-bold">{t('exam.topics')}</legend>
                            <div className="mt-1 max-h-40 space-y-1 overflow-y-auto">
                                {topics.map((tp) => (
                                    <label key={tp.uuid} className="flex items-center gap-2 text-sm"><input type="checkbox" checked={picked.includes(tp.uuid)} onChange={(e) => setPicked(e.target.checked ? [...picked, tp.uuid].slice(0, 8) : picked.filter((x) => x !== tp.uuid))} />{tp.title}</label>
                                ))}
                            </div>
                        </fieldset>
                        <fieldset><legend className="text-sm font-bold">{t('exam.length')}</legend>
                            <div className="mt-1 flex gap-2">{o.timed_minutes.map((m) => <button key={m} type="button" aria-pressed={minutes === m} onClick={() => setMinutes(m)} className="rounded-full border px-3 py-1 text-sm font-bold" style={{ borderColor: minutes === m ? w.colors.primary : w.colors.border, background: minutes === m ? w.colors.accentSoft : w.colors.surface }}>{t('exam.min', { n: m })}</button>)}</div>
                        </fieldset>
                        <button type="button" disabled={busy || picked.length === 0} onClick={() => void start({ kind: 'timed', subject, topics: picked, minutes })} className="rounded-2xl px-5 py-2 font-bold disabled:opacity-50" style={btn}>{t('exam.start')}</button>
                    </section>
                    {learner.grade?.code === '12' && (
                        <section className="space-y-3 border p-5" style={card}>
                            <h2 className="font-display text-xl font-extrabold">🎓 {t('exam.mock')}</h2>
                            <p className="text-sm">{t('exam.mockBody')}</p>
                            {o.papers.length === 0 && <p className="text-sm">{t('exam.none')}</p>}
                            <ul className="space-y-2">
                                {o.papers.map((p) => (
                                    <li key={p.id} className="flex items-center justify-between gap-2 rounded-xl p-2" style={{ background: w.colors.backgroundAlt }}>
                                        <span className="text-sm"><span className="block font-bold">{p.title}</span>{Math.floor(p.minutes / 60)}h{p.minutes % 60 ? ` ${p.minutes % 60}m` : ''} · {t('exam.marks', { n: p.marks })}</span>
                                        <button type="button" disabled={busy} onClick={() => void start({ kind: 'mock', paper: p.id })} className="rounded-full px-3 py-1 text-sm font-bold disabled:opacity-50" style={btn}>{t('exam.start')}</button>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    )}
                </div>
            )}
            {o && o.history.length > 0 && (
                <section className="mt-6 space-y-2 border p-5" style={card}>
                    <h2 className="font-display text-xl font-extrabold">{t('exam.history')}</h2>
                    <ul className="space-y-1">
                        {o.history.map((h) => (
                            <li key={h.uuid}><a href={`/learn/exams/${h.uuid}`} className="flex justify-between gap-3 text-sm font-bold underline-offset-2 hover:underline"><span>{h.title}</span><span>{h.percent !== null ? `${Math.round(h.percent)}% · ${t('exam.level', { n: h.level ?? 1 })}` : ''}</span></a></li>
                        ))}
                    </ul>
                </section>
            )}
        </LearnLayout>
    );
}
