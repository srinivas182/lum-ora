import { Link } from '@inertiajs/react';
import type { Response } from '@lumora/core';
import { worlds } from '@lumora/tokens';
import { useCallback, useEffect, useRef, useState } from 'react';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { LumPanel } from '../../components/LumPanel';
import { QuestionView } from '../../components/questions';
import { ReadAlong } from '../../components/ReadAlong';
import { Alert, Lumi } from '../../components/ui';
import { api, messageOf, type CoachAnswerReply, type CoachQuestion, type CoachSessionView, type CoachSummary, type TopicLesson } from '../../lib/api';
import { readContent, speak, stopSpeaking } from '../../lib/speech';
import { tr } from '../../lib/i18n';

type Phase = 'explain' | 'question' | 'feedback' | 'summary';

/**
 * The coach player on the website (Sprint 4A, S4-5), the same flow and design
 * as the app: explanation card (skippable once seen) → adaptive quiz →
 * strengths and "let's work on". A worked example is one tap away from any
 * question. Little Builders hear everything and never see a red screen.
 * The Studio has keyboard shortcuts (Enter: next, E: example).
 */
export default function Coach({ learner, topicUuid }: LearnPageProps & { topicUuid: string }) {
    const focus = typeof window === 'undefined' ? null : new URLSearchParams(window.location.search).get('focus');
    const base = `/api/v1/learners/${learner.uuid}`;
    const world = learner.world.key;
    const w = worlds[world];
    const little = world === 'little';
    const lang = learner.home_language ?? 'en';
    const [session, setSession] = useState<CoachSessionView | null>(null);
    const [lesson, setLesson] = useState<TopicLesson | null>(null);
    const [question, setQuestion] = useState<CoachQuestion | null>(null);
    const [reply, setReply] = useState<CoachAnswerReply | null>(null);
    const [summary, setSummary] = useState<CoachSummary | null>(null);
    const [phase, setPhase] = useState<Phase>('question');
    const [lum, setLum] = useState(false);
    const [explain, setExplain] = useState<{ item: string; response: unknown | null } | null>(null);
    const [lastResponse, setLastResponse] = useState<unknown>(null);
    const [example, setExample] = useState<number | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string>();
    const shownAt = useRef(Date.now());

    useEffect(() => {
        Promise.all([
            api<{ data: CoachSessionView }>('POST', `${base}/topics/${topicUuid}/coach`, focus ? { focus } : {}),
            api<{ data: TopicLesson }>('GET', `${base}/topics/${topicUuid}/lesson`),
        ]).then(([s, l]) => {
            setSession(s.data);
            setLesson(l.data);
            setQuestion(s.data.question);
            setSummary(s.data.summary);
            setPhase(s.data.done ? 'summary' : !s.data.explanation_seen && l.data.explanation ? 'explain' : 'question');
        }).catch((e) => setError(messageOf(e)));
        return () => stopSpeaking();
    }, [base, topicUuid]);

    useEffect(() => {
        shownAt.current = Date.now();
        if (phase === 'question' && question && little) speak(question.read_aloud, lang);
    }, [phase, question, little, lang]);

    const startQuiz = useCallback(async () => {
        if (session) await api('POST', `${base}/coach/${session.uuid}/explanation-seen`).catch(() => undefined);
        setPhase('question');
    }, [base, session]);

    async function answer(response: Response) {
        if (!session || !question || busy) return;
        setBusy(true);
        setError(undefined);
        try {
            const { data } = await api<{ data: CoachAnswerReply }>('POST', `${base}/coach/${session.uuid}/answers`, { item: question.uuid, response, ms: Date.now() - shownAt.current });
            setReply(data);
            setLastResponse(response);
            setPhase('feedback');
            if (little) speak(data.correct ? tr('ui.well-done') : (data.feedback?.message ?? tr('ui.lets-look-at-it-together')), lang);
        } catch (e) {
            setError(messageOf(e));
        } finally {
            setBusy(false);
        }
    }

    const next = useCallback(() => {
        if (!reply) return;
        if (reply.done) {
            setSummary(reply.summary);
            setPhase('summary');
        } else {
            setQuestion(reply.question);
            setPhase('question');
        }
        setReply(null);
    }, [reply]);

    async function stop() {
        if (!session) return;
        const { data } = await api<{ data: { summary: CoachSummary } }>('POST', `${base}/coach/${session.uuid}/finish`);
        setSummary(data.summary);
        setPhase('summary');
    }

    // The Studio: Enter goes on, E opens an example.
    useEffect(() => {
        if (world !== 'future') return;
        const onKey = (e: KeyboardEvent) => {
            if ((e.target as HTMLElement)?.tagName === 'INPUT') return;
            if (e.key === 'Enter' && phase === 'feedback') { e.preventDefault(); next(); }
            if ((e.key === 'e' || e.key === 'E') && (lesson?.worked_examples.length ?? 0) > 0) setExample(0);
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [world, phase, next, lesson]);

    const card = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    const progress = reply?.progress ?? (question ? { answered: question.progress.answered, length: question.progress.length } : null);

    return (
        <LearnLayout title={session?.topic.title ?? 'Coach'} active="learn" bare={little}>
            <div className="flex items-center justify-between gap-3">
                <Link href={`/learn/topics/${topicUuid}`} className="font-bold underline">← {session?.topic.title ?? tr('ui.topic')}</Link>
                {progress && phase !== 'summary' && phase !== 'explain' && <Trail answered={progress.answered} length={progress.length} world={world} />}
            </div>
            {error && (error.includes(tr('ui.more-on-monday')) ? (
                <div className="flex items-center gap-4 border p-6" style={card}><Lumi size={72} mood="celebrating" /><p className="text-xl font-bold">{error}</p></div>
            ) : <Alert tone="error">{error}</Alert>)}
            {!session && !error && <p>{tr('ui.loading')}</p>}

            {phase === 'explain' && lesson?.explanation && (
                <article className="space-y-3 border p-6" style={card}>
                    <h1 className="font-display text-2xl font-extrabold">{lesson.explanation.body.title}</h1>
                    <ReadAlong learnerUuid={learner.uuid} item={lesson.explanation.uuid} language={lesson.language} world={world}
                        parts={lesson.explanation.body.paragraphs.map((text, i) => ({ part: `paragraph:${i}`, text }))} />
                    <button type="button" onClick={() => void startQuiz()} className="rounded-2xl px-6 py-3 font-display text-lg font-extrabold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>
                        {little ? tr('ui.lets-play') : tr('ui.lets-practise')}
                    </button>
                </article>
            )}

            {lum && question && (
                <LumPanel learnerUuid={learner.uuid} world={world} language={lang} voiceLanguage={learner.voice_language} title={lesson?.topic.title} onClose={() => { setLum(false); setExplain(null); }} explain={explain ?? undefined}
                    lesson={lesson?.explanation ? { title: lesson.topic.title, text: lesson.explanation.body.paragraphs.join(' '), href: `/learn/topics/${topicUuid}` } : null}
                    context={{ type: 'item', item: question.uuid, attempts: phase === 'feedback' ? 1 : 0, finished: phase === 'feedback' }} />
            )}
            {(phase === 'question' || phase === 'feedback') && question && (
                <div className="space-y-4 border p-6" style={card} aria-live="polite">
                    <div className="flex flex-wrap items-start justify-between gap-2">
                        <p className={`font-display font-extrabold ${little ? 'text-3xl' : world === 'future' ? 'text-xl' : 'text-2xl'}`}>{question.stem}</p>
                        <div className="flex gap-2">
                            <button type="button" onClick={() => void readContent({ learnerUuid: learner.uuid, item: question.uuid, part: 'read_aloud', text: question.read_aloud, language: lang })} className="rounded-full border px-3 py-1.5 text-sm font-bold" aria-label={tr('ui.read-the-question-to-me')}>🔊</button>
                            {(lesson?.worked_examples.length ?? 0) > 0 && <button type="button" onClick={() => setExample(0)} className="rounded-full border px-3 py-1.5 text-sm font-bold">{tr('ui.show-me-an-example')}</button>}
                            <button type="button" onClick={() => setLum(true)} className="rounded-full border px-3 py-1.5 text-sm font-bold">✦ Ask Lumi</button>
                            {phase === 'question' && <button type="button" onClick={() => { setExplain({ item: question.uuid, response: null }); setLum(true); }} className="rounded-full border px-3 py-1.5 text-sm font-bold">{tr('ui.explain-this')}</button>}
                        </div>
                    </div>
                    <QuestionView key={question.uuid} question={question} world={world} disabled={busy || phase === 'feedback'} onAnswer={(r) => void answer(r)} />

                    {phase === 'feedback' && reply && (
                        <div className="space-y-3 border-t pt-4" style={{ borderColor: w.colors.border }}>
                            {reply.correct ? (
                                <p className="font-display text-2xl font-extrabold">{little ? '🌟 Well done!' : tr('ui.thats-right')}</p>
                            ) : (
                                <div className="space-y-2 rounded-2xl p-4" style={{ background: w.colors.accentSoft }}>
                                    <p className="font-display text-xl font-extrabold">{reply.partial > 0 ? tr('ui.nearly-there') : little ? tr('ui.lets-look-at-it-together') : tr('ui.not-quite')}</p>
                                    {reply.feedback?.message && <p className="font-bold">{reply.feedback.message}</p>}
                                    {(reply.feedback?.solution.length ?? 0) > 0 && <ol className="list-decimal space-y-1 pl-6">{reply.feedback!.solution.map((s, i) => <li key={i}>{s}</li>)}</ol>}
                                    <button type="button" onClick={() => { setExplain({ item: question.uuid, response: lastResponse }); setLum(true); }} className="rounded-full border px-3 py-1.5 text-sm font-bold" style={{ borderColor: w.colors.border, background: w.colors.surface }}>
                                        ✦ Explain my answer
                                    </button>
                                </div>
                            )}
                            {reply.offer_help && (
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="font-bold">{tr('ui.want-some-help')}</span>
                                    {lesson?.explanation && <button type="button" onClick={() => setPhase('explain')} className="rounded-full border px-3 py-1.5 font-bold">{tr('ui.explain-it-again')}</button>}
                                    {(lesson?.worked_examples.length ?? 0) > 0 && <button type="button" onClick={() => setExample(0)} className="rounded-full border px-3 py-1.5 font-bold">{tr('ui.show-me-an-example')}</button>}
                                </div>
                            )}
                            <button type="button" autoFocus onClick={next} className="rounded-2xl px-6 py-3 font-display text-lg font-extrabold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>
                                {reply.done ? tr('ui.see-how-i-did') : 'Next'}
                            </button>
                        </div>
                    )}
                    {phase === 'question' && <button type="button" onClick={() => void stop()} className="block text-sm font-bold underline opacity-70">{tr('ui.thats-enough-for-now')}</button>}
                </div>
            )}

            {phase === 'summary' && summary && <Summary summary={summary} world={world} topicUuid={topicUuid} card={card} onAgain={() => window.location.reload()} />}

            {example !== null && lesson && lesson.worked_examples[example] && (
                <div role="dialog" aria-modal="true" aria-label={tr('ui.worked-example')} className="fixed inset-0 z-40 flex items-end justify-center bg-black/40 p-4 sm:items-center" onClick={() => setExample(null)}>
                    <div className="max-h-[85vh] w-full max-w-xl overflow-auto border p-6" style={card} onClick={(e) => e.stopPropagation()}>
                        <p className="text-sm font-bold uppercase opacity-60">Example {example + 1} of {lesson.worked_examples.length}</p>
                        <p className="mt-1 text-lg font-bold">{lesson.worked_examples[example]!.body.problem}</p>
                        <ol className="mt-3 list-decimal space-y-2 pl-6">{lesson.worked_examples[example]!.body.steps.map((s, i) => <li key={i}>{s.text}</li>)}</ol>
                        <p className="mt-3 font-bold">Answer: {lesson.worked_examples[example]!.body.answer}</p>
                        <div className="mt-4 flex gap-2">
                            {example + 1 < lesson.worked_examples.length && <button type="button" onClick={() => setExample(example + 1)} className="rounded-full border px-4 py-2 font-bold">{tr('ui.another-example')}</button>}
                            <button type="button" autoFocus onClick={() => setExample(null)} className="rounded-full px-4 py-2 font-bold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{tr('ui.back-to-my-question')}</button>
                        </div>
                    </div>
                </div>
            )}
        </LearnLayout>
    );
}

/** Progress: dots for Little, a trail for Rising, a count for The Studio. */
function Trail({ answered, length, world }: { answered: number; length: number; world: keyof typeof worlds }) {
    const w = worlds[world];
    if (world === 'future') return <span className="text-sm font-bold opacity-70">{answered} / {length}</span>;
    return (
        <div className="flex items-center gap-1.5" aria-label={`Question ${Math.min(answered + 1, length)} of ${length}`}>
            {Array.from({ length }, (_, i) => (
                <span key={i} className={world === 'little' ? 'size-4 rounded-full' : 'h-2 w-5 rounded-full'} style={{ background: i < answered ? w.colors.primary : w.colors.border }} />
            ))}
        </div>
    );
}

function Summary({ summary, world, topicUuid, card, onAgain }: { summary: CoachSummary; world: keyof typeof worlds; topicUuid: string; card: React.CSSProperties; onAgain: () => void }) {
    const w = worlds[world];
    const little = world === 'little';
    useEffect(() => { if (little) speak(summary.strong.length > 0 ? `You were great at ${summary.strong.join(' and ')}!` : tr('ui.great-practising')); }, [little, summary]);
    return (
        <div className="space-y-4 border p-6" style={card}>
            <div className="flex items-center gap-4"><Lumi size={72} mood="celebrating" /><h1 className="font-display text-3xl font-extrabold">{little ? tr('ui.great-practising') : tr('ui.nice-work')}</h1></div>
            {summary.strong.length > 0 && <div><p className="font-bold">{tr('ui.youre-strong-at')}</p><ul className="mt-1 list-disc pl-6">{summary.strong.map((s) => <li key={s}>{s}</li>)}</ul></div>}
            {summary.work_on.length > 0 && <div><p className="font-bold">{tr('ui.lets-work-on')}</p><ul className="mt-1 list-disc pl-6">{summary.work_on.map((s) => <li key={s}>{s}</li>)}</ul></div>}
            {summary.tips.length > 0 && <div className="rounded-2xl p-4" style={{ background: w.colors.accentSoft }}><p className="font-bold">{tr('ui.remember')}</p>{summary.tips.map((t) => <p key={t}>{t}</p>)}</div>}
            <div className="flex flex-wrap gap-2">
                <button type="button" onClick={onAgain} className="rounded-2xl px-6 py-3 font-display font-extrabold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{tr('ui.practise-again')}</button>
                <Link href="/learn/learn" className="rounded-2xl border px-6 py-3 font-display font-extrabold" style={{ borderColor: w.colors.border }}>{tr('ui.back-to-my-plan')}</Link>
                <Link href={`/learn/topics/${topicUuid}`} className="self-center font-bold underline">{tr('ui.read-the-lesson')}</Link>
            </div>
        </div>
    );
}
