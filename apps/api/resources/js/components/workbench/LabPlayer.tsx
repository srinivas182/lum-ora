import { router } from '@inertiajs/react';
import { addTrial, LAB_MODELS, labStepDone, runLab, type LabDesign, type LabScene } from '@lumora/core';
import { worlds, type WorldKey } from '@lumora/tokens';
import { useEffect, useRef, useState } from 'react';
import { api, type ChallengeTestReply, type ChallengeView, type WorkbenchResult } from '../../lib/api';
import { useT } from '../../lib/i18n';
import { celebrate } from '../Celebration';
import { LabPicture } from './LabPicture';

/**
 * Virtual lab player (Sprint 10A, spec §4.1), the same as the app: sliders,
 * Run adds a trial to the results table (outputs from the shared model), a
 * simple chart, the question, and "Check my experiment" on the server.
 */
export function LabPlayer({ c, learnerUuid, world }: { c: ChallengeView; learnerUuid: string; world: WorldKey }) {
    const t = useT();
    const w = worlds[world];
    const scene = c.scene as unknown as LabScene;
    const [design, setDesign] = useState<LabDesign>(() => (c.attempt?.design ?? c.start) as LabDesign);
    const [inputs, setInputs] = useState<Record<string, number>>(() => Object.fromEntries(scene.variables.map((v) => [v.key, v.start])));
    const [result, setResult] = useState<WorkbenchResult | null>(c.attempt?.result ?? null);
    const [reply, setReply] = useState<ChallengeTestReply | null>(null);
    const [busy, setBusy] = useState(false);
    const [hints, setHints] = useState<Set<number>>(new Set());
    const [attempt, setAttempt] = useState<string | null>(c.attempt?.uuid ?? null);
    const starting = useRef<Promise<string | null> | null>(null);
    const timer = useRef<number | null>(null);
    const outputs = LAB_MODELS[scene.model].outputs;
    const question = c.tests.find((x) => x.key === 'answer') as { question: string; options: string[] } | undefined;
    const box = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };

    const ensure = async (): Promise<string | null> => {
        if (attempt || !c.can_build) return attempt;
        starting.current ??= api<{ data: { uuid: string } }>('POST', `/api/v1/learners/${learnerUuid}/challenges/${c.uuid}/attempts`).then((r) => { setAttempt(r.data.uuid); return r.data.uuid; });
        return starting.current;
    };
    const update = (next: LabDesign) => {
        setDesign(next);
        setResult(null);
        if (timer.current) window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => { void ensure().then((id) => (id ? api('PUT', `/api/v1/learners/${learnerUuid}/challenge-attempts/${id}`, { design: next }) : null)).catch(() => undefined); }, 600);
    };
    useEffect(() => () => { if (timer.current) window.clearTimeout(timer.current); }, []);

    const check = async () => {
        setBusy(true);
        try {
            const id = await ensure();
            if (!id) return;
            const r = await api<{ data: ChallengeTestReply }>('POST', `/api/v1/learners/${learnerUuid}/challenge-attempts/${id}/test`, { design });
            celebrate(r.data.celebrate);
            setResult(r.data.result);
            setReply(r.data);
        } finally {
            setBusy(false);
        }
    };

    const current = runLab(scene.model, inputs);
    const label = (k: string) => t(`workbench.lab.var.${k}` as 'workbench.lab.var.length');
    const outLabel = (k: string) => t(`workbench.lab.out.${k}` as 'workbench.lab.out.period');
    const show = (k: string, v: number | undefined) => (k === 'floats' ? (v === 1 ? t('workbench.lab.yes') : t('workbench.lab.no')) : String(v ?? '—'));
    const main = outputs[0]!;
    const max = Math.max(1, ...design.trials.map((tr) => runLab(scene.model, tr.inputs)[main.key] ?? 0));

    return (
        <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
            <div className="space-y-3">
                <section className="space-y-3 border p-4" style={box}>
                    <LabPicture model={scene.model} inputs={inputs} outputs={current} />
                    <p className="text-center font-display text-2xl font-extrabold" aria-live="polite">{outLabel(main.key)}: {show(main.key, current[main.key])} {main.unit}</p>
                    {scene.variables.map((v) => (
                        <label key={v.key} className="block">
                            <span className="flex justify-between text-sm font-bold"><span>{label(v.key)}</span><span>{inputs[v.key]} {v.unit}</span></span>
                            <input type="range" className="w-full" min={v.min} max={v.max} step={v.step} value={inputs[v.key]} disabled={!c.can_build}
                                onChange={(e) => setInputs({ ...inputs, [v.key]: Number(e.target.value) })} aria-valuetext={`${inputs[v.key]} ${v.unit}`} style={{ minHeight: w.touchTarget }} />
                        </label>
                    ))}
                    {c.can_build && <button type="button" onClick={() => update(addTrial(scene, design, inputs))} className="w-full px-4 py-3 font-display text-lg font-extrabold"
                        style={{ background: w.colors.primary, color: w.colors.onPrimary, borderRadius: w.radius.md, minHeight: w.touchTarget }}>▶ {t('workbench.lab.run')}</button>}
                </section>
                <section className="space-y-2 border p-4" style={box} aria-label={t('workbench.lab.results')}>
                    <h2 className="font-display text-xl font-extrabold">{t('workbench.lab.results')}</h2>
                    {design.trials.length === 0 ? <p className="text-sm">{t('workbench.lab.noresults')}</p> : (
                        <>
                            <table className="w-full text-sm">
                                <thead><tr className="text-left">{scene.variables.map((v) => <th key={v.key} className="py-1">{label(v.key)}</th>)}{outputs.map((o) => <th key={o.key}>{outLabel(o.key)}</th>)}{c.can_build && <th />}</tr></thead>
                                <tbody>{design.trials.map((tr, i) => {
                                    const out = runLab(scene.model, tr.inputs);
                                    return (
                                        <tr key={i} className="border-t" style={{ borderColor: w.colors.border }}>
                                            {scene.variables.map((v) => <td key={v.key} className="py-1">{tr.inputs[v.key]} {v.unit}</td>)}
                                            {outputs.map((o) => <td key={o.key} className="font-bold">{show(o.key, out[o.key])} {o.key === 'floats' ? '' : o.unit}</td>)}
                                            {c.can_build && <td className="text-right"><button type="button" className="underline" aria-label={`${t('workbench.remove')} ${i + 1}`} onClick={() => update({ ...design, trials: design.trials.filter((_, k) => k !== i) })}>✕</button></td>}
                                        </tr>
                                    );
                                })}</tbody>
                            </table>
                            <svg viewBox={`0 0 ${design.trials.length * 40} 100`} className="h-28 w-full" role="img" aria-label={outLabel(main.key)}>
                                {design.trials.map((tr, i) => {
                                    const h = ((runLab(scene.model, tr.inputs)[main.key] ?? 0) / max) * 90;
                                    return <rect key={i} x={i * 40 + 8} y={100 - h} width={24} height={h} rx={4} fill={w.colors.accent} />;
                                })}
                            </svg>
                        </>
                    )}
                </section>
            </div>
            <aside className="space-y-3">
                <section className="space-y-2 border p-4" style={box}>
                    <h2 className="font-display text-xl font-extrabold">{t('workbench.steps')}</h2>
                    <ol className="space-y-3">{c.steps.map((s, i) => {
                        const done = labStepDone(scene, design, s.check as { key: string; min?: number } | null);
                        return (
                            <li key={i} className="space-y-1">
                                <p className="flex gap-2 font-semibold"><span aria-hidden>{done ? '✅' : `${i + 1}.`}</span><span>{s.text}</span></p>
                                {s.hint && (hints.has(i) ? <p className="rounded-xl p-2 text-sm" style={{ background: w.colors.accentSoft }}>💡 {s.hint}</p>
                                    : <button type="button" className="text-sm font-bold underline" style={{ color: w.colors.accentText }} onClick={() => { setHints(new Set(hints).add(i)); if (attempt) void api('POST', `/api/v1/learners/${learnerUuid}/challenge-attempts/${attempt}/hint`).catch(() => undefined); }}>{t('workbench.hint')}</button>)}
                            </li>
                        );
                    })}</ol>
                </section>
                {question && (
                    <fieldset className="space-y-2 border p-4" style={box}>
                        <legend className="font-display text-lg font-extrabold">{t('workbench.lab.question')}</legend>
                        <p className="font-semibold">{question.question}</p>
                        {question.options.map((o, i) => (
                            <label key={i} className="flex items-center gap-2 rounded-xl border p-3" style={{ borderColor: design.answer === i ? w.colors.text : w.colors.border, background: design.answer === i ? w.colors.accentSoft : 'transparent', minHeight: w.touchTarget }}>
                                <input type="radio" name="answer" checked={design.answer === i} disabled={!c.can_build} onChange={() => update({ ...design, answer: i })} /> {o}
                            </label>
                        ))}
                    </fieldset>
                )}
                {c.can_build && <button type="button" disabled={busy || design.trials.length === 0} onClick={() => void check()} className="w-full px-4 py-3 font-display text-lg font-extrabold disabled:opacity-50"
                    style={{ background: w.colors.primary, color: w.colors.onPrimary, borderRadius: w.radius.md, minHeight: w.touchTarget + 8 }}>🔬 {t('workbench.lab.check')}</button>}
                {result && !busy && (
                    <section className="space-y-2 border p-4" style={{ ...box, borderColor: result.passed ? '#2E9E5B' : w.colors.border }} aria-live="polite">
                        <p className="font-display text-xl font-extrabold">{result.passed ? `🎉 ${t('workbench.pass.title')}` : t('workbench.notyet')}</p>
                        <ul className="space-y-1 text-sm">{result.checks.map((ch, i) => <li key={i}>{ch.passed ? '✅' : '⚠️'} {t(ch.message as 'workbench.lab.trials', ch.params)}</li>)}</ul>
                        {result.passed && (reply?.next ?? c.next) && <button type="button" onClick={() => router.visit(`/learn/build/${reply?.next ?? c.next}`)} className="w-full px-4 py-3 font-bold" style={{ background: w.colors.primary, color: w.colors.onPrimary, borderRadius: w.radius.md }}>{t('workbench.next')} →</button>}
                    </section>
                )}
            </aside>
        </div>
    );
}
