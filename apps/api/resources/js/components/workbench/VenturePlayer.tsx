import { router } from '@inertiajs/react';
import { blankVenture, checkVenture, formatRand, VENTURE_LIMITS, ventureNumbers, ventureVars, words, type VentureCheck, type VenturePlan, type VentureScene, type VentureSection, type VentureTest } from '@lumora/core';
import { worlds, type WorldKey } from '@lumora/tokens';
import { useEffect, useMemo, useRef, useState } from 'react';
import { api, messageOf, type ChallengeTestReply, type ChallengeView, type VentureFeedbackReply, type WorkbenchResult } from '../../lib/api';
import { useT } from '../../lib/i18n';
import type { StringKey } from '@lumora/i18n';
import { celebrate } from '../Celebration';

const STEP_ICON: Record<VentureSection, string> = { idea: '💡', customer: '🧑‍🤝‍🧑', price: '💰', pitch: '📣' };

/** The numbers panel (also used read-only in the portfolio). */
export function VentureNumbers({ plan, world }: { plan: VenturePlan; world: WorldKey }) {
    const t = useT();
    const w = worlds[world];
    const n = ventureNumbers(plan);
    const tile = (label: string, value: string, bad = false) => (
        <div className="rounded-xl p-3" style={{ background: bad ? '#FEE4E2' : w.colors.accentSoft }}>
            <p className="text-xs font-bold" style={{ color: w.colors.textMuted }}>{label}</p>
            <p className="font-display text-xl font-extrabold" style={{ color: bad ? '#B42318' : w.colors.text }}>{value}</p>
        </div>
    );
    return (
        <div className="grid grid-cols-2 gap-2">
            {tile(t('venture.n.profit'), formatRand(n.profit_cents), (n.profit_cents ?? 0) < 0)}
            {tile(t('venture.n.margin'), n.margin === null ? '—' : `${n.margin}%`, (n.margin ?? 0) < 0)}
            {tile(t('venture.n.breakeven'), n.breakeven === null ? '—' : t('venture.n.perMonth', { n: n.breakeven }))}
            {tile((n.monthly_cents ?? 0) < 0 ? t('venture.n.loss') : t('venture.n.monthly'), formatRand(n.monthly_cents), (n.monthly_cents ?? 0) < 0)}
        </div>
    );
}

/** A check's message in the learner's language, with money in rand. */
export function useVentureMessage() {
    const t = useT();
    return (ch: VentureCheck) => {
        const vars = ventureVars(ch);
        if (typeof vars.part === 'string') vars.part = t(`venture.part.${vars.part}` as StringKey);
        return t(ch.message as StringKey, vars);
    };
}

/**
 * Venture builder player (Sprint 23A), the same as the app: idea → customer →
 * price → pitch, a live numbers panel and checks from @lumora/core, Lum's
 * feedback on a step, then "Check my plan" on the server.
 */
export function VenturePlayer({ c, learnerUuid, world }: { c: ChallengeView; learnerUuid: string; world: WorldKey }) {
    const t = useT();
    const msg = useVentureMessage();
    const w = worlds[world];
    const scene = c.scene as unknown as VentureScene;
    const tests = c.tests as unknown as VentureTest[];
    const sections = scene.sections?.length ? scene.sections : (['idea'] as VentureSection[]);
    const [plan, setPlan] = useState<VenturePlan>(() => ({ ...blankVenture(), ...((c.attempt?.design ?? c.start ?? {}) as unknown as Partial<VenturePlan>) }));
    const [tab, setTab] = useState<VentureSection>(sections[0] as VentureSection);
    const [result, setResult] = useState<WorkbenchResult | null>(c.attempt?.result ?? null);
    const [reply, setReply] = useState<ChallengeTestReply | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [lum, setLum] = useState<{ busy: boolean; reply: VentureFeedbackReply | null }>({ busy: false, reply: null });
    const [hints, setHints] = useState<Set<number>>(new Set());
    const [attempt, setAttempt] = useState<string | null>(c.attempt?.uuid ?? null);
    const starting = useRef<Promise<string | null> | null>(null);
    const timer = useRef<number | null>(null);
    const live = useMemo(() => checkVenture(scene, plan, tests), [scene, plan, tests]);
    const box = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    const input = 'mt-1 block w-full rounded-xl border px-3 py-2 text-base font-normal';

    const ensure = async (): Promise<string | null> => {
        if (attempt || !c.can_build) return attempt;
        starting.current ??= api<{ data: { uuid: string } }>('POST', `/api/v1/learners/${learnerUuid}/challenges/${c.uuid}/attempts`).then((r) => { setAttempt(r.data.uuid); return r.data.uuid; });
        return starting.current;
    };
    const update = (next: VenturePlan) => {
        if (!c.can_build) return;
        setPlan(next);
        setResult(null);
        if (timer.current) window.clearTimeout(timer.current);
        timer.current = window.setTimeout(() => {
            void ensure().then((id) => (id ? api('PUT', `/api/v1/learners/${learnerUuid}/challenge-attempts/${id}`, { design: next }) : null)).then(() => setError(null)).catch((e) => setError(messageOf(e)));
        }, 800);
    };
    useEffect(() => () => { if (timer.current) window.clearTimeout(timer.current); }, []);
    const set = <K extends keyof VenturePlan>(k: K, v: VenturePlan[K]) => update({ ...plan, [k]: v });
    // Number fields keep what was typed ("4." or "4,5") and store the value it means.
    const [raw, setRaw] = useState<Record<'cost' | 'price' | 'fixed' | 'units', string>>(() => ({ cost: String(plan.price.cost ?? ''), price: String(plan.price.price ?? ''), fixed: String(plan.price.fixed ?? ''), units: String(plan.price.units ?? '') }));
    const typeNumber = (k: 'cost' | 'price' | 'fixed' | 'units', v: string) => {
        const clean = k === 'units' ? v.replace(/[^\d]/g, '') : v.replace(/[^\d.,]/g, '');
        setRaw({ ...raw, [k]: clean });
        const n = Number(clean.replace(',', '.'));
        const value = clean.trim() === '' || !Number.isFinite(n) ? null : k === 'units' ? Math.min(VENTURE_LIMITS.units, Math.trunc(n)) : Math.min(VENTURE_LIMITS.money, Math.round(n * 100) / 100);
        set('price', { ...plan.price, [k]: value });
    };

    const check = async () => {
        setBusy(true);
        setError(null);
        try {
            const id = await ensure();
            if (!id) return;
            const r = await api<{ data: ChallengeTestReply }>('POST', `/api/v1/learners/${learnerUuid}/challenge-attempts/${id}/test`, { design: plan });
            celebrate(r.data.celebrate);
            setResult(r.data.result);
            setReply(r.data);
        } catch (e) {
            setError(messageOf(e));
        } finally {
            setBusy(false);
        }
    };
    const askLum = async () => {
        setLum({ busy: true, reply: null });
        try {
            const id = await ensure();
            if (!id) return;
            const r = await api<{ data: VentureFeedbackReply }>('POST', `/api/v1/learners/${learnerUuid}/challenge-attempts/${id}/venture-feedback`, { section: tab, design: plan });
            setLum({ busy: false, reply: r.data });
        } catch (e) {
            setLum({ busy: false, reply: { available: false, reason: 'error', message: messageOf(e), feedback: null, remaining: null } });
        }
    };
    const showLum = c.can_build && c.coach?.reason !== 'offline' && c.coach?.reason !== 'consent' && c.coach?.reason !== 'off';

    return (
        <div className="grid gap-4 lg:grid-cols-[1fr_22rem]">
            <div className="space-y-3">
                <div role="tablist" aria-label={c.title} className="flex flex-wrap gap-2">
                    {sections.map((s, i) => (
                        <button key={s} type="button" role="tab" aria-selected={tab === s} onClick={() => { setTab(s); setLum({ busy: false, reply: null }); }}
                            className="rounded-full border px-4 py-2 font-bold" style={{ borderColor: tab === s ? w.colors.primary : w.colors.border, background: tab === s ? w.colors.primary : w.colors.surface, color: tab === s ? w.colors.onPrimary : w.colors.text }}>
                            {i + 1}. {STEP_ICON[s]} {t(`venture.step.${s}` as StringKey)}
                        </button>
                    ))}
                </div>
                <section className="space-y-3 border p-4" style={box} role="tabpanel">
                    {tab === 'idea' && (
                        <>
                            <label className="block text-sm font-bold">{t('venture.idea.name')}<input className={input} style={{ borderColor: w.colors.border }} maxLength={VENTURE_LIMITS.name} disabled={!c.can_build} value={plan.idea.name} onChange={(e) => set('idea', { ...plan.idea, name: e.target.value })} /></label>
                            <label className="block text-sm font-bold">{t('venture.idea.problem')}<textarea rows={3} className={input} style={{ borderColor: w.colors.border }} maxLength={VENTURE_LIMITS.text} disabled={!c.can_build} value={plan.idea.problem} onChange={(e) => set('idea', { ...plan.idea, problem: e.target.value })} /></label>
                            <label className="block text-sm font-bold">{t('venture.idea.solution')}<textarea rows={3} className={input} style={{ borderColor: w.colors.border }} maxLength={VENTURE_LIMITS.text} disabled={!c.can_build} value={plan.idea.solution} onChange={(e) => set('idea', { ...plan.idea, solution: e.target.value })} /></label>
                        </>
                    )}
                    {tab === 'customer' && (
                        <>
                            <label className="block text-sm font-bold">{t('venture.customer.who')}<input className={input} style={{ borderColor: w.colors.border }} maxLength={VENTURE_LIMITS.text} disabled={!c.can_build} value={plan.customer.who} onChange={(e) => set('customer', { ...plan.customer, who: e.target.value })} /></label>
                            <label className="block text-sm font-bold">{t('venture.customer.where')}<input className={input} style={{ borderColor: w.colors.border }} maxLength={VENTURE_LIMITS.text} disabled={!c.can_build} value={plan.customer.where} onChange={(e) => set('customer', { ...plan.customer, where: e.target.value })} /></label>
                            <p className="text-sm font-bold">{t('venture.customer.notes')}</p>
                            {plan.customer.notes.map((n, i) => (
                                <div key={i} className="grid gap-2 rounded-xl p-3 sm:grid-cols-[12rem_1fr_auto] sm:items-end" style={{ background: w.colors.accentSoft }}>
                                    <label className="text-xs font-bold">{t('venture.customer.person')}<input className={input} style={{ borderColor: w.colors.border }} maxLength={VENTURE_LIMITS.person} disabled={!c.can_build} value={n.person} onChange={(e) => set('customer', { ...plan.customer, notes: plan.customer.notes.map((x, j) => (j === i ? { ...x, person: e.target.value } : x)) })} /></label>
                                    <label className="text-xs font-bold">{t('venture.customer.said')}<input className={input} style={{ borderColor: w.colors.border }} maxLength={VENTURE_LIMITS.said} disabled={!c.can_build} value={n.said} onChange={(e) => set('customer', { ...plan.customer, notes: plan.customer.notes.map((x, j) => (j === i ? { ...x, said: e.target.value } : x)) })} /></label>
                                    {c.can_build && <button type="button" className="pb-2 text-sm font-bold underline" onClick={() => set('customer', { ...plan.customer, notes: plan.customer.notes.filter((_, j) => j !== i) })}>{t('venture.customer.remove')}</button>}
                                </div>
                            ))}
                            {c.can_build && plan.customer.notes.length < VENTURE_LIMITS.notes && <button type="button" className="rounded-full border px-4 py-2 text-sm font-bold" style={{ borderColor: w.colors.border }} onClick={() => set('customer', { ...plan.customer, notes: [...plan.customer.notes, { person: '', said: '' }] })}>+ {t('venture.customer.add')}</button>}
                        </>
                    )}
                    {tab === 'price' && (
                        <div className="grid gap-3 sm:grid-cols-2">
                            {(['cost', 'price', 'fixed'] as const).map((k) => (
                                <label key={k} className="block text-sm font-bold">{t(`venture.price.${k}`)}<input inputMode="decimal" className={input} style={{ borderColor: w.colors.border }} disabled={!c.can_build} value={raw[k]} onChange={(e) => typeNumber(k, e.target.value)} /></label>
                            ))}
                            <label className="block text-sm font-bold">{t('venture.price.units')}<input inputMode="numeric" className={input} style={{ borderColor: w.colors.border }} disabled={!c.can_build} value={raw.units} onChange={(e) => typeNumber('units', e.target.value)} /></label>
                        </div>
                    )}
                    {tab === 'pitch' && (
                        <label className="block text-sm font-bold">{t('venture.pitch.label')}
                            <textarea rows={8} className={input} style={{ borderColor: w.colors.border }} maxLength={VENTURE_LIMITS.pitch} disabled={!c.can_build} value={plan.pitch} onChange={(e) => set('pitch', e.target.value)} />
                            <span className="mt-1 block text-xs" style={{ color: w.colors.textMuted }}>{t('venture.pitch.words', { n: words(plan.pitch) })}</span>
                        </label>
                    )}
                    <p className="text-xs" style={{ color: w.colors.textMuted }}>🔒 {t('venture.safety')}</p>
                    {error && <p role="alert" className="rounded-xl bg-red-50 p-3 text-sm font-semibold text-red-800">{error}</p>}
                </section>
                {showLum && (
                    <section className="space-y-2 border p-4" style={box} aria-live="polite">
                        <button type="button" disabled={lum.busy} onClick={() => void askLum()} className="rounded-full border px-4 py-2 font-bold disabled:opacity-50" style={{ borderColor: w.colors.primary, color: w.colors.accentText }}>
                            ✨ {lum.busy ? t('venture.lum.thinking') : t('venture.lum')}
                        </button>
                        {lum.reply?.feedback && (
                            <div className="rounded-xl p-3" style={{ background: w.colors.accentSoft }}>
                                <p className="text-sm font-bold">{t('venture.lum.title')}</p>
                                <p className="whitespace-pre-line text-sm">{lum.reply.feedback}</p>
                                {lum.reply.remaining !== null && <p className="mt-1 text-xs" style={{ color: w.colors.textMuted }}>{t('venture.lum.left', { n: lum.reply.remaining })}</p>}
                            </div>
                        )}
                        {lum.reply && !lum.reply.available && <p className="text-sm">{lum.reply.message}</p>}
                        <p className="text-xs" style={{ color: w.colors.textMuted }}>{t('venture.lum.note')}</p>
                    </section>
                )}
            </div>
            <aside className="space-y-3">
                {sections.includes('price') && (
                    <section className="space-y-2 border p-4" style={box} aria-live="polite">
                        <h2 className="font-display text-xl font-extrabold">{t('venture.numbers')}</h2>
                        <VentureNumbers plan={plan} world={world} />
                    </section>
                )}
                <section className="space-y-2 border p-4" style={box} aria-live="polite">
                    <h2 className="font-display text-xl font-extrabold">{t('venture.live')}</h2>
                    <ul className="space-y-1 text-sm">{live.checks.map((ch, i) => <li key={`${ch.key}${i}`}>{ch.passed ? '✅' : '⚠️'} {msg(ch)}</li>)}</ul>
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
                {c.can_build && <button type="button" disabled={busy} onClick={() => void check()} className="w-full px-4 py-3 font-display text-lg font-extrabold disabled:opacity-50"
                    style={{ background: w.colors.primary, color: w.colors.onPrimary, borderRadius: w.radius.md, minHeight: w.touchTarget + 8 }}>📋 {t('venture.check')}</button>}
                {result && !busy && (
                    <section className="space-y-2 border p-4" style={{ ...box, borderColor: result.passed ? '#2E9E5B' : w.colors.border }} aria-live="polite">
                        <p className="font-display text-xl font-extrabold">{result.passed ? `🎉 ${t('workbench.pass.title')}` : t('workbench.notyet')}</p>
                        {!result.passed && <ul className="space-y-1 text-sm">{(result.checks as unknown as VentureCheck[]).filter((x) => !x.passed).map((ch, i) => <li key={i}>⚠️ {msg(ch)}</li>)}</ul>}
                        {result.passed && (reply?.next ?? c.next) && <button type="button" onClick={() => router.visit(`/learn/build/${reply?.next ?? c.next}`)} className="w-full px-4 py-3 font-bold" style={{ background: w.colors.primary, color: w.colors.onPrimary, borderRadius: w.radius.md }}>{t('workbench.next')} →</button>}
                    </section>
                )}
            </aside>
        </div>
    );
}
