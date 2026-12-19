import { markLabel, numberLineMarks, type LearnerQuestion, type Response } from '@lumora/core';
import { worlds, type WorldKey } from '@lumora/tokens';
import { useEffect, useState, type CSSProperties, type ReactNode } from 'react';
import { tr } from '../lib/i18n';

/**
 * Question formats on the website (Sprint 4B), the same props and design as
 * the app's renderers. Every format works by tap or click and by keyboard,
 * has screen-reader labels and 48 px targets (64 px for Little Builders).
 * Marking is shared (@lumora/core) and the server always re-marks.
 */
export function QuestionView({ question, world, disabled, onAnswer }: { question: LearnerQuestion; world: WorldKey; disabled?: boolean; onAnswer: (r: Response) => void }) {
    const w = worlds[world];
    const little = world === 'little';
    const target = little ? 64 : 48;
    const props = { q: question, disabled: !!disabled, onAnswer, little, target, colors: w.colors, radius: w.radius.md };

    switch (question.interaction) {
        case 'multiple_choice':
        case 'picture_choice':
            return <Choice {...props} />;
        case 'numeric':
            return <Numeric {...props} />;
        case 'drag_drop':
            return question.mode === 'sort' ? <Sort {...props} /> : <Order {...props} />;
        case 'match':
            return <Match {...props} />;
        case 'build':
            return <Build {...props} />;
        case 'number_line':
            return <NumberLine {...props} />;
        case 'fraction_bars':
            return <FractionBars {...props} />;
        default:
            return null;
    }
}

interface P { q: LearnerQuestion; disabled: boolean; onAnswer: (r: Response) => void; little: boolean; target: number; colors: (typeof worlds)['rising']['colors']; radius: number }

const svgSrc = (svg: string) => `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`;

function Tile({ children, selected, onClick, disabled, label, style, p }: { children: ReactNode; selected?: boolean; onClick?: () => void; disabled?: boolean; label?: string; style?: CSSProperties; p: P }) {
    return (
        <button type="button" aria-pressed={selected} aria-label={label} disabled={disabled} onClick={onClick}
            className="flex items-center justify-center gap-2 border-2 px-3 py-2 text-center font-bold transition disabled:opacity-60"
            style={{ minHeight: p.target, minWidth: p.target, borderRadius: p.radius, borderColor: selected ? p.colors.text : p.colors.border, background: selected ? p.colors.accentSoft : p.colors.surface, fontSize: p.little ? 22 : 17, ...style }}>
            {children}
        </button>
    );
}

function Check({ p, ready, onClick, label = 'Check' }: { p: P; ready: boolean; onClick: () => void; label?: string }) {
    return (
        <button type="button" disabled={p.disabled || !ready} onClick={onClick} className="mt-4 px-6 font-display text-lg font-extrabold disabled:opacity-50"
            style={{ minHeight: p.target, borderRadius: p.radius, background: p.colors.primary, color: p.colors.onPrimary }}>
            {label}
        </button>
    );
}

function Choice(p: P) {
    const multiple = p.q.interaction === 'picture_choice' && p.q.multiple;
    const [chosen, setChosen] = useState<string[]>([]);
    useEffect(() => setChosen([]), [p.q.uuid]);
    const pictures = (p.q.options ?? []).some((o) => o.image_svg);
    return (
        <div>
            {multiple && <p className="mb-2 text-sm font-bold opacity-75">{tr('ui.choose-all-that-are-right')}</p>}
            <div className={`grid gap-3 ${pictures || p.little ? 'grid-cols-2' : 'sm:grid-cols-2'}`} role={multiple ? 'group' : 'radiogroup'}>
                {(p.q.options ?? []).map((o) => (
                    <Tile key={o.id} p={p} disabled={p.disabled} selected={chosen.includes(o.id)} label={o.alt ?? o.text}
                        onClick={() => (multiple ? setChosen((c) => (c.includes(o.id) ? c.filter((x) => x !== o.id) : [...c, o.id])) : p.onAnswer({ choice: o.id }))}
                        style={pictures ? { flexDirection: 'column', minHeight: 140 } : undefined}>
                        {o.image_svg && <img src={svgSrc(o.image_svg)} alt="" className="max-h-24" />}
                        <span>{o.text}</span>
                    </Tile>
                ))}
            </div>
            {multiple && <Check p={p} ready={chosen.length > 0} onClick={() => p.onAnswer({ choices: chosen })} />}
        </div>
    );
}

function Numeric(p: P) {
    const [value, setValue] = useState('');
    useEffect(() => setValue(''), [p.q.uuid]);
    return (
        <form className="flex flex-wrap gap-3" onSubmit={(e) => { e.preventDefault(); if (value.trim()) p.onAnswer({ value: value.trim() }); }}>
            <label className="sr-only" htmlFor={`n-${p.q.uuid}`}>{tr('ui.your-answer')}</label>
            <input id={`n-${p.q.uuid}`} autoFocus inputMode="decimal" value={value} onChange={(e) => setValue(e.target.value)} disabled={p.disabled}
                className="flex-1 border-2 px-4 text-2xl font-bold" style={{ minHeight: p.target, borderRadius: p.radius, borderColor: p.colors.border, background: p.colors.surface }} />
            <button type="submit" disabled={p.disabled || !value.trim()} className="px-6 font-display text-lg font-extrabold disabled:opacity-50"
                style={{ minHeight: p.target, borderRadius: p.radius, background: p.colors.primary, color: p.colors.onPrimary }}>{tr('discovery.done')}</button>
        </form>
    );
}

/** Put in order: move with the arrows (or the keyboard), or drag. */
function Order(p: P) {
    const [order, setOrder] = useState<string[]>([]);
    const [dragging, setDragging] = useState<string | null>(null);
    useEffect(() => setOrder((p.q.items ?? []).map((i) => i.id)), [p.q.uuid, p.q.items]);
    const text = (id: string) => p.q.items?.find((i) => i.id === id)?.text ?? '';
    const move = (from: number, to: number) => setOrder((o) => {
        if (to < 0 || to >= o.length) return o;
        const next = [...o];
        const [x] = next.splice(from, 1);
        next.splice(to, 0, x!);
        return next;
    });
    return (
        <div>
            <ol className="space-y-2" aria-label={tr('ui.put-these-in-order')}>
                {order.map((id, i) => (
                    <li key={id} draggable={!p.disabled} onDragStart={() => setDragging(id)} onDragOver={(e) => e.preventDefault()}
                        onDrop={() => { if (dragging) move(order.indexOf(dragging), i); setDragging(null); }}
                        className="flex items-center gap-2 border-2 px-3" style={{ minHeight: p.target, borderRadius: p.radius, borderColor: p.colors.border, background: p.colors.surface }}>
                        <span className="w-6 font-bold opacity-60">{i + 1}.</span>
                        <span className="flex-1 font-bold" style={{ fontSize: p.little ? 22 : 17 }}>{text(id)}</span>
                        <button type="button" aria-label={`Move ${text(id)} up`} disabled={p.disabled || i === 0} onClick={() => move(i, i - 1)} className="size-11 rounded-lg border text-lg disabled:opacity-30">▲</button>
                        <button type="button" aria-label={`Move ${text(id)} down`} disabled={p.disabled || i === order.length - 1} onClick={() => move(i, i + 1)} className="size-11 rounded-lg border text-lg disabled:opacity-30">▼</button>
                    </li>
                ))}
            </ol>
            <Check p={p} ready={order.length > 0} onClick={() => p.onAnswer({ order })} />
        </div>
    );
}

/** Sort into groups: tap an item, then tap its group. */
function Sort(p: P) {
    const [placement, setPlacement] = useState<Record<string, string>>({});
    const [picked, setPicked] = useState<string | null>(null);
    useEffect(() => { setPlacement({}); setPicked(null); }, [p.q.uuid]);
    const items = p.q.items ?? [];
    const loose = items.filter((i) => !placement[i.id]);
    return (
        <div>
            <div className="flex min-h-14 flex-wrap gap-2" aria-label={tr('ui.items-to-sort')}>
                {loose.map((i) => <Tile key={i.id} p={p} disabled={p.disabled} selected={picked === i.id} onClick={() => setPicked(picked === i.id ? null : i.id)}>{i.text}</Tile>)}
                {loose.length === 0 && <span className="self-center text-sm opacity-60">{tr('ui.all-sorted-tap-an-item-in')}</span>}
            </div>
            <div className="mt-4 grid gap-3" style={{ gridTemplateColumns: `repeat(${Math.min(3, p.q.buckets?.length ?? 2)}, minmax(0, 1fr))` }}>
                {(p.q.buckets ?? []).map((b) => (
                    <div key={b.id} role="button" tabIndex={0} aria-label={`Put in ${b.label}`}
                        onClick={() => { if (picked && !p.disabled) { setPlacement((x) => ({ ...x, [picked]: b.id })); setPicked(null); } }}
                        onKeyDown={(e) => { if ((e.key === 'Enter' || e.key === ' ') && picked) { e.preventDefault(); setPlacement((x) => ({ ...x, [picked]: b.id })); setPicked(null); } }}
                        className="min-h-32 border-2 border-dashed p-3" style={{ borderRadius: p.radius, borderColor: picked ? p.colors.text : p.colors.border, background: p.colors.surface }}>
                        <p className="mb-2 font-display font-extrabold">{b.label}</p>
                        <div className="flex flex-wrap gap-2">
                            {items.filter((i) => placement[i.id] === b.id).map((i) => (
                                <Tile key={i.id} p={p} disabled={p.disabled} label={`${i.text}, in ${b.label}. Tap to take out`} onClick={() => { setPlacement((x) => { const n = { ...x }; delete n[i.id]; return n; }); }}>{i.text}</Tile>
                            ))}
                        </div>
                    </div>
                ))}
            </div>
            <Check p={p} ready={loose.length === 0} onClick={() => p.onAnswer({ placement })} />
        </div>
    );
}

/** Match pairs: tap one on the left, then its partner on the right. */
function Match(p: P) {
    const [pairs, setPairs] = useState<Record<string, string>>({});
    const [left, setLeft] = useState<string | null>(null);
    useEffect(() => { setPairs({}); setLeft(null); }, [p.q.uuid]);
    const tint = ['#FDE68A', '#BFDBFE', '#BBF7D0', '#FBCFE8', '#DDD6FE', '#FED7AA'];
    const leftIds = (p.q.left ?? []).map((l) => l.id);
    const colourOf = (leftId: string) => tint[leftIds.indexOf(leftId) % tint.length];
    const pairOfRight = (rightId: string) => Object.keys(pairs).find((l) => pairs[l] === rightId);
    return (
        <div>
            <div className="grid grid-cols-2 gap-4">
                <div className="space-y-2">
                    {(p.q.left ?? []).map((l) => (
                        <Tile key={l.id} p={p} disabled={p.disabled} selected={left === l.id} onClick={() => setLeft(left === l.id ? null : l.id)} style={{ width: '100%', background: pairs[l.id] ? colourOf(l.id) : undefined }}>{l.text}</Tile>
                    ))}
                </div>
                <div className="space-y-2">
                    {(p.q.right ?? []).map((r) => {
                        const owner = pairOfRight(r.id);
                        return (
                            <Tile key={r.id} p={p} disabled={p.disabled} label={owner ? `${r.text}, matched` : r.text}
                                onClick={() => { if (!left) return; setPairs((x) => { const n = Object.fromEntries(Object.entries(x).filter(([, v]) => v !== r.id)); n[left] = r.id; return n; }); setLeft(null); }}
                                style={{ width: '100%', background: owner ? colourOf(owner) : undefined }}>{r.text}</Tile>
                        );
                    })}
                </div>
            </div>
            <Check p={p} ready={Object.keys(pairs).length === leftIds.length} onClick={() => p.onAnswer({ pairs })} />
        </div>
    );
}

/** Build: tap parts to add them in order; tap a placed part to take it back. */
function Build(p: P) {
    const [parts, setParts] = useState<string[]>([]);
    useEffect(() => setParts([]), [p.q.uuid]);
    const text = (id: string) => p.q.parts?.find((x) => x.id === id)?.text ?? '';
    return (
        <div>
            <div className="flex min-h-16 flex-wrap items-center gap-2 border-2 border-dashed p-2" style={{ borderRadius: p.radius, borderColor: p.colors.text }} aria-label={`Your answer: ${parts.map(text).join(' ') || 'empty'}`}>
                {parts.map((id, i) => <Tile key={`${id}-${i}`} p={p} disabled={p.disabled} label={`${text(id)}, tap to remove`} onClick={() => setParts((x) => x.filter((_, j) => j !== i))}>{text(id)}</Tile>)}
                {parts.length === 0 && <span className="px-2 opacity-60">{tr('ui.tap-the-pieces-below')}</span>}
            </div>
            <div className="mt-3 flex flex-wrap gap-2">
                {(p.q.parts ?? []).filter((x) => !parts.includes(x.id)).map((x) => <Tile key={x.id} p={p} disabled={p.disabled} onClick={() => setParts((y) => [...y, x.id])}>{x.text}</Tile>)}
            </div>
            <Check p={p} ready={parts.length > 0} onClick={() => p.onAnswer({ parts })} />
        </div>
    );
}

/** Number line: tap a mark (or use the arrow keys) to place the point. */
function NumberLine(p: P) {
    const min = p.q.min ?? 0;
    const max = p.q.max ?? 10;
    const marks = numberLineMarks(min, max, p.q.step ?? 1);
    const [index, setIndex] = useState<number | null>(null);
    useEffect(() => setIndex(null), [p.q.uuid]);
    const pct = (v: number) => ((v - min) / (max - min)) * 100;
    const labelEvery = Math.ceil(marks.length / 11);
    return (
        <div>
            <div role="slider" tabIndex={0} aria-label={tr('ui.number-line')} aria-valuemin={min} aria-valuemax={max} aria-valuenow={index !== null ? marks[index] : undefined} aria-valuetext={index !== null ? markLabel(marks[index]!) : 'not placed'}
                onKeyDown={(e) => {
                    if (e.key === 'ArrowRight' || e.key === 'ArrowUp') { e.preventDefault(); setIndex((i) => Math.min(marks.length - 1, (i ?? -1) + 1)); }
                    if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') { e.preventDefault(); setIndex((i) => Math.max(0, (i ?? 1) - 1)); }
                }}
                className="relative mx-4 mt-10 h-24 select-none outline-offset-8">
                <div className="absolute left-0 right-0 top-6 h-1 rounded" style={{ background: p.colors.text }} />
                {marks.map((v, i) => (
                    <button key={v} type="button" disabled={p.disabled} aria-label={`Place at ${markLabel(v)}`} onClick={() => setIndex(i)}
                        className="absolute top-0 flex -translate-x-1/2 flex-col items-center" style={{ left: `${pct(v)}%`, width: Math.max(28, Math.min(p.target, 600 / marks.length)), height: 64 }}>
                        <span className="mt-3 h-7 w-0.5" style={{ background: p.colors.text }} />
                        {i % labelEvery === 0 || i === marks.length - 1 ? <span className="mt-1 text-sm font-bold">{markLabel(v)}</span> : null}
                    </button>
                ))}
                {index !== null && (
                    <span aria-hidden className="pointer-events-none absolute top-0 size-8 -translate-x-1/2 rounded-full border-4 transition-[left] duration-200 motion-reduce:transition-none"
                        style={{ left: `${pct(marks[index]!)}%`, background: p.colors.primary, borderColor: p.colors.text }} />
                )}
            </div>
            <Check p={p} ready={index !== null} onClick={() => index !== null && p.onAnswer({ position: marks[index]! })} />
        </div>
    );
}

/** Fraction bar: tap parts to shade them. */
function FractionBars(p: P) {
    const n = p.q.denominator ?? 4;
    const [shaded, setShaded] = useState<boolean[]>([]);
    useEffect(() => setShaded(Array.from({ length: n }, () => false)), [p.q.uuid, n]);
    const count = shaded.filter(Boolean).length;
    return (
        <div>
            <div className="flex overflow-hidden border-4" style={{ borderRadius: p.radius, borderColor: p.colors.text }} role="group" aria-label={`Bar in ${n} equal parts, ${count} shaded`}>
                {shaded.map((on, i) => (
                    <button key={i} type="button" disabled={p.disabled} aria-pressed={on} aria-label={`Part ${i + 1} of ${n}`} onClick={() => setShaded((s) => s.map((x, j) => (j === i ? !x : x)))}
                        className="flex-1 border-r-2 transition-colors duration-200 last:border-r-0 motion-reduce:transition-none" style={{ height: p.little ? 96 : 72, borderColor: p.colors.text, background: on ? p.colors.primary : p.colors.surface }} />
                ))}
            </div>
            <p className="mt-2 font-bold" aria-live="polite">{count} of {n} shaded</p>
            <Check p={p} ready onClick={() => p.onAnswer({ shaded: count })} />
        </div>
    );
}
