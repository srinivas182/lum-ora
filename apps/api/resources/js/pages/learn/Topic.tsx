import { Link } from '@inertiajs/react';
import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { LumPanel } from '../../components/LumPanel';
import { ReadAlong } from '../../components/ReadAlong';
import { Alert, Lumi } from '../../components/ui';
import { api, messageOf, type ContentReportReason, type TopicLesson } from '../../lib/api';
import { speak, stopSpeaking } from '../../lib/speech';
import { tr } from '../../lib/i18n';

const REASONS = (): { key: ContentReportReason; label: string }[] => [
    { key: 'wrong_answer', label: tr('ui.something-is-wrong') },
    { key: 'confusing', label: tr('ui.its-confusing') },
    { key: 'typo', label: 'A spelling mistake' },
    { key: 'inappropriate', label: tr('ui.its-not-ok-for-children') },
    { key: 'other', label: tr('ui.something-else') },
];

/**
 * A topic's lesson (S3-10, no videos): a short explanation, read aloud on
 * request, and worked examples revealed step by step. Every piece has
 * "Report a problem"; a reported piece disappears for this learner at once.
 * Practice with the coach arrives in Sprint 4.
 */
export default function Topic({ learner, topicUuid }: LearnPageProps & { topicUuid: string }) {
    const [lum, setLum] = useState(false);
    const [lesson, setLesson] = useState<TopicLesson | null>(null);
    const [error, setError] = useState<string>();
    const [notice, setNotice] = useState<string>();
    const w = worlds[learner.world.key];
    const little = learner.world.key === 'little';
    const url = `/api/v1/learners/${learner.uuid}/topics/${topicUuid}/lesson`;

    const load = () => api<{ data: TopicLesson }>('GET', url).then((r) => setLesson(r.data)).catch((e) => setError(messageOf(e)));
    useEffect(() => { void load(); return () => stopSpeaking(); }, [url]); // eslint-disable-line react-hooks/exhaustive-deps

    async function report(uuid: string, reason: ContentReportReason) {
        try {
            const r = await api<{ data: { message: string } }>('POST', `/api/v1/learners/${learner.uuid}/content/${uuid}/report`, { reason });
            setNotice(r.data.message);
            await load();
        } catch (e) {
            setError(messageOf(e));
        }
    }

    const card = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };

    return (
        <LearnLayout title={lesson?.topic.title ?? tr('ui.topic')} active="learn">
            <Link href="/learn/learn" className="inline-block font-bold underline">← My plan</Link>
            {error && <Alert tone="error">{error}</Alert>}
            {notice && <Alert tone="success">{notice}</Alert>}
            {!lesson ? <p>{tr('ui.loading')}</p> : (
                <>
                    <h1 className={`font-display font-extrabold ${little ? 'text-4xl' : 'text-3xl'}`}>{lesson.topic.title}</h1>
                    {lesson.coming_soon ? (
                        <div className="flex items-center gap-4 border p-5" style={card}>
                            <Lumi size={64} mood="thinking" />
                            <p className="font-bold">{tr('ui.this-lesson-is-being-written-check')}</p>
                        </div>
                    ) : (
                        <>
                            {lesson.explanation && (
                                <article className="space-y-3 border p-6" style={card} aria-labelledby="explain">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <h2 id="explain" className="font-display text-2xl font-extrabold">{lesson.explanation.body.title}</h2>
                                    </div>
                                    {lesson.explanation.body.diagram_svg && (
                                        <img alt="" className="mx-auto max-h-64" src={`data:image/svg+xml;charset=utf-8,${encodeURIComponent(lesson.explanation.body.diagram_svg)}`} />
                                    )}
                                    <ReadAlong learnerUuid={learner.uuid} item={lesson.explanation.uuid} language={lesson.language} world={learner.world.key}
                                        parts={lesson.explanation.body.paragraphs.map((text, i) => ({ part: `paragraph:${i}`, text }))} />
                                    {(lesson.explanation.body.key_terms ?? []).length > 0 && (
                                        <dl className="grid gap-2 sm:grid-cols-2">
                                            {lesson.explanation.body.key_terms!.map((k) => (
                                                <div key={k.term} className="rounded-xl p-3" style={{ background: w.colors.accentSoft }}><dt className="font-bold">{k.term}</dt><dd>{k.meaning}</dd></div>
                                            ))}
                                        </dl>
                                    )}
                                    <ReportProblem onReport={(r) => void report(lesson.explanation!.uuid, r)} />
                                </article>
                            )}
                            {lesson.worked_examples.map((ex, i) => <WorkedExample key={ex.uuid} index={i + 1} example={ex} card={card} language={lesson.language} onReport={(r) => void report(ex.uuid, r)} />)}
                            <div className="flex flex-wrap items-center gap-4 border p-5" style={card}>
                                <Lumi size={56} mood="happy" />
                                <p className="flex-1 font-bold">{little ? tr('ui.ready-to-play') : tr('ui.ready-to-practise-with-your-coach')}</p>
                                <Link href={`/learn/topics/${topicUuid}/coach`} className="rounded-2xl px-6 py-3 font-display text-lg font-extrabold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{little ? tr('ui.lets-go') : tr('ui.start-practising')}</Link>
                                {!little && <Link href={`/learn/topics/${topicUuid}/test`} className="rounded-2xl border px-6 py-3 font-display text-lg font-extrabold" style={{ borderColor: w.colors.border }}>{tr('ui.check-what-i-know')}</Link>}
                                <button type="button" onClick={() => setLum(true)} className="rounded-2xl border px-6 py-3 font-display text-lg font-extrabold" style={{ borderColor: w.colors.border }}>✦ Ask Lumi</button>
                            </div>
                        </>
                    )}
                </>
            )}
            {lum && <LumPanel learnerUuid={learner.uuid} world={learner.world.key} language={learner.home_language ?? 'en'} voiceLanguage={learner.voice_language} title={lesson?.topic.title} context={{ type: 'topic', topic: topicUuid }} onClose={() => setLum(false)}
                lesson={lesson?.explanation ? { title: lesson.topic.title, text: lesson.explanation.body.paragraphs.join(' '), href: `/learn/topics/${topicUuid}` } : null} />}
        </LearnLayout>
    );
}

function WorkedExample({ index, example, card, language, onReport }: { index: number; example: TopicLesson['worked_examples'][number]; card: React.CSSProperties; language: string; onReport: (r: ContentReportReason) => void }) {
    const [shown, setShown] = useState(1);
    const steps = example.body.steps;
    return (
        <article className="space-y-3 border p-6" style={card} aria-label={`Example ${index}`}>
            <p className="text-sm font-bold uppercase opacity-60">Example {index}</p>
            <p className="text-lg font-bold">{example.body.problem}</p>
            <ol className="list-decimal space-y-2 pl-6">
                {steps.slice(0, shown).map((s, i) => <li key={i}>{s.text}</li>)}
            </ol>
            {shown < steps.length ? (
                <button type="button" onClick={() => { setShown(shown + 1); speak(steps[shown]!.read_aloud ?? steps[shown]!.text, language); }} className="rounded-full border px-4 py-2 font-bold">{tr('ui.next-step')}</button>
            ) : (
                <p className="font-bold">Answer: {example.body.answer}</p>
            )}
            <ReportProblem onReport={onReport} />
        </article>
    );
}

function ReportProblem({ onReport }: { onReport: (r: ContentReportReason) => void }) {
    const [open, setOpen] = useState(false);
    return (
        <div className="pt-2">
            {!open ? (
                <button type="button" onClick={() => setOpen(true)} className="text-sm font-bold underline opacity-70">{tr('ui.report-a-problem')}</button>
            ) : (
                <div role="group" aria-label={tr('ui.whats-the-problem')} className="flex flex-wrap gap-2">
                    {REASONS().map((r) => <button key={r.key} type="button" onClick={() => { setOpen(false); onReport(r.key); }} className="rounded-full border px-3 py-1.5 text-sm font-bold">{r.label}</button>)}
                    <button type="button" onClick={() => setOpen(false)} className="px-3 py-1.5 text-sm underline">{tr('common.cancel')}</button>
                </div>
            )}
        </div>
    );
}
