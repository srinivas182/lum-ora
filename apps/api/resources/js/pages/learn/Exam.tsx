import type { Response } from '@lumora/core';
import { worlds } from '@lumora/tokens';
import { useEffect, useRef, useState } from 'react';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { QuestionView } from '../../components/questions';
import { api, messageOf, type ExamResult, type ExamView } from '../../lib/api';
import { useT } from '../../lib/i18n';

const clock = (s: number) => `${Math.floor(s / 3600) > 0 ? `${Math.floor(s / 3600)}:` : ''}${String(Math.floor((s % 3600) / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;

/** Sprint 18B: one exam sitting: timer, sections and marks, one pause, hand in, then marks and the memo. */
export default function Exam({ learner, examUuid }: LearnPageProps & { examUuid: string }) {
    const t = useT();
    const world = learner.world.key;
    const w = worlds[world];
    const base = `/api/v1/learners/${learner.uuid}/exams/${examUuid}`;
    const [exam, setExam] = useState<ExamView | null>(null);
    const [left, setLeft] = useState(0);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const shownAt = useRef(Date.now());

    const take = (v: ExamView) => { setExam(v); setLeft(v.seconds_left); shownAt.current = Date.now(); };
    useEffect(() => { void api<{ data: ExamView }>('GET', base).then((r) => take(r.data)).catch((e) => setError(messageOf(e))); }, [base]);
    useEffect(() => {
        if (exam?.status !== 'in_progress') return;
        const tick = setInterval(() => setLeft((s) => {
            if (s <= 1) { void api<{ data: ExamView }>('GET', base).then((r) => take(r.data)); return 0; }
            return s - 1;
        }), 1000);
        return () => clearInterval(tick);
    }, [exam?.status, base]);

    const call = async (path: string, body?: Record<string, unknown>) => {
        setBusy(true);
        setError(null);
        try { take((await api<{ data: ExamView }>('POST', `${base}${path}`, body)).data); } catch (e) { setError(messageOf(e)); } finally { setBusy(false); }
    };
    const answer = (response: Response) => exam?.question && void call('/responses', { item: exam.question.uuid, response, ms: Date.now() - shownAt.current });
    const card = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };

    return (
        <LearnLayout title={exam?.title ?? t('exam.open')} active="learn" bare>
            <a href="/learn/exams" className="inline-block font-bold underline">← {t('exam.back')}</a>
            {error && <p role="alert" className="rounded-xl p-3 font-bold" style={{ background: w.colors.accentSoft }}>{error}</p>}
            {exam && exam.status !== 'done' && (
                <div className="sticky top-0 z-10 flex flex-wrap items-center justify-between gap-3 border p-3" style={card}>
                    <span className="font-display text-lg font-extrabold">{exam.title}</span>
                    <span className={`rounded-full px-4 py-1 font-display text-lg font-extrabold tabular-nums ${left < 300 && exam.status === 'in_progress' ? 'bg-red-100 text-red-800' : ''}`} style={left >= 300 ? { background: w.colors.accentSoft } : undefined} aria-live={left < 60 ? 'assertive' : 'off'}>
                        ⏱ {t('exam.timeLeft', { t: clock(left) })}
                    </span>
                    <span className="flex gap-2">
                        {exam.can_pause && <button type="button" disabled={busy} onClick={() => void call('/pause')} className="rounded-full border px-4 py-1.5 text-sm font-bold" style={{ borderColor: w.colors.border }}>{t('exam.pause')}</button>}
                        <button type="button" disabled={busy} onClick={() => { if (window.confirm(t('exam.handInSure'))) void call('/finish'); }} className="rounded-full px-4 py-1.5 text-sm font-bold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{t('exam.handIn')}</button>
                    </span>
                </div>
            )}
            {exam?.status === 'paused' && (
                <div className="space-y-3 border p-6" style={card}>
                    <p className="font-bold">{t('exam.paused')}</p>
                    <button type="button" disabled={busy} onClick={() => void call('/resume')} className="rounded-2xl px-6 py-3 font-display text-lg font-extrabold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{t('exam.resume')}</button>
                </div>
            )}
            {exam?.status === 'in_progress' && exam.question && (
                <div className="space-y-4 border p-6" style={card}>
                    <div className="flex flex-wrap items-center justify-between gap-2 text-sm font-bold" style={{ color: w.colors.textMuted }}>
                        <span>{exam.question.section}</span>
                        <span>{t('exam.question', { n: exam.question.progress.answered + 1, total: exam.question.progress.total })} · ({t('exam.marks', { n: exam.question.marks })})</span>
                    </div>
                    <p className="font-display text-2xl font-extrabold">{exam.question.stem}</p>
                    <QuestionView key={exam.question.uuid} question={exam.question} world={world} disabled={busy} onAnswer={answer} />
                    <button type="button" onClick={() => answer({ value: '' })} className="text-sm font-bold underline opacity-70">{t('exam.skip')}</button>
                </div>
            )}
            {exam?.status === 'done' && exam.result && <Result result={exam.result} w={w} t={t} />}
        </LearnLayout>
    );
}

function Result({ result, w, t }: { result: ExamResult; w: (typeof worlds)[keyof typeof worlds]; t: ReturnType<typeof useT> }) {
    const card = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    const bar = (p: number) => (
        <div className="h-2.5 rounded-full" style={{ background: w.colors.border }}><div className="h-2.5 rounded-full" style={{ width: `${p}%`, background: p >= 50 ? w.colors.primary : w.colors.accent }} /></div>
    );
    return (
        <div className="space-y-4">
            <div className="space-y-2 border p-6" style={card}>
                <h1 className="font-display text-3xl font-extrabold">{t('exam.resultTitle', { marks: result.marks, total: result.total })}</h1>
                <p className="text-lg font-bold">{t('exam.percentLevel', { p: result.percent, level: result.level })}</p>
                {result.out_of_time && <p className="text-sm font-bold" style={{ color: w.colors.accentText }}>{t('exam.outOfTime')}</p>}
            </div>
            <div className="grid gap-4 md:grid-cols-2">
                <section className="space-y-2 border p-5" style={card}>
                    <h2 className="font-display text-xl font-extrabold">{t('exam.bySection')}</h2>
                    {result.sections.map((s) => <div key={s.section}><div className="flex justify-between text-sm font-bold"><span>{s.section}</span><span>{s.got}/{s.marks}</span></div>{bar(s.percent)}</div>)}
                </section>
                <section className="space-y-2 border p-5" style={card}>
                    <h2 className="font-display text-xl font-extrabold">{t('exam.byTopic')}</h2>
                    {result.topics.map((s) => (
                        <div key={s.title}>
                            <div className="flex justify-between text-sm font-bold"><span>{s.title}</span><span>{s.percent}%</span></div>{bar(s.percent)}
                            {s.percent < 50 && s.topic && <a href={`/learn/topics/${s.topic}/coach`} className="text-xs font-bold underline">{t('exam.practise')}</a>}
                        </div>
                    ))}
                </section>
            </div>
            <h2 className="font-display text-xl font-extrabold">{t('exam.memo')}</h2>
            <ol className="space-y-3">
                {result.review.map((r, i) => (
                    <li key={i} className="border p-4" style={card}>
                        <p className="text-xs font-bold" style={{ color: w.colors.textMuted }}>{r.section} · {r.got}/{r.marks}</p>
                        <p className="font-bold">{i + 1}. {r.stem}</p>
                        {r.got < r.marks && r.tip && <p className="mt-1 font-bold" style={{ color: w.colors.accentText }}>{r.tip}</p>}
                        <ol className="mt-1 list-decimal pl-6 text-sm">{r.memo.map((m, j) => <li key={j}>{m}</li>)}</ol>
                    </li>
                ))}
            </ol>
        </div>
    );
}
