import { router } from '@inertiajs/react';
import { runCode, type CodeRun, type CodeScene, type RobotWorld } from '@lumora/core';
import { worlds, type WorldKey } from '@lumora/tokens';
import { useEffect, useRef, useState } from 'react';
import { api, type ChallengeTestReply, type ChallengeView, type WorkbenchResult } from '../../lib/api';
import { useT } from '../../lib/i18n';
import { celebrate } from '../Celebration';

/** Lines the palette adds (ages 8–13 tap instead of typing; everyone can use it). */
const ROBOT_SNIPPETS = ['move()', 'turn_left()', 'turn_right()', 'paint()', 'repeat (4) {\n  \n}', 'while (not wall_ahead()) {\n  \n}', 'if (wall_ahead()) {\n  \n} else {\n  \n}'];
const OUTPUT_SNIPPETS = ['say("Hello")', 'let i = 1', 'i += 1', 'while (i <= 5) {\n  \n}', 'if (i % 2 == 0) {\n  \n} else {\n  \n}', 'function name(x) {\n  return x\n}'];

/**
 * Code lab player (Sprint 19A), the same as the app: an editor with a tap
 * palette, Run (instant, in the browser, with the robot walking its path),
 * and "Check my code" (the server runs the same rules and marks it).
 */
export function CodePlayer({ c, learnerUuid, world }: { c: ChallengeView; learnerUuid: string; world: WorldKey }) {
    const t = useT();
    const w = worlds[world];
    const scene = c.scene as unknown as CodeScene;
    const robotWorlds = scene.kind === 'robot' ? (scene.worlds ?? []) : [];
    const [code, setCode] = useState<string>(() => String((c.attempt?.design as { code?: string } | undefined)?.code ?? (c.start as { code?: string } | null)?.code ?? ''));
    const [runs, setRuns] = useState<CodeRun[] | null>(null);
    const [shown, setShown] = useState(0);
    const [frame, setFrame] = useState<number | null>(null);
    const [result, setResult] = useState<WorkbenchResult | null>(c.attempt?.result ?? null);
    const [reply, setReply] = useState<ChallengeTestReply | null>(null);
    const [busy, setBusy] = useState(false);
    const [hints, setHints] = useState<Set<number>>(new Set());
    const [attempt, setAttempt] = useState<string | null>(c.attempt?.uuid ?? null);
    const starting = useRef<Promise<string | null> | null>(null);
    const timer = useRef<number | null>(null);
    const editor = useRef<HTMLTextAreaElement>(null);
    const box = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };

    const ensure = async (): Promise<string | null> => {
        if (attempt || !c.can_build) return attempt;
        starting.current ??= api<{ data: { uuid: string } }>('POST', `/api/v1/learners/${learnerUuid}/challenges/${c.uuid}/attempts`).then((r) => { setAttempt(r.data.uuid); return r.data.uuid; });
        return starting.current;
    };
    const update = (next: string) => {
        setCode(next);
        setResult(null);
        setRuns(null);
        if (timer.current) window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => { void ensure().then((id) => (id ? api('PUT', `/api/v1/learners/${learnerUuid}/challenge-attempts/${id}`, { design: { code: next } }) : null)).catch(() => undefined); }, 600);
    };
    useEffect(() => () => { if (timer.current) window.clearTimeout(timer.current); }, []);

    // Walk the robot along its path, one square every 250 ms.
    useEffect(() => {
        if (frame === null || !runs) return;
        const path = runs[shown]?.robot?.path ?? [];
        if (frame >= path.length - 1) return;
        const id = window.setTimeout(() => setFrame(frame + 1), 250);
        return () => window.clearTimeout(id);
    }, [frame, runs, shown]);

    const run = () => {
        const r = robotWorlds.length > 0 ? robotWorlds.map((rw) => runCode(code, rw)) : [runCode(code)];
        setRuns(r);
        setShown(0);
        setFrame(0);
    };
    const insert = (snippet: string) => {
        const el = editor.current;
        const at = el ? el.selectionStart : code.length;
        const before = code.slice(0, at);
        const prefix = before === '' || before.endsWith('\n') ? '' : '\n';
        const next = `${before}${prefix}${snippet}\n${code.slice(at)}`;
        update(next);
        requestAnimationFrame(() => { if (el) { el.focus(); const pos = (before + prefix + snippet).length + 1; el.setSelectionRange(pos, pos); } });
    };
    const check = async () => {
        setBusy(true);
        try {
            const id = await ensure();
            if (!id) return;
            const r = await api<{ data: ChallengeTestReply }>('POST', `/api/v1/learners/${learnerUuid}/challenge-attempts/${id}/test`, { design: { code } });
            celebrate(r.data.celebrate);
            setResult(r.data.result);
            setReply(r.data);
            run();
        } finally {
            setBusy(false);
        }
    };

    const current = runs?.[shown];
    const lineCount = Math.max(8, code.split('\n').length);
    return (
        <div className="grid gap-4 lg:grid-cols-[1fr_20rem]">
            <div className="space-y-3">
                <section className="space-y-2 border p-4" style={box}>
                    <div className="flex items-center justify-between gap-2">
                        <h2 className="font-display text-lg font-extrabold">{t('code.editor')}</h2>
                        <span className="text-xs" style={{ color: w.colors.textMuted }}>{t('code.help')}</span>
                    </div>
                    <div className="flex overflow-hidden rounded-xl border font-mono text-sm" style={{ borderColor: w.colors.border }}>
                        <pre aria-hidden className="select-none bg-slate-50 px-2 py-2 text-right text-slate-400">{Array.from({ length: lineCount }, (_, i) => `${i + 1}`).join('\n')}</pre>
                        <textarea ref={editor} value={code} rows={lineCount} spellCheck={false} autoCapitalize="off" autoCorrect="off" readOnly={!c.can_build} aria-label={t('code.editor')}
                            onChange={(e) => update(e.target.value)}
                            onKeyDown={(e) => { if (e.key === 'Tab') { e.preventDefault(); const el = e.currentTarget; const s = el.selectionStart; update(`${code.slice(0, s)}  ${code.slice(el.selectionEnd)}`); requestAnimationFrame(() => el.setSelectionRange(s + 2, s + 2)); } }}
                            className="min-h-48 flex-1 resize-y whitespace-pre bg-white p-2 leading-5 outline-none" style={{ tabSize: 2 }} />
                    </div>
                    {c.can_build && (
                        <div className="flex flex-wrap gap-2" role="toolbar" aria-label={t('code.palette')}>
                            {(scene.kind === 'robot' ? ROBOT_SNIPPETS : OUTPUT_SNIPPETS).map((s) => (
                                <button key={s} type="button" onClick={() => insert(s)} className="rounded-full border px-3 py-1 font-mono text-xs font-bold" style={{ borderColor: w.colors.border, background: w.colors.backgroundAlt }}>{s.split('\n')[0]}</button>
                            ))}
                        </div>
                    )}
                    <div className="flex flex-wrap gap-2">
                        <button type="button" onClick={run} className="rounded-full px-5 py-2 font-bold" style={{ background: w.colors.accent, color: '#fff' }}>▶ {t('code.run')}</button>
                        {c.can_build && <button type="button" onClick={() => update(String((c.start as { code?: string } | null)?.code ?? ''))} className="text-sm font-bold underline">{t('code.reset')}</button>}
                    </div>
                    {current?.error && <p role="alert" className="rounded-xl bg-red-50 p-3 text-sm font-bold text-red-800">⚠️ {t('code.line', { n: current.error.line, message: current.error.message })}</p>}
                    {runs && !runs.some((r) => r.error) && <p className="text-sm font-bold text-emerald-700">✓ {t('code.ranOk')}</p>}
                </section>
                {robotWorlds.length > 0 ? (
                    <section className="space-y-2 border p-4" style={box}>
                        {robotWorlds.length > 1 && (
                            <div className="flex gap-2">{robotWorlds.map((_, i) => <button key={i} type="button" aria-pressed={shown === i} onClick={() => { setShown(i); setFrame(0); }} className="rounded-full border px-3 py-1 text-sm font-bold" style={{ borderColor: shown === i ? w.colors.primary : w.colors.border, background: shown === i ? w.colors.accentSoft : 'transparent' }}>{t('code.world', { n: i + 1 })}</button>)}</div>
                        )}
                        <RobotGrid world={robotWorlds[shown]} run={current} frame={frame} colours={w.colors} painted={c.tests.find((x) => x.key === 'painted') as { cells: [number, number][] } | undefined} />
                    </section>
                ) : (
                    <section className="space-y-2 border p-4" style={box} aria-live="polite">
                        <h2 className="font-display text-lg font-extrabold">{t('code.output')}</h2>
                        <pre className="min-h-24 whitespace-pre-wrap rounded-xl bg-slate-900 p-3 font-mono text-sm text-emerald-200">{current ? (current.output.length ? current.output.join('\n') : t('code.empty')) : '…'}</pre>
                    </section>
                )}
            </div>
            <aside className="space-y-3">
                <section className="space-y-2 border p-4" style={box}>
                    <h2 className="font-display text-xl font-extrabold">{t('workbench.steps')}</h2>
                    <ol className="space-y-3">{c.steps.map((s, i) => (
                        <li key={i} className="space-y-1">
                            <p className="flex gap-2 font-semibold"><span aria-hidden>{i + 1}.</span><span>{s.text}</span></p>
                            {s.hint && (hints.has(i) ? <p className="rounded-xl p-2 text-sm" style={{ background: w.colors.accentSoft }}>💡 {s.hint}</p>
                                : <button type="button" className="text-sm font-bold underline" style={{ color: w.colors.accentText }} onClick={() => { setHints(new Set(hints).add(i)); if (attempt) void api('POST', `/api/v1/learners/${learnerUuid}/challenge-attempts/${attempt}/hint`).catch(() => undefined); }}>{t('workbench.hint')}</button>)}
                        </li>
                    ))}</ol>
                </section>
                {c.can_build && <button type="button" disabled={busy || code.trim() === ''} onClick={() => void check()} className="w-full px-4 py-3 font-display text-lg font-extrabold disabled:opacity-50"
                    style={{ background: w.colors.primary, color: w.colors.onPrimary, borderRadius: w.radius.md, minHeight: w.touchTarget + 8 }}>✅ {t('code.test')}</button>}
                {result && !busy && (
                    <section className="space-y-2 border p-4" style={{ ...box, borderColor: result.passed ? '#2E9E5B' : w.colors.border }} aria-live="polite">
                        <p className="font-display text-xl font-extrabold">{result.passed ? `🎉 ${t('workbench.pass.title')}` : t('workbench.notyet')}</p>
                        <ul className="space-y-1 text-sm">{result.checks.map((ch, i) => <li key={i}>{ch.passed ? '✅' : '⚠️'} {ch.message}</li>)}</ul>
                        {result.passed && (reply?.next ?? c.next) && <button type="button" onClick={() => router.visit(`/learn/build/${reply?.next ?? c.next}`)} className="w-full px-4 py-3 font-bold" style={{ background: w.colors.primary, color: w.colors.onPrimary, borderRadius: w.radius.md }}>{t('workbench.next')} →</button>}
                    </section>
                )}
            </aside>
        </div>
    );
}

function RobotGrid({ world, run, frame, colours, painted }: { world: RobotWorld; run?: CodeRun; frame: number | null; colours: (typeof worlds)[WorldKey]['colors']; painted?: { cells: [number, number][] } }) {
    const size = Math.min(56, Math.floor(560 / Math.max(world.width, world.height)));
    const path = run?.robot?.path ?? [[world.start.x, world.start.y]];
    const at = path[Math.min(frame ?? path.length - 1, path.length - 1)];
    const dir = frame !== null && frame < path.length - 1 ? null : (run?.robot?.dir ?? world.start.dir);
    const walls = new Set((world.walls ?? []).map(([x, y]) => `${x},${y}`));
    const target = new Set((painted?.cells ?? []).map(([x, y]) => `${x},${y}`));
    const visible = new Set(path.slice(0, (frame ?? path.length - 1) + 1).map(([x, y]) => `${x},${y}`));
    const rot = { N: -90, E: 0, S: 90, W: 180 }[dir ?? world.start.dir];
    return (
        <svg viewBox={`0 0 ${world.width * size} ${world.height * size}`} width={world.width * size} height={world.height * size} className="mx-auto block h-auto w-full max-w-xl" role="img" aria-label={`Robot at ${at[0]}, ${at[1]}`}>
            {Array.from({ length: world.height }, (_, y) => Array.from({ length: world.width }, (_, x) => {
                const k = `${x},${y}`;
                const paint = run?.painted[k] && visible.has(k) ? run.painted[k] : null;
                return (
                    <g key={k}>
                        <rect x={x * size + 1} y={y * size + 1} width={size - 2} height={size - 2} rx={6} fill={walls.has(k) ? '#475467' : paint ? ({ yellow: '#FDE68A', blue: '#BFDBFE', red: '#FECACA', green: '#BBF7D0' }[paint] ?? '#FDE68A') : '#F8FAFC'} stroke={target.has(k) ? colours.accent : '#E3E7EE'} strokeWidth={target.has(k) ? 3 : 1} strokeDasharray={target.has(k) ? '5 4' : undefined} />
                        {world.goal && world.goal.x === x && world.goal.y === y && <text x={x * size + size / 2} y={y * size + size / 2 + 8} textAnchor="middle" fontSize={size * 0.5}>★</text>}
                    </g>
                );
            }))}
            <g transform={`translate(${at[0] * size + size / 2} ${at[1] * size + size / 2}) rotate(${rot})`}>
                <circle r={size * 0.32} fill={colours.primary} />
                <path d={`M ${size * 0.1} ${-size * 0.14} L ${size * 0.32} 0 L ${size * 0.1} ${size * 0.14} Z`} fill="#fff" />
            </g>
        </svg>
    );
}
