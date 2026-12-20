import { BREAK_ACTIVITIES, BREAK_SECONDS, breakDue, freshBreakState, interacted, tick, type BreakActivity, type BreakState } from '@lumora/core';
import { worlds, type WorldKey } from '@lumora/tokens';
import { useEffect, useRef, useState } from 'react';
import { useLocale, useT } from '../lib/i18n';
import { speak, stopSpeaking } from '../lib/speech';
import { Lumi } from './ui';

const KEY = 'lumora.break';

function load(learner: string): BreakState {
    try {
        const raw = sessionStorage.getItem(`${KEY}.${learner}`);
        if (raw) return JSON.parse(raw) as BreakState;
    } catch { /* storage may be blocked */ }
    return freshBreakState(Date.now());
}
function store(learner: string, s: BreakState): void {
    try { sessionStorage.setItem(`${KEY}.${learner}`, JSON.stringify(s)); } catch { /* ignore */ }
}

/**
 * Gentle breaks (Sprint 11B, S11-4), the same as the app. Active learning time
 * is counted across pages; when it reaches the child's break time Lumi offers
 * a one-minute movement, breathing or water break. Little Builders need a
 * grown-up to hold the button to skip it; older learners can carry on.
 */
export default function BreakHost({ learnerUuid, world, every, language }: { learnerUuid: string; world: WorldKey; every: number; language: string }) {
    const [due, setDue] = useState(false);
    const state = useRef<BreakState | null>(null);

    useEffect(() => {
        if (every <= 0) return;
        state.current = load(learnerUuid);
        const onInput = () => { if (state.current) state.current = interacted(state.current, Date.now()); };
        const timer = window.setInterval(() => {
            if (!state.current) return;
            state.current = tick(state.current, Date.now(), document.visibilityState === 'visible');
            store(learnerUuid, state.current);
            if (breakDue(state.current, every)) setDue(true);
        }, 15_000);
        window.addEventListener('pointerdown', onInput);
        window.addEventListener('keydown', onInput);
        return () => { window.clearInterval(timer); window.removeEventListener('pointerdown', onInput); window.removeEventListener('keydown', onInput); };
    }, [learnerUuid, every]);

    if (!due) return null;
    const finish = () => {
        state.current = freshBreakState(Date.now());
        store(learnerUuid, state.current);
        stopSpeaking();
        setDue(false);
    };
    return <BreakCard world={world} language={language} onDone={finish} />;
}

export function BreakCard({ world, language, onDone }: { world: WorldKey; language: string; onDone: () => void }) {
    const t = useT();
    const ui = useLocale() === 'zu' ? 'zu' : 'en';
    const lang = language === 'zu' ? 'zu' : 'en';
    const w = worlds[world];
    const [activity, setActivity] = useState<BreakActivity | null>(null);
    const [step, setStep] = useState(0);
    const [finished, setFinished] = useState(false);
    const [hold, setHold] = useState(0);
    const holdTimer = useRef<number | null>(null);

    useEffect(() => { speak(t('break.title'), lang); }, []);
    useEffect(() => {
        if (!activity) return;
        const line = activity.steps[step];
        if (line) speak(line[lang], lang);
        const id = window.setTimeout(() => {
            if (step + 1 < activity.steps.length) setStep(step + 1);
            else { setFinished(true); speak(t('break.done'), lang); }
        }, (BREAK_SECONDS * 1000) / activity.steps.length);
        return () => window.clearTimeout(id);
    }, [activity, step, lang]);

    const startHold = () => {
        const began = Date.now();
        holdTimer.current = window.setInterval(() => {
            const p = Math.min(1, (Date.now() - began) / 2000);
            setHold(p);
            if (p >= 1) { stopHold(); onDone(); }
        }, 50);
    };
    const stopHold = () => { if (holdTimer.current) window.clearInterval(holdTimer.current); holdTimer.current = null; setHold(0); };
    const card = { background: w.colors.surface, borderColor: w.colors.border, color: w.colors.text, borderRadius: w.radius.lg };

    return (
        <div role="dialog" aria-modal="true" aria-labelledby="lm-break-title" className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
            <div className="w-full max-w-md space-y-4 border p-6 text-center shadow-2xl" style={card}>
                <div className="flex justify-center"><Lumi size={110} mood={finished ? 'celebrating' : 'happy'} /></div>
                {finished ? (
                    <>
                        <h2 id="lm-break-title" className="font-display text-3xl font-extrabold">{t('break.done')}</h2>
                        <button type="button" autoFocus onClick={onDone} className="rounded-2xl px-6 py-4 font-display text-xl font-extrabold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{t('break.back')}</button>
                    </>
                ) : activity ? (
                    <>
                        <h2 id="lm-break-title" className="font-display text-2xl font-extrabold"><span aria-hidden>{activity.icon}</span> {activity.title[ui]}</h2>
                        {activity.key === 'breathe' && <div aria-hidden className="mx-auto h-24 w-24 rounded-full motion-safe:animate-[lm-breathe_8s_ease-in-out_infinite]" style={{ background: w.colors.accentSoft }} />}
                        <style>{'@keyframes lm-breathe { 0%, 100% { transform: scale(0.7) } 50% { transform: scale(1.15) } }'}</style>
                        <p className="font-display text-xl font-extrabold" aria-live="polite">{activity.steps[step]?.[ui]}</p>
                        <div className="h-2 overflow-hidden rounded-full" style={{ background: w.colors.border }} aria-hidden><div className="h-2" style={{ width: `${((step + 1) / activity.steps.length) * 100}%`, background: w.colors.primary }} /></div>
                    </>
                ) : (
                    <>
                        <h2 id="lm-break-title" className="font-display text-3xl font-extrabold">{t('break.title')}</h2>
                        <p style={{ color: w.colors.textMuted }}>{t('break.body')}</p>
                        <div className="grid grid-cols-3 gap-3">
                            {BREAK_ACTIVITIES.map((a) => (
                                <button key={a.key} type="button" onClick={() => setActivity(a)} className="flex min-h-28 flex-col items-center justify-center gap-1 rounded-2xl border-2 p-2 font-bold" style={{ borderColor: w.colors.border }}>
                                    <span aria-hidden className="text-4xl">{a.icon}</span><span className="text-sm">{a.title[ui]}</span>
                                </button>
                            ))}
                        </div>
                    </>
                )}
                {!finished && (world === 'little' ? (
                    <button type="button" onPointerDown={startHold} onPointerUp={stopHold} onPointerLeave={stopHold} onKeyDown={(e) => { if (e.key === 'Enter' && !holdTimer.current) startHold(); }} onKeyUp={stopHold}
                        className="relative w-full overflow-hidden rounded-2xl border px-4 py-3 text-sm font-bold" style={{ borderColor: w.colors.border }}>
                        <span aria-hidden className="absolute inset-y-0 left-0" style={{ width: `${hold * 100}%`, background: w.colors.accentSoft }} />
                        <span className="relative">{t('break.grownUp')}</span>
                    </button>
                ) : (
                    <button type="button" onClick={onDone} className="text-sm font-bold underline">{t('break.carryOn')}</button>
                ))}
            </div>
        </div>
    );
}
