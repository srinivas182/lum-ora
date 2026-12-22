import { worlds } from '@lumora/tokens';
import { useEffect, useMemo, useState } from 'react';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { api, messageOf, type ExamOptions, type RevisionSession, type RevisionView } from '../../lib/api';
import { useT } from '../../lib/i18n';

const dayName = (iso: string) => new Date(`${iso}T12:00:00+02:00`).toLocaleDateString('en-ZA', { weekday: 'short', day: 'numeric', month: 'short', timeZone: 'Africa/Johannesburg' });

/** Sprint 18C: exam dates and the revision plan (weakest first, spaced, at most 2 a day). Same as the app. */
export default function Revision({ learner }: LearnPageProps) {
    const t = useT();
    const tk = (k: string) => t(k as Parameters<typeof t>[0]);
    const w = worlds[learner.world.key];
    const base = `/api/v1/learners/${learner.uuid}`;
    const [v, setV] = useState<RevisionView | null>(null);
    const [subjects, setSubjects] = useState<{ code: string; name: string }[]>([]);
    const [draft, setDraft] = useState<{ subject: string; label: string; date: string }[]>([]);
    const [error, setError] = useState<string | null>(null);
    const take = (x: RevisionView) => { setV(x); setDraft(x.exams.map((e) => ({ subject: e.subject_code, label: e.label ?? '', date: e.date }))); };
    useEffect(() => {
        void api<{ data: RevisionView }>('GET', `${base}/revision`).then((r) => take(r.data)).catch((e) => setError(messageOf(e)));
        void api<{ data: ExamOptions }>('GET', `${base}/exams`).then((r) => setSubjects(r.data.subjects)).catch(() => undefined);
    }, [base]);
    const call = async (method: 'PUT' | 'POST', path: string, body?: Record<string, unknown>) => {
        setError(null);
        try { take((await api<{ data: RevisionView }>(method, `${base}/revision${path}`, body)).data); } catch (e) { setError(messageOf(e)); }
    };
    const byDay = useMemo(() => {
        const m = new Map<string, RevisionSession[]>();
        for (const s of v?.sessions ?? []) m.set(s.date, [...(m.get(s.date) ?? []), s]);
        return Array.from(m.entries());
    }, [v]);
    const card = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    const btn = { background: w.colors.primary, color: w.colors.onPrimary };
    const today = new Date().toLocaleDateString('en-CA', { timeZone: 'Africa/Johannesburg' });

    return (
        <LearnLayout title={t('rev.open')} active="learn">
            <h1 className="font-display text-3xl font-extrabold">{t('rev.open')}</h1>
            <p className="mt-1 max-w-3xl">{t('rev.intro')}</p>
            {error && <p role="alert" className="mt-3 rounded-xl p-3 font-bold" style={{ background: w.colors.accentSoft }}>{error}</p>}
            {v && (
                <div className="mt-5 grid gap-6 lg:grid-cols-[22rem_1fr]">
                    <section className="space-y-3 border p-5" style={card}>
                        <h2 className="font-display text-xl font-extrabold">{t('rev.exams')}</h2>
                        {v.suggested.length > 0 && (
                            <button type="button" onClick={() => void call('POST', '/suggested')} className="w-full rounded-xl p-3 text-left text-sm font-bold" style={{ background: w.colors.accentSoft }}>
                                📅 {t('rev.suggest', { date: dayName(v.suggested[0].date) })}
                            </button>
                        )}
                        {draft.map((d, i) => (
                            <div key={i} className="space-y-1 rounded-xl p-2" style={{ background: w.colors.backgroundAlt }}>
                                <select aria-label={t('exam.subject')} value={d.subject} onChange={(e) => setDraft(draft.map((x, j) => (j === i ? { ...x, subject: e.target.value } : x)))} className="block w-full rounded-lg border px-2 py-1.5" style={{ borderColor: w.colors.border }}>
                                    {subjects.map((s) => <option key={s.code} value={s.code}>{s.name}</option>)}
                                </select>
                                <div className="flex gap-2">
                                    <input aria-label={t('rev.label')} placeholder={t('rev.label')} value={d.label} maxLength={60} onChange={(e) => setDraft(draft.map((x, j) => (j === i ? { ...x, label: e.target.value } : x)))} className="min-w-0 flex-1 rounded-lg border px-2 py-1.5" style={{ borderColor: w.colors.border }} />
                                    <input type="date" aria-label={t('rev.date')} value={d.date} min={today} onChange={(e) => setDraft(draft.map((x, j) => (j === i ? { ...x, date: e.target.value } : x)))} className="rounded-lg border px-2 py-1.5" style={{ borderColor: w.colors.border }} />
                                </div>
                                {v.exams[i] && v.exams[i].date === d.date && <p className="text-xs" style={{ color: w.colors.textMuted }}>{t('rev.days', { n: v.exams[i].days })}</p>}
                                <button type="button" className="text-xs font-bold underline" onClick={() => setDraft(draft.filter((_, j) => j !== i))}>{t('rev.remove')}</button>
                            </div>
                        ))}
                        <button type="button" className="text-sm font-bold underline" onClick={() => setDraft([...draft, { subject: subjects[0]?.code ?? '', label: '', date: '' }])}>+ {t('rev.addExam')}</button>
                        <button type="button" disabled={draft.some((d) => !d.subject || !d.date)} onClick={() => void call('PUT', '/exams', { exams: draft.map((d) => ({ subject: d.subject, label: d.label || null, date: d.date })) })}
                            className="block rounded-2xl px-5 py-2 font-bold disabled:opacity-50" style={btn}>{t('rev.save')}</button>
                    </section>
                    <section className="space-y-3">
                        <h2 className="font-display text-xl font-extrabold">{t('rev.plan')}</h2>
                        {byDay.length === 0 && <p>{t('rev.none')}</p>}
                        {byDay.map(([date, list]) => (
                            <div key={date} className="border p-4" style={{ ...card, outline: date === today ? `2px solid ${w.colors.primary}` : undefined }}>
                                <p className="font-bold">{date === today ? `${t('rev.today')} · ` : ''}{dayName(date)}</p>
                                <ul className="mt-2 space-y-2">
                                    {list.map((s) => (
                                        <li key={s.uuid} className={`flex flex-wrap items-center gap-3 rounded-xl p-2 ${s.status !== 'planned' ? 'opacity-60' : ''}`} style={{ background: w.colors.backgroundAlt }}>
                                            <span className="flex-1 text-sm"><span className="font-bold">{s.subject} · {s.topic.title}</span><br />{tk(`rev.round.${s.round}`)} · {t('rev.min', { n: s.minutes })}{s.reason ? ` · ${s.reason}` : ''}</span>
                                            {s.status === 'planned' ? (
                                                <span className="flex flex-wrap items-center gap-2">
                                                    {date <= today && <a href={`/learn/topics/${s.topic.uuid}/coach`} onClick={() => void api('PUT', `${base}/revision/sessions/${s.uuid}`, { status: 'done' })} className="rounded-full px-3 py-1 text-sm font-bold" style={btn}>{t('rev.start')}</a>}
                                                    <button type="button" className="text-xs font-bold underline" onClick={() => void call('PUT', `/sessions/${s.uuid}`, { status: 'done' })}>{t('rev.done')}</button>
                                                    <button type="button" className="text-xs font-bold underline" onClick={() => void call('PUT', `/sessions/${s.uuid}`, { status: 'skipped' })}>{t('rev.skip')}</button>
                                                    <label className="text-xs font-bold">{t('rev.move')} <input type="date" min={today} defaultValue={s.date} onChange={(e) => e.target.value && void call('PUT', `/sessions/${s.uuid}`, { date: e.target.value })} className="rounded border px-1" style={{ borderColor: w.colors.border }} /></label>
                                                </span>
                                            ) : <span className="text-xs font-bold">{s.status === 'done' ? '✓' : '–'}</span>}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        ))}
                    </section>
                </div>
            )}
        </LearnLayout>
    );
}
