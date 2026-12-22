import { router } from '@inertiajs/react';
import { checkDesign, DESIGN_ICONS, DESIGN_SWATCHES, wrapText, type DesignDoc, type DesignElement, type DesignRole, type DesignScene, type DesignTest } from '@lumora/core';
import { worlds, type WorldKey } from '@lumora/tokens';
import { useEffect, useMemo, useRef, useState } from 'react';
import { api, type ChallengeTestReply, type ChallengeView, type WorkbenchResult } from '../../lib/api';
import { useT } from '../../lib/i18n';
import { celebrate } from '../Celebration';

const SNAP = 4;
const GUIDE = 6;
const snap = (v: number) => Math.round(v / SNAP) * SNAP;
let seq = 0;
const newId = () => `e${Date.now().toString(36)}${(seq++).toString(36)}`;

/** Draws a design (also used read-only in the portfolio). */
export function DesignView({ artboard, doc, selected, flagged, guides, onPointerDown, label }: {
    artboard: { w: number; h: number }; doc: DesignDoc; selected?: string | null; flagged?: Set<string>; guides?: { x: number[] };
    onPointerDown?: (e: React.PointerEvent<SVGGElement>, id: string) => void; label: string;
}) {
    return (
        <svg viewBox={`0 0 ${artboard.w} ${artboard.h}`} width={artboard.w} height={artboard.h} className="block h-auto w-full" role="img" aria-label={label} style={{ touchAction: 'none' }}>
            <rect x={0} y={0} width={artboard.w} height={artboard.h} fill={doc.background} />
            {doc.elements.map((e) => (
                <g key={e.id} onPointerDown={onPointerDown ? (ev) => onPointerDown(ev, e.id) : undefined} style={{ cursor: onPointerDown ? 'move' : undefined }}>
                    {e.type === 'rect' && <rect x={e.x} y={e.y} width={e.w} height={e.h} rx={8} fill={e.fill} />}
                    {e.type === 'ellipse' && <ellipse cx={e.x + e.w / 2} cy={e.y + e.h / 2} rx={e.w / 2} ry={e.h / 2} fill={e.fill} />}
                    {e.type === 'icon' && <text x={e.x + e.w / 2} y={e.y + e.h * 0.8} fontSize={Math.min(e.w, e.h) * 0.85} textAnchor="middle">{e.icon ?? '⭐'}</text>}
                    {e.type === 'text' && (
                        <>
                            <rect x={e.x} y={e.y} width={e.w} height={e.h} fill="transparent" />
                            <text x={e.align === 'center' ? e.x + e.w / 2 : e.x} y={e.y + (e.size ?? 16)} fontSize={e.size ?? 16} fontWeight={e.bold ? 800 : 500} fill={e.fill} textAnchor={e.align === 'center' ? 'middle' : 'start'} fontFamily="DM Sans, system-ui, sans-serif">
                                {wrapText(e.text ?? '', e.size ?? 16, e.w).map((l, i) => <tspan key={i} x={e.align === 'center' ? e.x + e.w / 2 : e.x} dy={i === 0 ? 0 : (e.size ?? 16) * 1.2}>{l}</tspan>)}
                            </text>
                        </>
                    )}
                    {(selected === e.id || flagged?.has(e.id)) && <rect x={e.x - 3} y={e.y - 3} width={e.w + 6} height={e.h + 6} fill="none" stroke={flagged?.has(e.id) ? '#D92D20' : '#2E86AB'} strokeWidth={3} strokeDasharray={flagged?.has(e.id) ? '8 5' : undefined} pointerEvents="none" />}
                </g>
            ))}
            {guides?.x.map((x) => <line key={x} x1={x} y1={0} x2={x} y2={artboard.h} stroke="#E4572E" strokeWidth={1.5} strokeDasharray="6 4" pointerEvents="none" />)}
        </svg>
    );
}

/**
 * Design canvas player (Sprint 19B), the same as the app: add text, shapes and
 * icons, drag with snapping and alignment guides, live design checks, then
 * "Check my design" on the server.
 */
export function DesignPlayer({ c, learnerUuid, world }: { c: ChallengeView; learnerUuid: string; world: WorldKey }) {
    const t = useT();
    const w = worlds[world];
    const scene = c.scene as unknown as DesignScene;
    const tests = c.tests as unknown as DesignTest[];
    const { w: W, h: H } = scene.artboard;
    const [doc, setDoc] = useState<DesignDoc>(() => (c.attempt?.design ?? c.start ?? { background: '#ffffff', elements: [] }) as unknown as DesignDoc);
    const [sel, setSel] = useState<string | null>(null);
    const [guides, setGuides] = useState<number[]>([]);
    const [result, setResult] = useState<WorkbenchResult | null>(c.attempt?.result ?? null);
    const [reply, setReply] = useState<ChallengeTestReply | null>(null);
    const [busy, setBusy] = useState(false);
    const [hints, setHints] = useState<Set<number>>(new Set());
    const [attempt, setAttempt] = useState<string | null>(c.attempt?.uuid ?? null);
    const starting = useRef<Promise<string | null> | null>(null);
    const timer = useRef<number | null>(null);
    const drag = useRef<{ id: string; dx: number; dy: number } | null>(null);
    const svgWrap = useRef<HTMLDivElement>(null);
    const live = useMemo(() => checkDesign(scene, doc, tests), [scene, doc, tests]);
    const flagged = new Set(live.checks.flatMap((x) => (x.passed ? [] : (x.ids ?? []))));
    const el = doc.elements.find((e) => e.id === sel) ?? null;
    const box = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };

    const ensure = async (): Promise<string | null> => {
        if (attempt || !c.can_build) return attempt;
        starting.current ??= api<{ data: { uuid: string } }>('POST', `/api/v1/learners/${learnerUuid}/challenges/${c.uuid}/attempts`).then((r) => { setAttempt(r.data.uuid); return r.data.uuid; });
        return starting.current;
    };
    const update = (next: DesignDoc) => {
        if (!c.can_build) return;
        setDoc(next);
        setResult(null);
        if (timer.current) window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => { void ensure().then((id) => (id ? api('PUT', `/api/v1/learners/${learnerUuid}/challenge-attempts/${id}`, { design: next }) : null)).catch(() => undefined); }, 700);
    };
    useEffect(() => () => { if (timer.current) window.clearTimeout(timer.current); }, []);
    const patch = (id: string, p: Partial<DesignElement>) => update({ ...doc, elements: doc.elements.map((e) => (e.id === id ? { ...e, ...p } : e)) });
    const add = (e: Omit<DesignElement, 'id'>) => { if (doc.elements.length >= 40) return; const id = newId(); update({ ...doc, elements: [...doc.elements, { ...e, id }] }); setSel(id); };
    const move = (dir: -1 | 1) => {
        if (!el) return;
        const i = doc.elements.indexOf(el);
        const j = i + dir;
        if (j < 0 || j >= doc.elements.length) return;
        const list = [...doc.elements];
        [list[i], list[j]] = [list[j] as DesignElement, list[i] as DesignElement];
        update({ ...doc, elements: list });
    };

    const toBoard = (ev: { clientX: number; clientY: number }) => {
        const r = svgWrap.current?.getBoundingClientRect();
        if (!r) return { x: 0, y: 0 };
        return { x: ((ev.clientX - r.left) / r.width) * W, y: ((ev.clientY - r.top) / r.height) * H };
    };
    const onDown = (ev: React.PointerEvent<SVGGElement>, id: string) => {
        if (!c.can_build) return;
        ev.stopPropagation();
        const e = doc.elements.find((x) => x.id === id);
        if (!e) return;
        setSel(id);
        const p = toBoard(ev);
        drag.current = { id, dx: p.x - e.x, dy: p.y - e.y };
        (ev.currentTarget.ownerSVGElement as Element | null)?.setPointerCapture?.(ev.pointerId);
    };
    const onMove = (ev: React.PointerEvent) => {
        const d = drag.current;
        if (!d) return;
        const e = doc.elements.find((x) => x.id === d.id);
        if (!e) return;
        const p = toBoard(ev);
        let x = snap(p.x - d.dx);
        const y = snap(p.y - d.dy);
        // Alignment guides: snap the left edge or centre to another part within 6 units.
        const lines: number[] = [];
        for (const o of doc.elements) {
            if (o.id === e.id) continue;
            for (const [mine, theirs] of [[x, o.x], [x + e.w / 2, o.x + o.w / 2]] as [number, number][]) {
                if (Math.abs(mine - theirs) <= GUIDE) { x += theirs - mine; lines.push(theirs); }
            }
        }
        setGuides(lines.slice(0, 2));
        setDoc({ ...doc, elements: doc.elements.map((o) => (o.id === e.id ? { ...o, x, y } : o)) });
    };
    const onUp = () => { if (drag.current) { drag.current = null; setGuides([]); update(doc); } };
    const onKey = (ev: React.KeyboardEvent) => {
        if (!el || !c.can_build) return;
        const step = ev.shiftKey ? 16 : SNAP;
        const delta: Record<string, [number, number]> = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] };
        const d = delta[ev.key];
        if (d) { ev.preventDefault(); patch(el.id, { x: el.x + d[0], y: el.y + d[1] }); }
        if (ev.key === 'Delete' || ev.key === 'Backspace') { if ((ev.target as HTMLElement).tagName === 'DIV') { ev.preventDefault(); update({ ...doc, elements: doc.elements.filter((x) => x.id !== el.id) }); setSel(null); } }
    };
    const check = async () => {
        setBusy(true);
        try {
            const id = await ensure();
            if (!id) return;
            const r = await api<{ data: ChallengeTestReply }>('POST', `/api/v1/learners/${learnerUuid}/challenge-attempts/${id}/test`, { design: doc });
            celebrate(r.data.celebrate);
            setResult(r.data.result);
            setReply(r.data);
        } finally {
            setBusy(false);
        }
    };
    const num = (label: string, value: number, on: (v: number) => void, min = 1, max = 2000) => (
        <label className="text-xs font-bold">{label}<input type="number" min={min} max={max} value={Math.round(value)} onChange={(e) => on(Math.max(min, Math.min(max, Number(e.target.value) || min)))} className="mt-0.5 block w-20 rounded-lg border px-2 py-1" style={{ borderColor: w.colors.border }} /></label>
    );
    const swatches = (value: string, on: (v: string) => void) => (
        <div className="flex flex-wrap items-center gap-1.5">
            {[...(scene.palette ?? []), ...DESIGN_SWATCHES].filter((x, i, a) => a.indexOf(x) === i).map((s) => (
                <button key={s} type="button" aria-label={s} aria-pressed={value.toLowerCase() === s} onClick={() => on(s)} className="h-7 w-7 rounded-full border" style={{ background: s, borderColor: value.toLowerCase() === s ? '#17202D' : '#D0D5DD', outline: value.toLowerCase() === s ? '2px solid #17202D' : undefined, outlineOffset: 2 }} />
            ))}
            <label className="flex items-center gap-1 text-xs font-bold">{t('design.custom')}<input type="color" value={value} onChange={(e) => on(e.target.value)} className="h-7 w-9" /></label>
        </div>
    );

    return (
        <div className="grid gap-4 lg:grid-cols-[1fr_22rem]">
            <div className="space-y-3">
                {c.can_build && (
                    <div className="flex flex-wrap items-center gap-2 border p-3" style={box} role="toolbar" aria-label={t('design.add')}>
                        <span className="text-sm font-bold">{t('design.add')}:</span>
                        <button type="button" className="rounded-full border px-3 py-1.5 text-sm font-bold" style={{ borderColor: w.colors.border }} onClick={() => add({ type: 'text', x: 40, y: 40, w: Math.min(400, W - 80), h: 60, fill: '#17202d', text: t('design.newText'), size: 28, role: null })}>T {t('design.text')}</button>
                        <button type="button" className="rounded-full border px-3 py-1.5 text-sm font-bold" style={{ borderColor: w.colors.border }} onClick={() => add({ type: 'rect', x: 40, y: 40, w: 200, h: 100, fill: '#f4b740' })}>▭ {t('design.rect')}</button>
                        <button type="button" className="rounded-full border px-3 py-1.5 text-sm font-bold" style={{ borderColor: w.colors.border }} onClick={() => add({ type: 'ellipse', x: 40, y: 40, w: 160, h: 160, fill: '#2e86ab' })}>◯ {t('design.circle')}</button>
                        <select aria-label={t('design.icon')} className="rounded-full border px-3 py-1.5 text-sm font-bold" style={{ borderColor: w.colors.border }} value="" onChange={(e) => e.target.value && add({ type: 'icon', x: 40, y: 40, w: 80, h: 80, fill: '#17202d', icon: e.target.value })}>
                            <option value="">{t('design.icon')} ▾</option>
                            {DESIGN_ICONS.map((i) => <option key={i} value={i}>{i}</option>)}
                        </select>
                        <span className="ml-auto flex items-center gap-2 text-sm font-bold">{t('design.background')} <input type="color" aria-label={t('design.background')} value={doc.background} onChange={(e) => update({ ...doc, background: e.target.value })} className="h-8 w-10" /></span>
                    </div>
                )}
                <div className="border p-3" style={box}>
                    <p className="mb-2 text-xs" style={{ color: w.colors.textMuted }}>{scene.artboard.label} · {W}×{H} · {t('design.select')}</p>
                    <div ref={svgWrap} tabIndex={0} onKeyDown={onKey} onPointerMove={onMove} onPointerUp={onUp} onPointerLeave={onUp} onPointerDown={() => setSel(null)}
                        className="mx-auto max-w-lg overflow-hidden rounded-xl shadow-sm ring-1 ring-slate-200 focus:outline-none focus-visible:ring-4">
                        <DesignView artboard={scene.artboard} doc={doc} selected={sel} flagged={flagged} guides={{ x: guides }} onPointerDown={onDown} label={scene.artboard.label} />
                    </div>
                </div>
                {el && c.can_build && (
                    <section className="space-y-3 border p-4" style={box} aria-label={t('design.colour')}>
                        {el.type === 'text' && (
                            <div className="flex flex-wrap items-end gap-3">
                                <label className="flex-1 text-xs font-bold">{t('design.text')}<textarea value={el.text ?? ''} maxLength={200} rows={2} onChange={(e) => patch(el.id, { text: e.target.value })} className="mt-0.5 block w-full rounded-lg border p-2 text-sm font-normal" style={{ borderColor: w.colors.border }} /></label>
                                {num(t('design.size'), el.size ?? 16, (v) => patch(el.id, { size: v }), 8, 160)}
                                <label className="flex items-center gap-1 text-xs font-bold"><input type="checkbox" checked={!!el.bold} onChange={(e) => patch(el.id, { bold: e.target.checked })} />{t('design.bold')}</label>
                                <label className="flex items-center gap-1 text-xs font-bold"><input type="checkbox" checked={el.align === 'center'} onChange={(e) => patch(el.id, { align: e.target.checked ? 'center' : 'left' })} />⟷</label>
                            </div>
                        )}
                        <div>{swatches(el.fill, (v) => patch(el.id, { fill: v }))}</div>
                        <div className="flex flex-wrap items-end gap-3">
                            {num('x', el.x, (v) => patch(el.id, { x: v }), -200, 4000)}{num('y', el.y, (v) => patch(el.id, { y: v }), -200, 4000)}
                            {num(t('design.width'), el.w, (v) => patch(el.id, { w: v }))}{num(t('design.height'), el.h, (v) => patch(el.id, { h: v }))}
                            <label className="text-xs font-bold">{t('design.role')}
                                <select value={el.role ?? ''} onChange={(e) => patch(el.id, { role: (e.target.value || null) as DesignRole })} className="mt-0.5 block rounded-lg border px-2 py-1" style={{ borderColor: w.colors.border }}>
                                    {(['', 'headline', 'body', 'cta', 'logo'] as const).map((r) => <option key={r} value={r}>{t(`design.role.${r || 'none'}` as 'design.role.none')}</option>)}
                                </select>
                            </label>
                        </div>
                        <div className="flex flex-wrap gap-3 text-sm font-bold">
                            <button type="button" className="underline" onClick={() => move(1)}>{t('design.front')}</button>
                            <button type="button" className="underline" onClick={() => move(-1)}>{t('design.back')}</button>
                            <button type="button" className="underline" onClick={() => add({ ...el, x: el.x + 16, y: el.y + 16 })}>{t('design.copy')}</button>
                            <button type="button" className="text-red-700 underline" onClick={() => { update({ ...doc, elements: doc.elements.filter((x) => x.id !== el.id) }); setSel(null); }}>{t('design.delete')}</button>
                        </div>
                    </section>
                )}
            </div>
            <aside className="space-y-3">
                <section className="space-y-2 border p-4" style={box} aria-live="polite">
                    <h2 className="font-display text-xl font-extrabold">{t('design.live')}</h2>
                    <ul className="space-y-1 text-sm">{live.checks.map((ch) => <li key={ch.key}>{ch.passed ? '✅' : '⚠️'} {ch.message}</li>)}</ul>
                </section>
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
                {c.can_build && <button type="button" disabled={busy || doc.elements.length === 0} onClick={() => void check()} className="w-full px-4 py-3 font-display text-lg font-extrabold disabled:opacity-50"
                    style={{ background: w.colors.primary, color: w.colors.onPrimary, borderRadius: w.radius.md, minHeight: w.touchTarget + 8 }}>🖌️ {t('design.check')}</button>}
                {result && !busy && (
                    <section className="space-y-2 border p-4" style={{ ...box, borderColor: result.passed ? '#2E9E5B' : w.colors.border }} aria-live="polite">
                        <p className="font-display text-xl font-extrabold">{result.passed ? `🎉 ${t('workbench.pass.title')}` : t('workbench.notyet')}</p>
                        {result.passed && (reply?.next ?? c.next) && <button type="button" onClick={() => router.visit(`/learn/build/${reply?.next ?? c.next}`)} className="w-full px-4 py-3 font-bold" style={{ background: w.colors.primary, color: w.colors.onPrimary, borderRadius: w.radius.md }}>{t('workbench.next')} →</button>}
                    </section>
                )}
            </aside>
        </div>
    );
}
