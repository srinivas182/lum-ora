import { router } from '@inertiajs/react';
import { worlds } from '@lumora/tokens';
import { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';
import { AvatarBuilder } from '../../components/avatar';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { Alert, Steps } from '../../components/ui';
import { api, ApiError, messageOf, type OnboardingState, type OnboardingStep, type PlacementAnswerReply, type PlacementQuestion, type PlacementSessionView } from '../../lib/api';
import { speak, stopSpeaking } from '../../lib/speech';

const TITLES: Record<OnboardingStep | 'finish', { child: string; parent: string; little?: string }> = {
    grade: { child: 'Which grade are you in?', parent: 'Which grade is your child in?', little: 'Which class are you in?' },
    languages: { child: 'Which languages do you speak?', parent: 'Which language do you speak at home?', little: 'What do you speak at home?' },
    subjects: { child: 'Choose your subjects', parent: 'Choose the subjects' },
    avatar: { child: 'Make your avatar', parent: 'Make an avatar together', little: 'Make your builder!' },
    goals: { child: 'What would you like to do?', parent: 'What would you like to work on?', little: 'What do you love?' },
    placement: { child: 'A few quick questions', parent: 'A few quick questions', little: 'Let’s play a little game' },
    finish: { child: 'Great, we know where to start.', parent: 'All set.', little: 'Yay! You’re ready!' },
};

const GOAL_ICON: Record<string, string> = {
    stories: '📚', counting: '🔢', shapes: '🔺', animals: '🦒', drawing: '🖍️', music: '🎵',
    talk_more: '🗣️', count: '🔢', colours_shapes: '🎨', listening: '👂', fine_motor: '🧱',
    maths_better: '➗', reading: '📖', science: '🔬', homework: '✏️', tests: '📝', curious: '💡',
    marks: '📈', exams: '🎓', study_habits: '🗓️', catch_up: '🧩', university: '🏛️', career: '🧭',
};

/**
 * First-time onboarding on the website (Sprint 3C), the same steps and
 * design as the app: one question per screen, a progress bar, back at any
 * step, resumable. Ages 1–3 are answered by a parent; Little Builders get
 * big picture choices read aloud.
 */
export default function Onboarding({ learner }: LearnPageProps) {
    const base = `/api/v1/learners/${learner.uuid}/onboarding`;
    const [state, setState] = useState<OnboardingState | null>(null);
    const [step, setStep] = useState<OnboardingStep | 'finish' | null>(null);
    const [error, setError] = useState<string>();
    const [busy, setBusy] = useState(false);
    const world = learner.world.key;
    const w = worlds[world];
    const little = world === 'little';

    const load = useCallback(async () => {
        const { data } = await api<{ data: OnboardingState }>('GET', base);
        setState(data);
        return data;
    }, [base]);

    useEffect(() => {
        load().then((s) => setStep(s.steps.find((x) => !s.done.includes(x)) ?? 'finish')).catch((e) => setError(messageOf(e)));
    }, [load]);

    const parentMode = state?.mode === 'parent';
    const title = step ? TITLES[step][parentMode ? 'parent' : little && TITLES[step].little ? 'little' : 'child'] ?? TITLES[step].child : '';
    useEffect(() => {
        if (little && title) speak(title, learner.home_language ?? 'en');
        return () => stopSpeaking();
    }, [little, title, learner.home_language]);

    if (!state || !step) {
        return <LearnLayout title="Welcome" active="onboarding" bare>{error ? <Alert tone="error">{error}</Alert> : <p>Loading…</p>}</LearnLayout>;
    }

    const steps = state.steps;
    const index = step === 'finish' ? steps.length : steps.indexOf(step);
    const next = (s: OnboardingState) => setStep(s.steps[s.steps.indexOf(step as OnboardingStep) + 1] ?? 'finish');

    async function save(which: OnboardingStep, body: Record<string, unknown>): Promise<OnboardingState | null> {
        setBusy(true);
        setError(undefined);
        try {
            const { data } = await api<{ data: OnboardingState }>('PUT', `${base}/${which}`, body);
            setState(data);
            next(data);
            return data;
        } catch (e) {
            setError(messageOf(e));
            throw e;
        } finally {
            setBusy(false);
        }
    }

    async function finish() {
        setBusy(true);
        try {
            await api('POST', `${base}/finish`);
            router.visit('/learn/home');
        } catch (e) {
            setError(messageOf(e));
            setBusy(false);
        }
    }

    return (
        <LearnLayout title="Welcome" active="onboarding" bare>
            <WorldContext.Provider value={w}>
            <div className="mx-auto max-w-3xl">
                <div className="mb-5 flex items-center gap-3">
                    {index > 0 && step !== 'finish' && (
                        <button type="button" onClick={() => { setError(undefined); setStep(steps[index - 1]!); }} className="rounded-2xl border px-4 py-2 font-bold" style={{ borderColor: w.colors.border, background: w.colors.surface }} aria-label="Back">←</button>
                    )}
                    <div className="flex-1"><Steps current={Math.min(index + 1, steps.length)} total={steps.length} label={`Step ${Math.min(index + 1, steps.length)} of ${steps.length}`} /></div>
                </div>
                {parentMode && <p className="mb-2 text-sm font-bold" style={{ color: w.colors.accentText }}>For grown-ups · {learner.first_name} is {state.age}</p>}
                <h1 className={`font-display font-extrabold ${little ? 'text-4xl' : 'text-3xl'}`}>{title}</h1>
                {error && <div className="mt-4"><Alert tone="error">{error}</Alert></div>}

                <div className="mt-6">
                    {step === 'grade' && <GradeStep state={state} little={little} busy={busy} onSave={(code, confirm) => save('grade', { grade_code: code, confirm })} />}
                    {step === 'languages' && <LanguagesStep state={state} little={little} busy={busy} onSave={(home, additional) => save('languages', { home, additional })} />}
                    {step === 'subjects' && <SubjectsStep state={state} busy={busy} onSave={(maths, electives) => save('subjects', { maths, electives })} />}
                    {step === 'avatar' && (
                        <div>
                            <AvatarBuilder learnerUuid={learner.uuid} name={learner.first_name} onSaved={() => void save('avatar', {})} />
                            <SkipButton onClick={() => void save('avatar', {})} />
                        </div>
                    )}
                    {step === 'goals' && <GoalsStep state={state} little={little} busy={busy} onSave={(goals, aim) => save('goals', { goals, aim })} />}
                    {step === 'placement' && <PlacementStep learnerUuid={learner.uuid} language={learner.home_language ?? 'en'} state={state} little={little} reload={load} onDone={(deferred) => save('placement', { deferred })} />}
                    {step === 'finish' && (
                        <div className="rounded-3xl border p-8 text-center" style={{ borderColor: w.colors.border, background: w.colors.surface }}>
                            <p className="text-6xl" aria-hidden>🎉</p>
                            <p className="mt-4 text-lg" style={{ color: w.colors.textMuted }}>{parentMode ? 'Hand the device to your child when you’re ready.' : 'Your plan is ready on your home page.'}</p>
                            <PrimaryButton label={little ? 'Let’s go!' : 'Go to my home'} busy={busy} onClick={finish} />
                        </div>
                    )}
                </div>
            </div>
            </WorldContext.Provider>
        </LearnLayout>
    );
}

const WorldContext = createContext(worlds.rising);
const useWorld = () => useContext(WorldContext);

function PrimaryButton({ label, onClick, busy, disabled }: { label: string; onClick: () => void; busy?: boolean; disabled?: boolean }) {
    const w = useWorld();
    return (
        <button type="button" onClick={onClick} disabled={busy || disabled} className="mt-6 w-full rounded-2xl px-6 py-4 font-display text-lg font-extrabold shadow-sm transition disabled:opacity-50 sm:w-auto"
            style={{ background: w.colors.primary, color: w.colors.onPrimary, minHeight: w.touchTarget, borderRadius: w.radius.lg }}>
            {busy ? 'Saving…' : label}
        </button>
    );
}

function SkipButton({ onClick, label = 'Skip for now' }: { onClick: () => void; label?: string }) {
    const w = useWorld();
    return <button type="button" onClick={onClick} className="mt-4 block font-bold underline" style={{ color: w.colors.textMuted }}>{label}</button>;
}

function Choice({ selected, onClick, children, big = false, label }: { selected: boolean; onClick: () => void; children: React.ReactNode; big?: boolean; label?: string }) {
    const w = useWorld();
    return (
        <button type="button" role="radio" aria-checked={selected} aria-label={label} onClick={onClick}
            className={`flex items-center justify-center gap-2 border-2 text-center font-bold transition ${big ? 'min-h-28 flex-col p-4 text-xl' : 'min-h-14 px-4 py-3'}`}
            style={{ borderColor: selected ? w.colors.text : w.colors.border, background: selected ? w.colors.accentSoft : w.colors.surface, borderRadius: w.radius.md }}>
            {children}
        </button>
    );
}

function GradeStep({ state, little, busy, onSave }: { state: OnboardingState; little: boolean; busy: boolean; onSave: (code: string, confirm?: boolean) => Promise<unknown> }) {
    const early = state.mode === 'parent';
    const options = state.grades.filter((g) => (early ? g.code.startsWith('EY') : !g.code.startsWith('EY')));
    const [showAll, setShowAll] = useState(false);
    const shown = little && !early && !showAll ? options.filter((g) => ['R', '1', '2', '3'].includes(g.code)) : options;
    const [code, setCode] = useState(state.grade?.code ?? (early ? state.typical_grade?.code : undefined) ?? '');
    const [confirmNeeded, setConfirmNeeded] = useState<string | null>(null);

    async function submit(confirm = false) {
        try {
            await onSave(code, confirm);
        } catch (e) {
            if (e instanceof ApiError && state.by_parent && e.status === 422) setConfirmNeeded(e.errors.grade_code?.[0] ?? null);
        }
    }

    if (early) {
        return (
            <div>
                <p className="text-lg">{'Children under Grade R play and explore in Lumora: stories, sounds, counting and shapes, with you nearby.'}</p>
                <div className="mt-4 grid grid-cols-2 gap-3 sm:grid-cols-4" role="radiogroup" aria-label="Age group">
                    {shown.map((g) => <Choice key={g.code} selected={code === g.code} onClick={() => setCode(g.code)}>{g.name}</Choice>)}
                </div>
                <PrimaryButton label="Not at school yet · Continue" busy={busy} disabled={!code} onClick={() => void submit()} />
            </div>
        );
    }

    return (
        <div>
            <div className={`grid gap-3 ${little && !showAll ? 'grid-cols-2' : 'grid-cols-3 sm:grid-cols-5'}`} role="radiogroup" aria-label="Grade">
                {shown.map((g) => (
                    <Choice key={g.code} big={little && !showAll} selected={code === g.code} onClick={() => { setCode(g.code); setConfirmNeeded(null); if (little) speak(g.name); }} label={g.name}>
                        {little && !showAll && <span className="text-4xl" aria-hidden>{({ R: '🧸', '1': '✏️', '2': '📒', '3': '🎒' } as Record<string, string>)[g.code]}</span>}
                        {g.name}
                    </Choice>
                ))}
            </div>
            {little && !showAll && <SkipButton label="See every grade" onClick={() => setShowAll(true)} />}
            {confirmNeeded ? (
                <div className="mt-6"><Alert tone="warning">{confirmNeeded}</Alert>
                    <PrimaryButton label="Yes, that’s right" busy={busy} onClick={() => void submit(true)} />
                </div>
            ) : (
                <PrimaryButton label="Next" busy={busy} disabled={!code} onClick={() => void submit()} />
            )}
        </div>
    );
}

function LanguagesStep({ state, little, busy, onSave }: { state: OnboardingState; little: boolean; busy: boolean; onSave: (home: string, additional: string | null) => Promise<unknown> }) {
    const [home, setHome] = useState(state.languages.home ?? '');
    const [additional, setAdditional] = useState(state.languages.additional ?? '');
    const all = state.languages.all;
    const fal = all.filter((l) => l.code !== 'sasl' && l.code !== home);

    return (
        <div className="space-y-6">
            <fieldset>
                <legend className="mb-3 font-bold">{state.languages.school_subjects ? 'Home Language' : 'Home language'}</legend>
                <div className={`grid gap-3 ${little ? 'grid-cols-2 sm:grid-cols-3' : 'grid-cols-2 sm:grid-cols-4'}`} role="radiogroup" aria-label="Home language">
                    {all.map((l) => <Choice key={l.code} selected={home === l.code} onClick={() => { setHome(l.code); if (little) speak(l.name, l.code); }}>{l.name}</Choice>)}
                </div>
            </fieldset>
            {state.languages.needs_additional && (
                <fieldset>
                    <legend className="mb-1 font-bold">First Additional Language</legend>
                    <p className="mb-3 text-sm opacity-75">The second language you learn at school.</p>
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4" role="radiogroup" aria-label="First Additional Language">
                        {fal.map((l) => <Choice key={l.code} selected={additional === l.code} onClick={() => setAdditional(l.code)}>{l.name}</Choice>)}
                    </div>
                </fieldset>
            )}
            <PrimaryButton label="Next" busy={busy} disabled={!home || (state.languages.needs_additional && !additional)} onClick={() => void onSave(home, state.languages.needs_additional ? additional : null).catch(() => undefined)} />
        </div>
    );
}

function SubjectsStep({ state, busy, onSave }: { state: OnboardingState; busy: boolean; onSave: (maths: string, electives: string[]) => Promise<unknown> }) {
    const chosen = state.subjects.chosen;
    const [maths, setMaths] = useState(state.subjects.maths.find((m) => chosen.includes(m.code))?.code ?? '');
    const [electives, setElectives] = useState<string[]>(state.subjects.electives.filter((e) => chosen.includes(e.code)).map((e) => e.code));
    const [open, setOpen] = useState<string | null>(null);
    const need = state.subjects.electives_count;
    const toggle = (c: string) => setElectives((list) => (list.includes(c) ? list.filter((x) => x !== c) : list.length < need ? [...list, c] : list));
    const w = useWorld();

    return (
        <div className="space-y-6">
            <p>With your two languages and Life Orientation, that makes seven subjects. {state.by_parent ? '' : 'After this, a parent needs to approve any change.'}</p>
            <fieldset>
                <legend className="mb-3 font-bold">Mathematics</legend>
                <div className="grid gap-3 sm:grid-cols-3" role="radiogroup" aria-label="Mathematics">
                    {state.subjects.maths.map((m) => (
                        <Choice key={m.code} selected={maths === m.code} onClick={() => setMaths(m.code)}>
                            <span className="flex flex-col text-left"><span>{m.name}</span>{m.about && <span className="mt-1 text-xs font-normal opacity-75">{m.about}</span>}</span>
                        </Choice>
                    ))}
                </div>
            </fieldset>
            <fieldset>
                <legend className="mb-3 font-bold">Electives · {electives.length} of {need}</legend>
                <ul className="grid gap-2 sm:grid-cols-2">
                    {state.subjects.electives.map((e) => {
                        const on = electives.includes(e.code);
                        return (
                            <li key={e.code} className="border-2 p-3" style={{ borderColor: on ? w.colors.text : w.colors.border, background: on ? w.colors.accentSoft : w.colors.surface, borderRadius: w.radius.md }}>
                                <label className="flex cursor-pointer items-center gap-3 font-bold">
                                    <input type="checkbox" className="size-5" checked={on} disabled={!on && electives.length >= need} onChange={() => toggle(e.code)} />
                                    <span className="flex-1">{e.name}</span>
                                    {e.about && <button type="button" className="text-xs underline" onClick={(ev) => { ev.preventDefault(); setOpen(open === e.code ? null : e.code); }} aria-expanded={open === e.code}>What is this?</button>}
                                </label>
                                {open === e.code && <p className="mt-2 text-sm">{e.about}</p>}
                            </li>
                        );
                    })}
                </ul>
            </fieldset>
            <PrimaryButton label="Next" busy={busy} disabled={!maths || electives.length !== need} onClick={() => void onSave(maths, electives).catch(() => undefined)} />
        </div>
    );
}

function GoalsStep({ state, little, busy, onSave }: { state: OnboardingState; little: boolean; busy: boolean; onSave: (goals: string[], aim: string | null) => Promise<unknown> }) {
    const [goals, setGoals] = useState<string[]>(state.goals.chosen);
    const [aim, setAim] = useState(state.goals.aim ?? '');
    const toggle = (k: string) => setGoals((g) => (g.includes(k) ? g.filter((x) => x !== k) : g.length < state.goals.max ? [...g, k] : g));
    const w = useWorld();

    return (
        <div>
            <p className="mb-4 opacity-80">Pick up to {state.goals.max}.</p>
            <div className={`grid gap-3 ${little ? 'grid-cols-2 sm:grid-cols-3' : 'sm:grid-cols-3'}`} role="group" aria-label="Goals">
                {state.goals.options.map((o) => (
                    <button key={o.key} type="button" aria-pressed={goals.includes(o.key)} onClick={() => { toggle(o.key); if (little) speak(o.label); }}
                        className={`flex items-center gap-3 border-2 font-bold ${little ? 'min-h-28 flex-col justify-center text-xl' : 'min-h-14 px-4 py-3'}`}
                        style={{ borderColor: goals.includes(o.key) ? w.colors.text : w.colors.border, background: goals.includes(o.key) ? w.colors.accentSoft : w.colors.surface, borderRadius: w.radius.md }}>
                        <span className={little ? 'text-4xl' : 'text-2xl'} aria-hidden>{GOAL_ICON[o.key] ?? '⭐'}</span>{o.label}
                    </button>
                ))}
            </div>
            {state.goals.set === 'future' && (
                <label className="mt-6 block font-bold">What I’m aiming for after school <span className="font-normal opacity-70">(optional)</span>
                    <input value={aim} maxLength={200} onChange={(e) => setAim(e.target.value)} placeholder="e.g. Study engineering at UCT" className="mt-2 block w-full rounded-xl border-2 px-4 py-3 font-normal" style={{ borderColor: w.colors.border, background: w.colors.surface }} />
                </label>
            )}
            <PrimaryButton label="Next" busy={busy} onClick={() => void onSave(goals, aim || null).catch(() => undefined)} />
        </div>
    );
}

function PlacementStep({ learnerUuid, language, state, little, reload, onDone }: { learnerUuid: string; language: string; state: OnboardingState; little: boolean; reload: () => Promise<OnboardingState>; onDone: (deferred: boolean) => Promise<unknown> }) {
    const [running, setRunning] = useState<PlacementSessionView | null>(null);
    const [error, setError] = useState<string>();
    const w = useWorld();
    const ready = state.placement.filter((p) => p.status !== 'unavailable');
    const left = ready.filter((p) => p.status !== 'done');

    async function start(code: string) {
        setError(undefined);
        try {
            const { data } = await api<{ data: PlacementSessionView }>('POST', `/api/v1/learners/${learnerUuid}/placements`, { subject: code });
            setRunning(data);
        } catch (e) {
            setError(messageOf(e));
        }
    }

    if (running) {
        return <PlacementRunner learnerUuid={learnerUuid} language={language} session={running} little={little} onFinished={async () => { setRunning(null); await reload(); }} />;
    }

    return (
        <div>
            <p className="mb-4 text-lg">{little ? 'Show us what you know. There are no wrong answers!' : 'Short questions so we know where to start. No marks, no score: just where to begin. About 5 minutes each.'}</p>
            {error && <Alert tone="error">{error}</Alert>}
            {ready.length === 0 ? (
                <Alert tone="info">The questions for your subjects are still being written. We’ll ask you later.</Alert>
            ) : (
                <ul className="grid gap-3 sm:grid-cols-2">
                    {ready.map((p) => (
                        <li key={p.code} className="flex items-center justify-between gap-3 border-2 p-4" style={{ borderColor: w.colors.border, background: w.colors.surface, borderRadius: w.radius.md }}>
                            <span className="font-bold">{p.name}</span>
                            {p.status === 'done' ? <span className="font-bold" style={{ color: w.colors.accentText }}>✓ Done</span> : (
                                <button type="button" onClick={() => void start(p.code)} className="rounded-xl px-4 py-2 font-bold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{p.status === 'in_progress' ? 'Carry on' : 'Start'}</button>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            <PrimaryButton label={left.length === 0 ? 'Next' : 'Do the rest later'} onClick={() => void onDone(left.length > 0).catch(() => undefined)} />
        </div>
    );
}

function PlacementRunner({ learnerUuid, language, session, little, onFinished }: { learnerUuid: string; language: string; session: PlacementSessionView; little: boolean; onFinished: () => Promise<void> }) {
    const [q, setQ] = useState<PlacementQuestion | null>(session.question);
    const [value, setValue] = useState('');
    const [thanks, setThanks] = useState(false);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string>();
    const shownAt = useRef(Date.now());
    const w = useWorld();
    const url = `/api/v1/learners/${learnerUuid}/placements/${session.uuid}`;

    useEffect(() => {
        shownAt.current = Date.now();
        setValue('');
        if (q && little) speak(q.read_aloud, language);
    }, [q, little, language]);

    const dots = useMemo(() => (q ? Array.from({ length: q.progress.max }, (_, i) => i < q.progress.answered) : []), [q]);

    async function answer(given: string) {
        if (!q || busy) return;
        setBusy(true);
        setError(undefined);
        try {
            const { data } = await api<{ data: PlacementAnswerReply }>('POST', `${url}/answers`, { item: q.uuid, answer: given, ms: Date.now() - shownAt.current });
            setThanks(true);
            if (little) speak(data.message, language);
            window.setTimeout(() => {
                setThanks(false);
                if (data.done) void onFinished();
                else setQ(data.question);
            }, 700);
        } catch (e) {
            setError(messageOf(e));
        } finally {
            setBusy(false);
        }
    }

    async function stop() {
        await api('POST', `${url}/finish`).catch(() => undefined);
        await onFinished();
    }

    if (!q) {
        return <div><p className="text-xl font-bold">Great, we know where to start.</p><PrimaryButton label="Next" onClick={() => void onFinished()} /></div>;
    }

    return (
        <div className="border-2 p-6" style={{ borderColor: w.colors.border, background: w.colors.surface, borderRadius: w.radius.lg }} aria-live="polite">
            <div className="mb-4 flex items-center justify-between gap-3">
                <span className="font-bold opacity-70">{session.subject.name}</span>
                <div className="flex gap-1.5" aria-label={`Question ${q.progress.answered + 1}`}>
                    {dots.map((done, i) => <span key={i} className="size-2.5 rounded-full" style={{ background: done ? w.colors.primary : w.colors.border }} />)}
                </div>
            </div>
            {thanks ? (
                <p className="py-10 text-center font-display text-3xl font-extrabold">Thanks!</p>
            ) : (
                <>
                    <p className={`font-display font-extrabold ${little ? 'text-3xl' : 'text-2xl'}`}>{q.stem}</p>
                    {little && <button type="button" onClick={() => speak(q.read_aloud, language)} className="mt-2 font-bold underline">🔊 Hear it again</button>}
                    {error && <div className="mt-3"><Alert tone="error">{error}</Alert></div>}
                    {q.interaction === 'multiple_choice' ? (
                        <div className={`mt-6 grid gap-3 ${little ? 'grid-cols-2' : 'sm:grid-cols-2'}`}>
                            {q.options.map((o) => (
                                <button key={o.id} type="button" disabled={busy} onClick={() => void answer(o.id)} className={`border-2 px-4 font-bold ${little ? 'min-h-24 text-2xl' : 'min-h-14 text-lg'}`}
                                    style={{ borderColor: w.colors.border, background: w.colors.background, borderRadius: w.radius.md }}>{o.text}</button>
                            ))}
                        </div>
                    ) : (
                        <form className="mt-6 flex flex-wrap gap-3" onSubmit={(e) => { e.preventDefault(); if (value.trim()) void answer(value.trim()); }}>
                            <label className="sr-only" htmlFor="placement-answer">Your answer</label>
                            <input id="placement-answer" autoFocus inputMode="decimal" value={value} onChange={(e) => setValue(e.target.value)} className="min-h-14 flex-1 rounded-xl border-2 px-4 text-2xl font-bold" style={{ borderColor: w.colors.border, background: w.colors.background }} />
                            <button type="submit" disabled={busy || !value.trim()} className="min-h-14 rounded-xl px-6 font-bold disabled:opacity-50" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>Done</button>
                        </form>
                    )}
                    <button type="button" onClick={() => void answer('')} className="mt-4 font-bold underline opacity-75">I’m not sure</button>
                </>
            )}
            <button type="button" onClick={() => void stop()} className="mt-6 block text-sm font-bold underline opacity-70">That’s enough for now</button>
        </div>
    );
}
