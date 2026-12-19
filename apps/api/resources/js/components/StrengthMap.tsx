import { compassPoint, compassPolygon, sparkStyle, topArea } from '@lumora/core';
import { worlds, type WorldKey } from '@lumora/tokens';
import { useEffect, useRef, useState } from 'react';
import { api, type SparkAnswer, type SparkCardsView, type StrengthArea, type StrengthMapView } from '../lib/api';
import { useLocale, useT } from '../lib/i18n';
import { speak } from '../lib/speech';
import { Lumi } from './ui';

/**
 * The Strength Map for each world (Sprint 7C, spec §4.3), the same as the app:
 * sparks for Sunny Clay, a map of six regions for Sunrise Trail and a compass
 * for The Studio. No numbers under 14 (S7-3). Every area has "Why this?":
 * the evidence itself, in plain words.
 */
export function StrengthMap({ map, world, parent = false }: { map: StrengthMapView; world: WorldKey; parent?: boolean }) {
    const [open, setOpen] = useState<StrengthArea | null>(null);
    const t = useT();
    const locale = useLocale();
    const w = worlds[world];
    const top = topArea(map.areas);
    const view = parent ? (map.numbers ? 'compass' : 'map') : world === 'little' ? 'sparks' : world === 'rising' ? 'map' : 'compass';
    return (
        <div className="space-y-4">
            {!parent && (
                <div className="flex items-center gap-4 rounded-3xl border p-4" style={{ background: w.colors.surface, borderColor: w.colors.border }}>
                    <Lumi size={world === 'little' ? 72 : 56} mood={top ? 'celebrating' : 'thinking'} />
                    <p className="flex-1 font-display text-lg font-extrabold">{top ? top.says : t('strengths.empty')}</p>
                    {world === 'little' && <button type="button" className="rounded-full border px-4 py-3 text-lg font-bold" style={{ borderColor: w.colors.border }} onClick={() => speak(top ? top.says : t('strengths.empty'), locale)}>🔊</button>}
                </div>
            )}
            {view === 'sparks' && <Sparks areas={map.areas} onOpen={(a) => { speak(`${a.name}. ${a.says}`, locale); setOpen(a); }} />}
            {view === 'map' && <Regions areas={map.areas} world={world} onOpen={setOpen} />}
            {view === 'compass' && <Compass map={map} world={world} onOpen={setOpen} />}
            {open && <AreaPanel area={open} world={world} onClose={() => setOpen(null)} />}
        </div>
    );
}

function Sparks({ areas, onOpen }: { areas: StrengthArea[]; onOpen: (a: StrengthArea) => void }) {
    return (
        <ul className="grid grid-cols-3 gap-4" aria-label="My sparks">
            {areas.map((a) => {
                const s = sparkStyle(a.glow);
                return (
                    <li key={a.key}>
                        <button type="button" onClick={() => onOpen(a)} aria-label={`${a.name}. ${a.says}`}
                            className="flex aspect-square w-full items-center justify-center rounded-full transition-transform"
                            style={{ background: `${a.colour}${a.glow === 0 ? '22' : '44'}`, boxShadow: s.rays ? `0 0 ${s.rays * 4}px ${a.colour}` : 'none', opacity: s.opacity }}>
                            <span aria-hidden style={{ fontSize: `${3.2 * s.scale}rem` }}>{a.icon}</span>
                        </button>
                    </li>
                );
            })}
        </ul>
    );
}

function Regions({ areas, world, onOpen }: { areas: StrengthArea[]; world: WorldKey; onOpen: (a: StrengthArea) => void }) {
    const w = worlds[world];
    return (
        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3" aria-label="My Strength Map">
            {areas.map((a, i) => (
                <li key={a.key}>
                    <button type="button" onClick={() => onOpen(a)}
                        className="flex h-full min-h-[8.5rem] w-full flex-col items-start gap-1 border p-4 text-left"
                        style={{ background: `${a.colour}${['10', '26', '40', '66'][a.glow]}`, borderColor: a.glow ? a.colour : w.colors.border,
                            borderRadius: i % 2 ? '28px 12px 28px 12px' : '12px 28px 12px 28px', borderStyle: a.confidence === 'low' ? 'dashed' : 'solid', borderWidth: 2 }}>
                        <span aria-hidden className="text-3xl">{a.icon}</span>
                        <span className="font-display text-lg font-extrabold">{a.name}</span>
                        <span className="text-sm" style={{ color: w.colors.textMuted }}>{a.says}</span>
                    </button>
                </li>
            ))}
        </ul>
    );
}

function Compass({ map, world, onOpen }: { map: StrengthMapView; world: WorldKey; onOpen: (a: StrengthArea) => void }) {
    const t = useT();
    const w = worlds[world];
    const [month, setMonth] = useState<string | null>(null);
    const R = 120;
    const C = { x: 160, y: 150 };
    const n = map.areas.length;
    const past = month ? map.history.find((h) => h.month === month) : null;
    return (
        <div className="grid gap-4 md:grid-cols-[22rem_1fr]">
            <figure className="border p-3" style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg }}>
                <svg viewBox="0 0 320 300" role="img" aria-label={t('strengths.title')} className="w-full">
                    {[0.25, 0.5, 0.75, 1].map((r) => <polygon key={r} points={Array.from({ length: n }, (_, i) => { const p = compassPoint(i, n, r, R, C); return `${p.x},${p.y}`; }).join(' ')} fill="none" stroke={w.colors.border} />)}
                    {map.areas.map((a, i) => {
                        const end = compassPoint(i, n, 1, R, C);
                        const label = compassPoint(i, n, 1.17, R, C);
                        return (
                            <g key={a.key}>
                                <line x1={C.x} y1={C.y} x2={end.x} y2={end.y} stroke={a.colour} strokeWidth={2} strokeDasharray={a.confidence === 'low' ? '4 4' : undefined} />
                                <text x={label.x} y={label.y} textAnchor="middle" dominantBaseline="middle" fontSize={18}>{a.icon}</text>
                            </g>
                        );
                    })}
                    {past ? (
                        <polygon points={compassPolygon(map.areas.map((a) => ((past.areas[a.key]?.glow ?? 0) / 3) * 2 - 1), R, C)} fill={`${w.colors.textMuted}33`} stroke={w.colors.textMuted} strokeDasharray="5 4" />
                    ) : (
                        <>
                            <polygon points={compassPolygon(map.areas.map((a) => a.interest), R, C)} fill={`${w.colors.primary}33`} stroke={w.colors.primary} strokeWidth={2} />
                            <polygon points={compassPolygon(map.areas.map((a) => a.ability), R, C)} fill={`${w.colors.accent}22`} stroke={w.colors.accent} strokeWidth={2} />
                        </>
                    )}
                </svg>
                <figcaption className="flex flex-wrap gap-3 text-sm font-bold">
                    <span style={{ color: w.colors.primary }}>■ {t('strengths.interest')}</span>
                    <span style={{ color: w.colors.accent }}>■ {t('strengths.ability')}</span>
                    <span className="w-full text-xs font-normal" style={{ color: w.colors.textMuted }}>{t('strengths.legend')}</span>
                </figcaption>
                {map.history.length > 0 && (
                    <div className="mt-3">
                        <p className="text-sm font-bold">{t('strengths.changed')}</p>
                        <div className="mt-1 flex flex-wrap gap-1" role="radiogroup" aria-label={t('strengths.changed')}>
                            {map.history.map((h) => (
                                <button key={h.month} type="button" role="radio" aria-checked={month === h.month} onClick={() => setMonth(h.month)} className="rounded-full border px-3 py-1 text-sm" style={{ borderColor: w.colors.border, background: month === h.month ? w.colors.accentSoft : undefined }}>{h.month}</button>
                            ))}
                            <button type="button" role="radio" aria-checked={month === null} onClick={() => setMonth(null)} className="rounded-full border px-3 py-1 text-sm font-bold" style={{ borderColor: w.colors.border, background: month === null ? w.colors.accentSoft : undefined }}>{t('strengths.now')}</button>
                        </div>
                    </div>
                )}
            </figure>
            <ul className="space-y-2">
                {map.areas.map((a) => (
                    <li key={a.key}>
                        <button type="button" onClick={() => onOpen(a)} className="w-full border p-3 text-left" style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.md, borderStyle: a.confidence === 'low' ? 'dashed' : 'solid' }}>
                            <span className="flex items-center gap-2 font-display font-extrabold"><span aria-hidden>{a.icon}</span>{a.name}
                                <span className="ml-auto text-xs font-bold" style={{ color: w.colors.textMuted }}>{t(`strengths.confidence.${a.confidence}`)}</span></span>
                            {map.numbers && (
                                <span className="mt-2 grid grid-cols-2 gap-3 text-xs" aria-hidden>
                                    <Bar label={t('strengths.interest')} value={a.interest} colour={w.colors.primary} />
                                    <Bar label={t('strengths.ability')} value={a.ability} colour={w.colors.accent} />
                                </span>
                            )}
                            <span className="mt-1 block text-sm" style={{ color: w.colors.textMuted }}>{a.says}</span>
                        </button>
                    </li>
                ))}
            </ul>
        </div>
    );
}

function Bar({ label, value, colour }: { label: string; value: number | null; colour: string }) {
    const pct = value === null ? 0 : Math.round(((value + 1) / 2) * 100);
    return (
        <span>
            <span className="font-bold">{label}</span>
            <span className="mt-1 block h-2 rounded-full bg-black/5"><span className="block h-2 rounded-full" style={{ width: `${pct}%`, background: colour }} /></span>
        </span>
    );
}

function AreaPanel({ area, world, onClose }: { area: StrengthArea; world: WorldKey; onClose: () => void }) {
    const t = useT();
    const w = worlds[world];
    const close = useRef<HTMLButtonElement>(null);
    useEffect(() => { close.current?.focus(); const k = (e: KeyboardEvent) => e.key === 'Escape' && onClose(); window.addEventListener('keydown', k); return () => window.removeEventListener('keydown', k); }, [onClose]);
    return (
        <div role="dialog" aria-modal="true" aria-label={area.name} className="fixed inset-0 z-50 flex items-end justify-center bg-black/40 p-0 sm:items-center sm:p-4" onClick={onClose}>
            <div className="w-full max-w-lg space-y-3 p-6" style={{ background: w.colors.surface, borderRadius: `${w.radius.lg}px ${w.radius.lg}px 0 0` }} onClick={(e) => e.stopPropagation()}>
                <div className="flex items-center gap-3">
                    <span aria-hidden className="flex h-12 w-12 items-center justify-center rounded-2xl text-2xl" style={{ background: `${area.colour}33` }}>{area.icon}</span>
                    <div className="flex-1">
                        <h2 className="font-display text-xl font-extrabold">{area.name}</h2>
                        <p className="text-sm" style={{ color: w.colors.textMuted }}>{area.description}</p>
                    </div>
                    <button ref={close} type="button" onClick={onClose} className="rounded-full border px-3 py-2 font-bold" style={{ borderColor: w.colors.border }}>{t('strengths.close')}</button>
                </div>
                <p className="font-bold">{area.says}</p>
                {world !== 'little' && <p className="text-sm font-bold" style={{ color: w.colors.textMuted }}>{t(`strengths.confidence.${area.confidence}`)}</p>}
                <div>
                    <h3 className="font-display font-extrabold">{t('strengths.why')}</h3>
                    {area.why.length === 0 ? <p>{t('strengths.why.none')}</p> : (
                        <ul className="mt-1 list-disc space-y-1 pl-5">{area.why.map((e, i) => <li key={i}>{e.note}</li>)}</ul>
                    )}
                </div>
                <div className="rounded-2xl p-3" style={{ background: w.colors.accentSoft }}>
                    <h3 className="font-display font-extrabold">{t('strengths.try')}</h3>
                    <p>{area.explore}</p>
                </div>
            </div>
        </div>
    );
}

/** The parent's view of a child's map (Sprint 7C): the same map with every reason, and a reset. */
export function ParentStrengthCard({ learnerUuid, name, world }: { learnerUuid: string; name: string; world: WorldKey }) {
    const t = useT();
    const locale = useLocale();
    const [map, setMap] = useState<StrengthMapView | null>(null);
    const load = () => { void api<{ data: StrengthMapView }>('GET', `/api/v1/learners/${learnerUuid}/strength-map?lang=${locale}`).then((r) => setMap(r.data)).catch(() => undefined); };
    useEffect(load, [learnerUuid, locale]);
    if (!map) return null;
    return (
        <section className="space-y-3 rounded-3xl border border-lumora-line bg-white p-5" aria-label={t('parent.strengths.title', { name })}>
            <div className="flex flex-wrap items-start gap-2">
                <div className="flex-1">
                    <h3 className="font-display text-lg font-extrabold">{t('parent.strengths.title', { name })}</h3>
                    <p className="text-sm text-lumora-muted">{t('parent.strengths.body', { name })}</p>
                </div>
                {map.can_reset && map.evidence_count > 0 && (
                    <button type="button" className="text-sm font-bold underline" onClick={() => {
                        if (window.confirm(t('parent.strengths.reset.confirm', { name }))) void api('DELETE', `/api/v1/learners/${learnerUuid}/strength-map`).then(load);
                    }}>{t('parent.strengths.reset')}</button>
                )}
            </div>
            {map.evidence_count === 0 ? <p className="font-bold">{t('parent.strengths.empty', { name })}</p> : <StrengthMap map={map} world={world} parent />}
        </section>
    );
}

/** Spark Cards for the parent of a child aged 1–7 (Sprint 7D), the same as the app. */
export function SparkCards({ learnerUuid, name }: { learnerUuid: string; name: string }) {
    const t = useT();
    const locale = useLocale();
    const [view, setView] = useState<SparkCardsView | null>(null);
    const [changing, setChanging] = useState<string | null>(null);
    useEffect(() => { void api<{ data: SparkCardsView }>('GET', `/api/v1/learners/${learnerUuid}/spark-cards?lang=${locale}`).then((r) => setView(r.data)).catch(() => undefined); }, [learnerUuid, locale]);
    if (!view?.eligible || view.cards.length === 0) return null;
    const answer = (uuid: string, a: SparkAnswer) => {
        setView({ ...view, cards: view.cards.map((c) => (c.uuid === uuid ? { ...c, answer: a } : c)) });
        setChanging(null);
        void api<{ data: { noticed: SparkCardsView['noticed'] } }>('POST', `/api/v1/learners/${learnerUuid}/spark-cards/${uuid}?lang=${locale}`, { answer: a, channel: 'web' })
            .then((r) => setView((v) => (v ? { ...v, noticed: r.data.noticed } : v))).catch(() => undefined);
    };
    const allDone = view.cards.every((c) => c.answer !== null);
    return (
        <section id="sparks" className="space-y-3 rounded-3xl border border-lumora-line bg-white p-5" aria-label={t('sparks.title')}>
            <h3 className="font-display text-lg font-extrabold">✨ {t('sparks.title')}</h3>
            <p className="text-sm text-lumora-muted">{t('sparks.body', { name })}</p>
            <ul className="space-y-3">
                {view.cards.map((c) => (
                    <li key={c.uuid} className="flex flex-wrap items-center gap-3 rounded-2xl bg-lumora-canvas p-3">
                        <span aria-hidden className="text-3xl">{c.icon}</span>
                        <span className="min-w-[12rem] flex-1 font-bold">{c.question}</span>
                        {c.answer !== null && changing !== c.uuid ? (
                            <span className="flex items-center gap-2 text-sm font-bold">
                                {c.answer === 'yes' ? `✓ ${t('sparks.yes')}` : c.answer === 'no' ? t('sparks.no') : t('sparks.unsure')}
                                <button type="button" className="underline" onClick={() => setChanging(c.uuid)}>{t('sparks.change')}</button>
                            </span>
                        ) : (
                            <span className="flex gap-2">
                                <button type="button" onClick={() => answer(c.uuid, 'yes')} className="min-h-11 rounded-xl bg-lumora-charcoal px-4 font-bold text-white">{t('sparks.yes')}</button>
                                <button type="button" onClick={() => answer(c.uuid, 'no')} className="min-h-11 rounded-xl border border-lumora-line bg-white px-4 font-bold">{t('sparks.no')}</button>
                                <button type="button" onClick={() => answer(c.uuid, 'not_sure')} className="min-h-11 rounded-xl px-3 text-sm font-bold underline">{t('sparks.unsure')}</button>
                            </span>
                        )}
                    </li>
                ))}
            </ul>
            {allDone && <p className="font-bold">{t('sparks.thanks')}</p>}
            {view.noticed.length > 0 && (
                <div>
                    <h4 className="font-display font-extrabold">{t('sparks.noticed')}</h4>
                    <ul className="mt-1 flex flex-wrap gap-2">
                        {view.noticed.map((n) => <li key={n.text} className="rounded-full bg-lumora-canvas px-3 py-1 text-sm"><span aria-hidden>{n.icon}</span> {n.text}{n.times > 1 ? ` · ${t('sparks.times', { n: n.times })}` : ''}</li>)}
                    </ul>
                </div>
            )}
        </section>
    );
}
