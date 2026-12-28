import { Link, router } from '@inertiajs/react';
import { partAt, placeAt, removeAt, stepDone, toolsFor, weakSpans, type AllowedPart, type Placement, type Scene, type StepCheck, type Tool } from '@lumora/core';
import { worlds } from '@lumora/tokens';
import { lazy, Suspense, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { CodePlayer } from '../../components/workbench/CodePlayer';
import { DesignPlayer } from '../../components/workbench/DesignPlayer';
import { VenturePlayer } from '../../components/workbench/VenturePlayer';
import { LabPlayer } from '../../components/workbench/LabPlayer';
import { MakePlayer } from '../../components/workbench/MakePlayer';
import View2D from '../../components/workbench/View2D';
import { canUse3d, MATERIAL_COLOUR } from '../../components/workbench/shared';
import { api, type ChallengeTestReply, type ChallengeView, type WorkbenchResult } from '../../lib/api';
import { useLocale, useT } from '../../lib/i18n';
import { useLowData } from '../../lib/low-data';
import { celebrate } from '../../components/Celebration';
import { speak } from '../../lib/speech';

const View3D = lazy(() => import('../../components/workbench/View3D'));
const VIEW_KEY = 'lumora.workbench.view';

/**
 * A Workbench challenge (Sprint 9B, spec §4.3), the same as the app: choose a
 * part, tap a spot; steps with live checks and hints; "Test it" runs the
 * tests on the server and explains each result. 3D by default on capable
 * devices, the simple view otherwise (S9-4).
 */
export default function Challenge({ learner, challengeUuid }: LearnPageProps & { challengeUuid: string }) {
    const t = useT();
    const locale = useLocale();
    const lowData = useLowData();
    const w = worlds[learner.world.key];
    const [c, setC] = useState<ChallengeView | null>(null);
    const [missing, setMissing] = useState(false);
    const [attempt, setAttempt] = useState<string | null>(null);
    const [design, setDesign] = useState<Placement[]>([]);
    const [past, setPast] = useState<Placement[][]>([]);
    const [future, setFuture] = useState<Placement[][]>([]);
    const [tool, setTool] = useState<Tool | null>(null);
    const [removing, setRemoving] = useState(false);
    const [cursor, setCursor] = useState<{ x: number; y: number }>({ x: 0, y: 0 });
    const [result, setResult] = useState<WorkbenchResult | null>(null);
    const [reply, setReply] = useState<ChallengeTestReply | null>(null);
    const [testing, setTesting] = useState(false);
    const [hints, setHints] = useState<Set<number>>(new Set());
    const [announce, setAnnounce] = useState('');
    const [view, setView] = useState<'3d' | '2d'>('2d');
    const saveTimer = useRef<number | null>(null);

    useEffect(() => {
        let stored: string | null = null;
        try { stored = window.localStorage.getItem(VIEW_KEY); } catch { /* optional */ }
        setView(stored === '2d' || stored === '3d' ? stored : canUse3d(lowData.enabled) ? '3d' : '2d');
    }, [lowData.enabled]);

    useEffect(() => {
        void api<{ data: ChallengeView }>('GET', `/api/v1/learners/${learner.uuid}/challenges/${challengeUuid}?lang=${locale}`).then((r) => {
            setC(r.data);
            setDesign(r.data.engine === 'build' ? ((r.data.attempt?.design ?? r.data.start) as Placement[]) : []);
            setResult(r.data.attempt?.result ?? null);
            setAttempt(r.data.attempt?.uuid ?? null);
            const all = toolsFor(r.data.parts as AllowedPart[]);
            const first = all.filter((tl) => tl.kind === all[0]?.kind && tl.material === all[0]?.material);
            setTool(first[Math.min(2, first.length - 1)] ?? null);
        }).catch(() => setMissing(true));
    }, [learner.uuid, challengeUuid, locale]);

    const scene = c?.scene as Scene | undefined;
    const tools = useMemo(() => (c ? toolsFor(c.parts as AllowedPart[]) : []), [c]);
    // Part families (kind + material) with their sizes, so the palette stays short.
    const families = useMemo(() => {
        const seen = new Map<string, { kind: Tool['kind']; material: Tool['material'] }>();
        tools.forEach((tl) => seen.set(`${tl.kind}-${tl.material}`, { kind: tl.kind, material: tl.material }));
        return [...seen.values()];
    }, [tools]);
    const sizes = useMemo(() => {
        const same = tools.filter((tl) => tl.kind === tool?.kind && tl.material === tool?.material);
        return { lengths: [...new Set(same.map((tl) => tl.length))], depths: [...new Set(same.map((tl) => tl.depth))] };
    }, [tools, tool?.kind, tool?.material]);
    const pickSize = (kind: Tool['kind'], material: Tool['material'], prev: Tool | null): Tool => {
        const same = tools.filter((tl) => tl.kind === kind && tl.material === material);
        return same.find((tl) => prev && tl.length === prev.length && tl.depth === prev.depth) ?? same[same.length > 2 ? 2 : same.length - 1] ?? same[0]!;
    };
    const loadTest = (c?.tests.find((x) => x.key === 'load') as { load?: number } | undefined)?.load ?? null;
    const weak = result ? weakSpans(result.stats.spans, loadTest) : [];

    // One attempt per visit: concurrent saves and tests share the same start request.
    const starting = useRef<Promise<string | null> | null>(null);
    const ensureAttempt = useCallback(async (): Promise<string | null> => {
        if (attempt || !c?.can_build) return attempt;
        starting.current ??= api<{ data: { uuid: string } }>('POST', `/api/v1/learners/${learner.uuid}/challenges/${challengeUuid}/attempts`).then((r) => {
            setAttempt(r.data.uuid);
            return r.data.uuid;
        });
        return starting.current;
    }, [attempt, c?.can_build, learner.uuid, challengeUuid]);

    const commit = (next: Placement[], message: string) => {
        setPast((p) => [...p.slice(-49), design]);
        setFuture([]);
        setDesign(next);
        setResult(null);
        setReply(null);
        setAnnounce(message);
        if (saveTimer.current) window.clearTimeout(saveTimer.current);
        saveTimer.current = window.setTimeout(() => {
            void ensureAttempt().then((id) => (id ? api('PUT', `/api/v1/learners/${learner.uuid}/challenge-attempts/${id}`, { design: next }) : null)).catch(() => undefined);
        }, 800);
    };

    const name = (p: { kind: string; material: string; length: number; depth: number }) =>
        `${t(`workbench.kind.${p.kind}` as 'workbench.kind.beam')} (${t(`workbench.material.${p.material}` as 'workbench.material.wood')}${p.kind === 'beam' ? `, ${t('workbench.size.long', { n: p.length })}` : p.kind === 'pier' ? `, ${t('workbench.size.high', { n: p.length })}` : ''}${p.depth === 2 ? `, ${t('workbench.size.deep')}` : ''})`;

    const onCell = (x: number, y: number) => {
        if (!scene || !c?.can_build) return;
        setCursor({ x, y });
        const at = partAt(design, x, y);
        if (removing || (at >= 0 && !tool)) {
            if (at >= 0) commit(removeAt(design, x, y), t('workbench.removed', { part: name(design[at]!) }));
            return;
        }
        if (!tool) return;
        const next = placeAt(scene, design, tool, x, y);
        if (next) commit(next, t('workbench.placed', { part: name(tool) }));
        else setAnnounce(t('workbench.nofit'));
    };

    const onKey = (e: React.KeyboardEvent) => {
        if (!scene) return;
        const move: Record<string, [number, number]> = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, 1], ArrowDown: [0, -1] };
        if (move[e.key]) {
            e.preventDefault();
            const [dx, dy] = move[e.key]!;
            const next = { x: Math.max(0, Math.min(scene.width - 1, cursor.x + dx)), y: Math.max(0, Math.min(scene.height - 1, cursor.y + dy)) };
            setCursor(next);
            setAnnounce(t('workbench.cursor', { x: next.x + 1, y: next.y + 1 }));
        } else if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            onCell(cursor.x, cursor.y);
        } else if (e.key === 'Delete' || e.key === 'Backspace') {
            e.preventDefault();
            const at = partAt(design, cursor.x, cursor.y);
            if (at >= 0) commit(removeAt(design, cursor.x, cursor.y), t('workbench.removed', { part: name(design[at]!) }));
        }
    };

    const undo = () => { if (past.length) { setFuture((f) => [design, ...f]); setDesign(past[past.length - 1]!); setPast(past.slice(0, -1)); setResult(null); } };
    const redo = () => { if (future.length) { setPast((p) => [...p, design]); setDesign(future[0]!); setFuture(future.slice(1)); setResult(null); } };

    const test = async () => {
        setTesting(true);
        setReply(null);
        try {
            const id = await ensureAttempt();
            if (!id) return;
            const started = Date.now();
            const r = await api<{ data: ChallengeTestReply }>('POST', `/api/v1/learners/${learner.uuid}/challenge-attempts/${id}/test`, { design });
            celebrate(r.data.celebrate);
            await new Promise((res) => window.setTimeout(res, Math.max(0, 1500 - (Date.now() - started)))); // let the load cross first
            setResult(r.data.result);
            setReply(r.data);
            setAnnounce(r.data.passed ? t('workbench.pass.title') : t('workbench.notyet'));
        } catch {
            setAnnounce(t('workbench.notyet'));
        } finally {
            setTesting(false);
        }
    };

    const switchView = (v: '3d' | '2d') => {
        setView(v);
        try { window.localStorage.setItem(VIEW_KEY, v); } catch { /* optional */ }
    };

    if (missing) return <LearnLayout title={t('workbench.title')} active="build"><p className="font-bold">{t('workbench.locked')}</p><Link href="/learn/build" className="font-bold underline">← {t('workbench.title')}</Link></LearnLayout>;
    if (!c || !scene) return <LearnLayout title={t('workbench.title')} active="build"><p>…</p></LearnLayout>;

    if (c.engine === 'lab' || c.engine === 'make' || c.engine === 'code' || c.engine === 'design' || c.engine === 'venture') {
        return (
            <LearnLayout title={c.title} active="build">
                <Link href={c.skill.key === 'competitions' ? '/learn/competitions' : '/learn/build'} className="font-bold underline" style={{ color: w.colors.accentText }}>← {c.skill.icon} {c.skill.name}</Link>
                <header className="flex flex-wrap items-start gap-3">
                    <div className="flex-1"><h1 className="font-display text-3xl font-extrabold">{c.title}</h1><p className="font-semibold" style={{ color: w.colors.textMuted }}>{c.brief}</p></div>
                    <button type="button" onClick={() => speak(`${c.title}. ${c.brief}`, locale)} className="rounded-full border px-4 py-2 font-bold" style={{ borderColor: w.colors.border, minHeight: w.touchTarget }}>🔊 {t('careers.listen')}</button>
                </header>
                {!c.can_build && <p className="rounded-2xl border p-3 font-bold" style={{ borderColor: w.colors.border }}>{t('workbench.lookonly', { name: learner.first_name })}</p>}
                {c.engine === 'lab' ? <LabPlayer c={c} learnerUuid={learner.uuid} world={learner.world.key} /> : c.engine === 'code' ? <CodePlayer c={c} learnerUuid={learner.uuid} world={learner.world.key} /> : c.engine === 'design' ? <DesignPlayer c={c} learnerUuid={learner.uuid} world={learner.world.key} /> : c.engine === 'venture' ? <VenturePlayer c={c} learnerUuid={learner.uuid} world={learner.world.key} /> : <MakePlayer c={c} learnerUuid={learner.uuid} world={learner.world.key} />}
            </LearnLayout>
        );
    }
    const box = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    const viewProps = { scene, design, cursor, tool, weak, testing, onCell, label: c.title };
    return (
        <LearnLayout title={c.title} active="build">
            <Link href={c.skill.key === 'competitions' ? '/learn/competitions' : '/learn/build'} className="font-bold underline" style={{ color: w.colors.accentText }}>← {c.skill.icon} {c.skill.name}</Link>
            <header className="flex flex-wrap items-start gap-3">
                <div className="flex-1">
                    <h1 className="font-display text-3xl font-extrabold">{c.title}</h1>
                    <p className="font-semibold" style={{ color: w.colors.textMuted }}>{c.brief}</p>
                </div>
                <button type="button" onClick={() => speak(`${c.title}. ${c.brief}`, locale)} className="rounded-full border px-4 py-2 font-bold" style={{ borderColor: w.colors.border, minHeight: w.touchTarget }}>🔊 {t('careers.listen')}</button>
            </header>
            {!c.can_build && <p className="rounded-2xl border p-3 font-bold" style={box}>{t('workbench.lookonly', { name: learner.first_name })}</p>}

            <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <div className="space-y-3">
                    <div className="flex flex-wrap items-center gap-2">
                        <div role="radiogroup" aria-label={t('workbench.view3d')} className="flex overflow-hidden rounded-full border" style={{ borderColor: w.colors.border }}>
                            {(['3d', '2d'] as const).map((v) => (
                                <button key={v} type="button" role="radio" aria-checked={view === v} onClick={() => switchView(v)} className="px-3 py-2 text-sm font-bold" style={{ background: view === v ? w.colors.accentSoft : 'transparent' }}>
                                    {v === '3d' ? t('workbench.view3d') : t('workbench.view2d')}
                                </button>
                            ))}
                        </div>
                        <span className="flex-1" />
                        <button type="button" onClick={undo} disabled={!past.length} className="rounded-full border px-3 py-2 text-sm font-bold disabled:opacity-40" style={{ borderColor: w.colors.border }}>↶ {t('workbench.undo')}</button>
                        <button type="button" onClick={redo} disabled={!future.length} className="rounded-full border px-3 py-2 text-sm font-bold disabled:opacity-40" style={{ borderColor: w.colors.border }}>↷ {t('workbench.redo')}</button>
                        <button type="button" onClick={() => design.length && commit([], t('workbench.clear'))} disabled={!c.can_build || !design.length} className="rounded-full border px-3 py-2 text-sm font-bold disabled:opacity-40" style={{ borderColor: w.colors.border }}>{t('workbench.clear')}</button>
                    </div>
                    <div tabIndex={0} onKeyDown={onKey} className="overflow-hidden border outline-none focus-visible:ring-4" style={{ ...box, borderRadius: w.radius.lg }} aria-describedby="wb-keys">
                        {view === '3d' ? <Suspense fallback={<View2D {...viewProps} />}><View3D {...viewProps} onHover={(x, y) => setCursor({ x, y })} /></Suspense> : <View2D {...viewProps} />}
                    </div>
                    <p id="wb-keys" className="text-xs" style={{ color: w.colors.textMuted }}>{t('workbench.keys')}</p>
                    <p className="sr-only" aria-live="polite">{announce}</p>

                    {c.can_build && (
                        <section aria-label={t('workbench.parts')} className="space-y-2">
                            <h2 className="font-display text-xl font-extrabold">{t('workbench.parts')}</h2>
                            <div className="flex flex-wrap gap-2">
                                {families.map((f) => {
                                    const on = !removing && tool?.kind === f.kind && tool.material === f.material;
                                    return (
                                        <button key={`${f.kind}-${f.material}`} type="button" aria-pressed={on} onClick={() => { setRemoving(false); setTool(pickSize(f.kind, f.material, tool)); }}
                                            className="flex items-center gap-2 border px-3 py-2 text-sm font-bold" style={{ borderColor: on ? w.colors.text : w.colors.border, background: on ? w.colors.accentSoft : w.colors.surface, borderRadius: w.radius.md, minHeight: w.touchTarget }}>
                                            <span aria-hidden className="inline-block rounded-sm" style={{ background: MATERIAL_COLOUR[f.material], width: f.kind === 'beam' ? 26 : 12, height: f.kind === 'pier' ? 24 : 10 }} />
                                            {t(`workbench.kind.${f.kind}` as 'workbench.kind.beam')} · {t(`workbench.material.${f.material}` as 'workbench.material.wood')}
                                        </button>
                                    );
                                })}
                                <button type="button" aria-pressed={removing} onClick={() => setRemoving(!removing)} className="border px-3 py-2 text-sm font-bold" style={{ borderColor: removing ? w.colors.text : w.colors.border, background: removing ? w.colors.accentSoft : w.colors.surface, borderRadius: w.radius.md, minHeight: w.touchTarget }}>
                                    🧽 {t('workbench.remove')}
                                </button>
                            </div>
                            {tool && !removing && (sizes.lengths.length > 1 || sizes.depths.length > 1) && (
                                <div className="flex flex-wrap items-center gap-3 text-sm font-bold">
                                    {sizes.lengths.length > 1 && (
                                        <div role="radiogroup" aria-label={name(tool)} className="flex overflow-hidden rounded-full border" style={{ borderColor: w.colors.border }}>
                                            {sizes.lengths.map((n) => (
                                                <button key={n} type="button" role="radio" aria-checked={tool.length === n} onClick={() => setTool({ ...tool, length: n })} className="min-w-12 px-3 py-2" style={{ background: tool.length === n ? w.colors.accentSoft : 'transparent' }}>
                                                    {tool.kind === 'pier' ? t('workbench.size.high', { n }) : t('workbench.size.long', { n })}
                                                </button>
                                            ))}
                                        </div>
                                    )}
                                    {sizes.depths.includes(2) && (
                                        <label className="flex items-center gap-2"><input type="checkbox" checked={tool.depth === 2} onChange={(e) => setTool({ ...tool, depth: e.target.checked && sizes.depths.includes(2) ? 2 : 1 })} /> {t('workbench.size.deep')}</label>
                                    )}
                                </div>
                            )}
                            <p className="text-sm" style={{ color: w.colors.textMuted }}>{tool && !removing ? name(tool) : null}</p>
                            {removing && <p className="text-sm font-semibold">{t('workbench.removing')}</p>}
                        </section>
                    )}

                    <details className="border p-3" style={box}>
                        <summary className="cursor-pointer font-bold">{t('workbench.list')} ({design.length})</summary>
                        {design.length === 0 ? <p className="mt-2 text-sm">{t('workbench.empty')}</p> : (
                            <ul className="mt-2 space-y-1">
                                {design.map((p, i) => (
                                    <li key={i} className="flex items-center justify-between gap-2 text-sm">
                                        <span>{name(p)} · {t('workbench.cursor', { x: p.x + 1, y: p.y + 1 })}</span>
                                        {c.can_build && <button type="button" className="font-bold underline" onClick={() => commit(design.filter((_, k) => k !== i), t('workbench.removed', { part: name(p) }))}>{t('workbench.remove')}</button>}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </details>
                </div>

                <aside className="space-y-3">
                    <section className="space-y-2 border p-4" style={box} aria-label={t('workbench.steps')}>
                        <h2 className="font-display text-xl font-extrabold">{t('workbench.steps')}</h2>
                        <ol className="space-y-3">
                            {c.steps.map((s, i) => {
                                const done = stepDone(scene, design, s.check as StepCheck | null);
                                return (
                                    <li key={i} className="space-y-1">
                                        <p className="flex gap-2 font-semibold"><span aria-hidden>{done ? '✅' : `${i + 1}.`}</span><span>{s.text}</span>{done && <span className="sr-only">✓</span>}</p>
                                        {s.hint && (hints.has(i)
                                            ? <p className="rounded-xl p-2 text-sm" style={{ background: w.colors.accentSoft }}>💡 {s.hint}</p>
                                            : <button type="button" className="text-sm font-bold underline" style={{ color: w.colors.accentText }} onClick={() => { setHints(new Set(hints).add(i)); if (attempt) void api('POST', `/api/v1/learners/${learner.uuid}/challenge-attempts/${attempt}/hint`).catch(() => undefined); }}>{t('workbench.hint')}</button>)}
                                    </li>
                                );
                            })}
                        </ol>
                    </section>
                    {c.can_build && (
                        <button type="button" onClick={() => void test()} disabled={testing || design.length === 0} className="w-full px-4 py-3 font-display text-lg font-extrabold disabled:opacity-50"
                            style={{ background: w.colors.primary, color: w.colors.onPrimary, borderRadius: w.radius.md, minHeight: w.touchTarget + 8 }}>
                            {testing ? t('workbench.testing') : `🧪 ${t('workbench.test')}`}
                        </button>
                    )}
                    {result && !testing && (
                        <section className="space-y-2 border p-4" style={{ ...box, borderColor: result.passed ? '#2E9E5B' : w.colors.border }} aria-live="polite">
                            {result.passed ? (
                                <>
                                    <p className="font-display text-2xl font-extrabold">🎉 {t('workbench.pass.title')}</p>
                                    <p>{t('workbench.pass.body')}</p>
                                </>
                            ) : <p className="font-bold">{t('workbench.notyet')}</p>}
                            <ul className="space-y-1 text-sm">
                                {result.checks.map((ch, i) => <li key={i} className="flex gap-2"><span aria-hidden>{ch.passed ? '✅' : '⚠️'}</span><span>{t(ch.message as 'workbench.check.load', ch.params)}</span></li>)}
                            </ul>
                            {result.passed && (reply?.next ?? c.next) && (
                                <button type="button" onClick={() => router.visit(`/learn/build/${reply?.next ?? c.next}`)} className="w-full px-4 py-3 font-bold" style={{ background: w.colors.primary, color: w.colors.onPrimary, borderRadius: w.radius.md }}>{t('workbench.next')} →</button>
                            )}
                        </section>
                    )}
                </aside>
            </div>
        </LearnLayout>
    );
}
