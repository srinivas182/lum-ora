import { Link } from '@inertiajs/react';
import type { Response } from '@lumora/core';
import { worlds } from '@lumora/tokens';
import { useEffect, useRef, useState } from 'react';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { QuestionView } from '../../components/questions';
import { Alert, Lumi } from '../../components/ui';
import { api, messageOf, type AssessmentOptions, type AssessmentQuestion, type AssessmentResult, type AssessmentView } from '../../lib/api';
import { speak } from '../../lib/speech';
import { tr } from '../../lib/i18n';

/**
 * A topic check or test on the website (Sprint 4C), the same as the app.
 * No feedback or hints until the end; then the result per skill, the
 * solution to every question and what to practise next.
 */
export default function Test({ learner, topicUuid }: LearnPageProps & { topicUuid: string }) {
    const base = `/api/v1/learners/${learner.uuid}`;
    const world = learner.world.key;
    const w = worlds[world];
    const little = world === 'little';
    const [options, setOptions] = useState<AssessmentOptions | null>(null);
    const [attempt, setAttempt] = useState<AssessmentView | null>(null);
    const [question, setQuestion] = useState<AssessmentQuestion | null>(null);
    const [result, setResult] = useState<AssessmentResult | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string>();
    const shownAt = useRef(Date.now());

    useEffect(() => {
        api<{ data: AssessmentOptions }>('GET', `${base}/topics/${topicUuid}/assessment`).then((r) => setOptions(r.data)).catch((e) => setError(messageOf(e)));
    }, [base, topicUuid]);

    useEffect(() => {
        shownAt.current = Date.now();
        if (question && little) speak(question.read_aloud, learner.home_language ?? 'en');
    }, [question, little, learner.home_language]);

    async function start() {
        setBusy(true);
        setError(undefined);
        try {
            const { data } = await api<{ data: AssessmentView }>('POST', `${base}/topics/${topicUuid}/assessments`, { kind: options?.kind });
            setAttempt(data);
            setQuestion(data.question);
            if (data.done) setResult(data.result);
        } catch (e) {
            setError(messageOf(e));
        } finally {
            setBusy(false);
        }
    }

    async function answer(response: Response) {
        if (!attempt || !question || busy) return;
        setBusy(true);
        try {
            const { data } = await api<{ data: { question: AssessmentQuestion | null } }>('POST', `${base}/assessments/${attempt.uuid}/responses`, { item: question.uuid, response, ms: Date.now() - shownAt.current });
            if (data.question) setQuestion(data.question);
            else await finish();
        } catch (e) {
            setError(messageOf(e));
        } finally {
            setBusy(false);
        }
    }

    async function finish() {
        if (!attempt) return;
        const { data } = await api<{ data: AssessmentResult }>('POST', `${base}/assessments/${attempt.uuid}/finish`);
        setResult(data);
        setQuestion(null);
    }

    const name = options?.kind === 'test' ? tr('ui.topic-test') : tr('ui.topic-check');
    const card = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };

    return (
        <LearnLayout title={name} active="learn" bare>
            <Link href={`/learn/topics/${topicUuid}`} className="inline-block font-bold underline">← {tr('ui.back-to-the-topic')}</Link>
            {error && <Alert tone="error">{error}</Alert>}

            {!attempt && options && (
                <div className="space-y-4 border p-6" style={card}>
                    <div className="flex items-center gap-4"><Lumi size={64} mood="thinking" /><h1 className="font-display text-3xl font-extrabold">{name}</h1></div>
                    <p className="text-lg">{options.questions} questions · about {options.minutes} minutes{options.calculator ? ' · calculator allowed' : ''}.</p>
                    <p>Take your time. You’ll see how you did and the answers at the end. Hints and Lum AI are off during the {options.kind}.</p>
                    {options.last && <p className="font-bold opacity-75">Last time: {Math.round(options.last.score)}%</p>}
                    <button type="button" disabled={busy} onClick={() => void start()} className="rounded-2xl px-6 py-3 font-display text-lg font-extrabold disabled:opacity-50" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>
                        {options.in_progress ? tr('ui.carry-on') : 'Start'}
                    </button>
                </div>
            )}

            {attempt && question && !result && (
                <div className="space-y-4 border p-6" style={card}>
                    <div className="flex items-center justify-between gap-3">
                        <span className="font-bold opacity-70">{name}</span>
                        <span className="font-bold" aria-live="polite">Question {question.progress.answered + 1} of {question.progress.total}</span>
                    </div>
                    <p className={`font-display font-extrabold ${little ? 'text-3xl' : 'text-2xl'}`}>{question.stem}</p>
                    <QuestionView key={question.uuid} question={question} world={world} disabled={busy} onAnswer={(r) => void answer(r)} />
                    <button type="button" onClick={() => void answer({ value: '' })} className="text-sm font-bold underline opacity-70">{tr('ui.skip-this-one')}</button>
                </div>
            )}

            {result && <Result result={result} world={world} topicUuid={topicUuid} />}
        </LearnLayout>
    );
}

function Result({ result, world, topicUuid }: { result: AssessmentResult; world: keyof typeof worlds; topicUuid: string }) {
    const w = worlds[world];
    const card = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    return (
        <div className="space-y-4">
            <div className="space-y-2 border p-6" style={card}>
                <div className="flex items-center gap-4">
                    <Lumi size={72} mood={result.passed ? 'celebrating' : 'happy'} />
                    <div>
                        <h1 className="font-display text-3xl font-extrabold">{result.right} of {result.total} right</h1>
                        <p className="font-bold opacity-75">{result.passed ? tr('ui.brilliant-work') : tr('ui.good-effort-lets-practise-the-tricky')}</p>
                    </div>
                </div>
                {result.skills.length > 0 && (
                    <ul className="mt-3 space-y-2" aria-label={tr('ui.by-skill')}>
                        {result.skills.map((s) => (
                            <li key={s.skill}>
                                <div className="flex justify-between text-sm font-bold"><span>{s.skill}</span><span>{s.percent}%</span></div>
                                <div className="h-2.5 rounded-full" style={{ background: w.colors.border }}><div className="h-2.5 rounded-full" style={{ width: `${s.percent}%`, background: s.percent >= 70 ? w.colors.primary : w.colors.accent }} /></div>
                            </li>
                        ))}
                    </ul>
                )}
                {result.next.length > 0 && (
                    <div className="mt-3 flex flex-wrap gap-2">
                        {result.next.map((n) => <Link key={n.skill} href={`/learn/topics/${n.topic}/coach`} className="rounded-2xl px-4 py-2 font-bold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{n.label}</Link>)}
                    </div>
                )}
            </div>
            <h2 className="font-display text-xl font-extrabold">{tr('ui.the-answers')}</h2>
            <ol className="space-y-3">
                {result.review.map((r, i) => (
                    <li key={i} className="border p-4" style={card}>
                        <p className="font-bold"><span aria-label={r.correct ? 'Right' : r.answered ? tr('ui.not-right') : 'Skipped'}>{r.correct ? '✓' : r.partial > 0 ? '◐' : '○'}</span> {i + 1}. {r.stem}</p>
                        {!r.correct && r.tip && <p className="mt-1 font-bold" style={{ color: w.colors.accentText }}>{r.tip}</p>}
                        <ol className="mt-1 list-decimal pl-6 text-sm">{r.solution.map((s, j) => <li key={j}>{s}</li>)}</ol>
                    </li>
                ))}
            </ol>
            <Link href={`/learn/topics/${topicUuid}`} className="inline-block font-bold underline">{tr('ui.back-to-the-topic')}</Link>
        </div>
    );
}
