import { Link } from '@inertiajs/react';
import type { AvatarChoice } from '@lumora/avatar';
import { worlds } from '@lumora/tokens';
import { useEffect, useRef, useState } from 'react';
import { AvatarFigure } from '../../components/avatar';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { api, type SimulationChoiceReply, type SimulationFinishReply, type SimulationRunView, type SimulationSayReply, type SimulationTurn, type SimulationView } from '../../lib/api';
import { useLocale, useT } from '../../lib/i18n';
import { speak, stopSpeaking } from '../../lib/speech';

type Recogniser = { lang: string; interimResults: boolean; onresult: (e: { results: ArrayLike<ArrayLike<{ transcript: string }>> }) => void; onend: () => void; onerror: () => void; start: () => void; stop: () => void };
const recogniserClass = (): (new () => Recogniser) | null => {
    if (typeof window === 'undefined') return null;
    const w = window as unknown as { SpeechRecognition?: new () => Recogniser; webkitSpeechRecognition?: new () => Recogniser };
    return w.SpeechRecognition ?? w.webkitSpeechRecognition ?? null;
};

/**
 * A career simulation (Sprint 13B), the same as the app: a day in the job as
 * scenes. The avatar wears the career outfit, Lumi narrates, decisions get
 * feedback (never a score), characters talk back by voice or text, and
 * finishing earns the outfit.
 */
export default function Simulation({ learner, simKey }: LearnPageProps & { simKey: string }) {
    const t = useT();
    const locale = useLocale();
    const world = learner.world.key;
    const w = worlds[world];
    const base = `/api/v1/learners/${learner.uuid}`;
    const [sim, setSim] = useState<SimulationView | null>(null);
    const [missing, setMissing] = useState(false);
    const [run, setRun] = useState<SimulationRunView | null>(null);
    const [scene, setScene] = useState(0);
    const [feedback, setFeedback] = useState<Record<number, SimulationChoiceReply>>({});
    const [turns, setTurns] = useState<Record<number, SimulationTurn[]>>({});
    const [talkDone, setTalkDone] = useState<Record<number, boolean>>({});
    const [left, setLeft] = useState<Record<number, number>>({});
    const [text, setText] = useState('');
    const [busy, setBusy] = useState(false);
    const [listening, setListening] = useState(false);
    const [reflection, setReflection] = useState('');
    const [finished, setFinished] = useState<SimulationFinishReply | null>(null);
    const [error, setError] = useState<string | null>(null);
    const recogniser = useRef<Recogniser | null>(null);

    useEffect(() => {
        void api<{ data: SimulationView }>('GET', `${base}/simulations/${simKey}?lang=${locale}`).then((r) => setSim(r.data)).catch(() => setMissing(true));
        return () => stopSpeaking();
    }, [base, simKey, locale]);

    const start = async () => {
        const r = await api<{ data: SimulationRunView }>('POST', `${base}/simulations/${simKey}/runs`);
        setRun(r.data);
        setScene(r.data.finished ? 0 : r.data.scene);
        const restored: Record<number, SimulationTurn[]> = {};
        const done: Record<number, boolean> = {};
        Object.entries(r.data.turns).forEach(([k, v]) => { restored[Number(k)] = v; done[Number(k)] = v.some((x) => x.goal); });
        setTurns(restored);
        setTalkDone(done);
    };

    const go = (n: number) => {
        stopSpeaking();
        setScene(n);
        setError(null);
        if (run) void api('PUT', `${base}/simulation-runs/${run.uuid}/scene`, { scene: n }).catch(() => undefined);
    };
    const choose = async (option: number) => {
        if (!run) return;
        const r = await api<{ data: SimulationChoiceReply }>('POST', `${base}/simulation-runs/${run.uuid}/choices?lang=${locale}`, { scene, option });
        setFeedback({ ...feedback, [scene]: r.data });
        setRun({ ...run, choices: { ...run.choices, [scene]: option } });
    };
    const say = async (input: 'text' | 'voice', said?: string) => {
        const words = (said ?? text).trim();
        if (!run || !words || busy) return;
        setBusy(true);
        setError(null);
        try {
            const r = await api<{ data: SimulationSayReply }>('POST', `${base}/simulation-runs/${run.uuid}/say?lang=${locale}`, { scene, text: words, input });
            const now = new Date().toISOString();
            setTurns({ ...turns, [scene]: [...(turns[scene] ?? []), { who: 'learner', text: r.data.blocked ? '…' : words, at: now }, { who: 'character', text: r.data.reply, at: now, goal: r.data.goal_met, helplines: r.data.helplines }] });
            setLeft({ ...left, [scene]: r.data.turns_left });
            if (r.data.done) setTalkDone({ ...talkDone, [scene]: true });
            setText('');
            if (input === 'voice') speak(r.data.reply, locale);
        } catch (e) {
            setError(e instanceof Error ? e.message : String(e));
        } finally {
            setBusy(false);
        }
    };
    const listen = () => {
        const R = recogniserClass();
        if (!R) { setError(t('sim.noMic')); return; }
        if (listening) { recogniser.current?.stop(); return; }
        const rec = new R();
        rec.lang = locale === 'zu' ? 'zu-ZA' : 'en-ZA';
        rec.interimResults = false;
        rec.onresult = (e) => { const heard = Array.from(e.results).map((x) => x[0]?.transcript ?? '').join(' '); setText(heard); void say('voice', heard); };
        rec.onend = () => setListening(false);
        rec.onerror = () => setListening(false);
        recogniser.current = rec;
        setListening(true);
        rec.start();
    };
    const finish = async () => {
        if (!run) return;
        setBusy(true);
        try {
            const r = await api<{ data: SimulationFinishReply }>('POST', `${base}/simulation-runs/${run.uuid}/finish`, { reflection });
            setFinished(r.data);
        } catch (e) {
            setError(e instanceof Error ? e.message : String(e));
        } finally {
            setBusy(false);
        }
    };

    const box = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    const s = sim?.scenes[scene];
    // The server sends the learner's own avatar already wearing the outfit (S13-4).
    const wearing = sim ? (sim.avatar as unknown as AvatarChoice) : null;
    const canNext = s && (s.kind === 'narrate' || (s.kind === 'decide' && feedback[scene] !== undefined) || (s.kind === 'roleplay' && talkDone[scene]));

    return (
        <LearnLayout title={sim?.title ?? t('sim.try')} active="explore">
            <Link href={sim?.career ? `/learn/careers/${sim.career}` : '/learn/careers'} className="font-bold underline" style={{ color: w.colors.accentText }}>← {t('sim.back')}</Link>
            {missing && <p className="font-bold">{t('careers.none')}</p>}
            {sim && wearing && (
                <div className="mt-4 grid gap-6 md:grid-cols-[16rem_1fr]">
                    <aside className="flex flex-col items-center gap-2 border p-4 text-center" style={box}>
                        <AvatarFigure choice={wearing} world={world === 'little' ? 'rising' : world} size={190} title={t('sim.wearing', { items: sim.outfit_items.map((i) => i.name).join(', ') })} />
                        <p className="text-sm font-bold">{t('sim.wearing', { items: sim.outfit_items.map((i) => i.name).join(', ') })}</p>
                        {run && !finished && <p className="text-xs" style={{ color: w.colors.textMuted }}>{t('sim.part', { n: scene + 1, total: sim.scenes.length })}</p>}
                    </aside>
                    <section className="space-y-4">
                        {!run && !finished && (
                            <div className="space-y-3 border p-5" style={box}>
                                <h1 className="font-display text-2xl font-extrabold">{sim.title}</h1>
                                <p>{sim.summary}</p>
                                <p className="text-sm" style={{ color: w.colors.textMuted }}>{t('sim.minutes', { n: sim.minutes })}</p>
                                {sim.can_play ? (
                                    <button type="button" onClick={() => void start()} className="rounded-2xl px-5 py-3 font-bold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{sim.finished ? t('sim.tryAgain') : t('sim.start')}</button>
                                ) : <p className="text-sm">{t('sim.watchOnly')}</p>}
                            </div>
                        )}
                        {run && !finished && s && (
                            <div className="space-y-4 border p-5" style={box} aria-live="polite">
                                {s.place && <p className="text-xs font-bold uppercase tracking-wide" style={{ color: w.colors.accentText }}>{s.place}</p>}
                                {s.kind === 'roleplay' && (
                                    <div className="flex items-center gap-3">
                                        <span aria-hidden className="grid h-14 w-14 place-items-center rounded-full text-3xl" style={{ background: w.colors.accentSoft }}>{s.character.icon}</span>
                                        <div><p className="font-display text-xl font-extrabold">{s.character.name}</p><p className="text-sm" style={{ color: w.colors.textMuted }}>{s.character.role}</p></div>
                                    </div>
                                )}
                                {s.kind !== 'roleplay' && <p className="text-lg">{s.text}</p>}
                                {s.kind !== 'roleplay' && s.text && <button type="button" className="text-sm font-bold underline" onClick={() => speak(s.text, locale)}>🔊 {t('sim.listen')}</button>}

                                {s.kind === 'decide' && (
                                    <div className="space-y-2">
                                        {s.options.map((o, i) => {
                                            const picked = run.choices[String(scene)] === i;
                                            return (
                                                <button key={i} type="button" onClick={() => void choose(i)} className="block w-full rounded-2xl border-2 p-3 text-left font-semibold"
                                                    style={{ borderColor: picked ? w.colors.primary : w.colors.border, background: picked ? w.colors.accentSoft : w.colors.surface }} aria-pressed={picked}>{o}</button>
                                            );
                                        })}
                                        {feedback[scene] && (
                                            <div className="rounded-2xl p-3" style={{ background: w.colors.backgroundAlt }}>
                                                {feedback[scene].best && <p className="text-sm font-bold" style={{ color: w.colors.accentText }}>★ {t('sim.best')}</p>}
                                                <p>{feedback[scene].feedback}</p>
                                                {!feedback[scene].best && <p className="mt-1 text-xs" style={{ color: w.colors.textMuted }}>{t('sim.changeMind')}</p>}
                                            </div>
                                        )}
                                    </div>
                                )}

                                {s.kind === 'roleplay' && (
                                    <div className="space-y-3">
                                        <Bubble who="character" text={s.opening} colors={w.colors} onListen={() => speak(s.opening, locale)} listen={t('sim.listen')} />
                                        {(turns[scene] ?? []).map((x, i) => <Bubble key={i} who={x.who} text={x.text} colors={w.colors} onListen={x.who === 'character' ? () => speak(x.text, locale) : undefined} listen={t('sim.listen')} />)}
                                        {(turns[scene] ?? []).some((x) => x.helplines) && <p className="text-sm font-bold">{t('sim.helplines')}</p>}
                                        {!talkDone[scene] ? (
                                            <div className="space-y-2">
                                                <p className="text-sm font-bold">{t('sim.yourTurn')}{left[scene] !== undefined ? ` · ${t('sim.turnsLeft', { n: left[scene] })}` : ''}</p>
                                                <div className="flex flex-wrap gap-2">
                                                    {sim.voice && <button type="button" onClick={listen} className="rounded-2xl px-4 py-3 font-bold" style={{ background: listening ? w.colors.primary : w.colors.accentSoft, color: listening ? w.colors.onPrimary : w.colors.text }}
                                                        aria-label={listening ? t('sim.listening') : t('sim.speak')}>🎤 {listening ? t('sim.listening') : t('sim.speak')}</button>}
                                                    <input value={text} onChange={(e) => setText(e.target.value)} maxLength={500} placeholder={t('sim.type')} aria-label={t('sim.type')}
                                                        onKeyDown={(e) => { if (e.key === 'Enter') void say('text'); }} className="min-w-0 flex-1 rounded-2xl border px-4 py-3" style={{ borderColor: w.colors.border }} />
                                                    <button type="button" disabled={busy || !text.trim()} onClick={() => void say('text')} className="rounded-2xl px-4 py-3 font-bold disabled:opacity-50" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{t('sim.send')}</button>
                                                </div>
                                            </div>
                                        ) : <p className="text-sm font-bold" style={{ color: w.colors.accentText }}>{t('sim.talkDone')}</p>}
                                    </div>
                                )}

                                {s.kind === 'reflect' && (
                                    <div className="space-y-2">
                                        <label className="block text-sm font-bold" htmlFor="reflect">{t('sim.reflect')}</label>
                                        <textarea id="reflect" value={reflection} onChange={(e) => setReflection(e.target.value)} maxLength={1000} rows={4} className="w-full rounded-2xl border p-3" style={{ borderColor: w.colors.border }} />
                                        <button type="button" disabled={busy} onClick={() => void finish()} className="rounded-2xl px-5 py-3 font-bold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{t('sim.finish')}</button>
                                    </div>
                                )}
                                {error && <p role="alert" className="text-sm font-bold" style={{ color: w.colors.accentText }}>{error}</p>}
                                <div className="flex justify-between">
                                    <button type="button" disabled={scene === 0} onClick={() => go(scene - 1)} className="font-bold underline disabled:opacity-40">←</button>
                                    {s.kind !== 'reflect' && <button type="button" disabled={!canNext} onClick={() => go(scene + 1)} className="rounded-2xl px-5 py-2 font-bold disabled:opacity-40" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{t('sim.next')} →</button>}
                                </div>
                            </div>
                        )}
                        {finished && (
                            <div className="space-y-3 border p-6 text-center" style={box} role="status">
                                <p className="text-5xl" aria-hidden>🎉</p>
                                <h2 className="font-display text-2xl font-extrabold">{t('sim.finished')}</h2>
                                <p>{finished.earned.length > 0 ? t('sim.earned', { items: finished.earned.map((i) => i.name).join(', ') }) : t('sim.earnedAlready')}</p>
                                <Link href={sim.career ? `/learn/careers/${sim.career}` : '/learn/careers'} className="inline-block rounded-2xl px-5 py-3 font-bold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{t('sim.back')}</Link>
                            </div>
                        )}
                    </section>
                </div>
            )}
        </LearnLayout>
    );
}

function Bubble({ who, text, colors, onListen, listen }: { who: 'learner' | 'character'; text: string; colors: (typeof worlds)['future']['colors']; onListen?: () => void; listen: string }) {
    const mine = who === 'learner';
    return (
        <div className={`flex ${mine ? 'justify-end' : 'justify-start'}`}>
            <div className="max-w-[85%] rounded-2xl px-4 py-2" style={{ background: mine ? colors.accentSoft : colors.backgroundAlt }}>
                <p>{text}</p>
                {onListen && <button type="button" onClick={onListen} className="mt-1 text-xs font-bold underline">🔊 {listen}</button>}
            </div>
        </div>
    );
}
