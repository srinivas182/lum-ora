import { Link } from '@inertiajs/react';
import { LAB_MODELS, type LabModel, type Placement, type Scene, formatRand, ventureNumbers, type VenturePlan } from '@lumora/core';
import { worlds, type WorldKey } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import { api, type PortfolioProject, type PortfolioView } from '../lib/api';
import { useLocale, useT } from '../lib/i18n';
import View2D from './workbench/View2D';
import { DesignView } from './workbench/DesignPlayer';
import type { DesignDoc } from '@lumora/core';

const pick = (text: { en: string; zu?: string }, locale: string) => (locale === 'zu' && text.zu ? text.zu : text.en);

/**
 * Portfolio v1 (Sprint 10C, S10-6), shared by the learner's page and the
 * parent's child page: milestones, projects (build picture, lab results,
 * make photos/video/voice with the reflection), badges and avatar items.
 */
export default function PortfolioBody({ data, world, family = false }: { data: PortfolioView; world: WorldKey; family?: boolean }) {
    const t = useT();
    const locale = useLocale();
    const w = worlds[world];
    const m = data.milestones;
    const tiles: [string, number, string][] = [
        ['📘', m.topics_mastered, t('portfolio.m.topics')], ['🧩', m.challenges, t('portfolio.m.challenges')], ['🔬', m.labs, t('portfolio.m.labs')],
        ['🎨', m.makes, t('portfolio.m.makes')], ['⭐', m.skills_complete, t('portfolio.m.skills')], ['📅', m.learning_days, t('portfolio.m.days')],
    ];
    const card = { background: w.colors.surface, borderColor: w.colors.border };
    return (
        <div className="space-y-5">
            <section aria-labelledby="pf-milestones" className="rounded-[var(--lm-radius-lg,24px)] border p-5" style={card}>
                <h2 id="pf-milestones" className="font-display text-xl font-extrabold">{t('portfolio.milestones')}</h2>
                <ul className="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    {tiles.map(([icon, n, label]) => (
                        <li key={label} className="rounded-2xl p-3 text-center" style={{ background: w.colors.accentSoft }}>
                            <span aria-hidden className="text-xl">{icon}</span>
                            <p className="font-display text-2xl font-extrabold">{n}</p>
                            <p className="text-xs font-bold" style={{ color: w.colors.textMuted }}>{label}</p>
                        </li>
                    ))}
                </ul>
            </section>

            <section aria-labelledby="pf-projects" className="space-y-3">
                <h2 id="pf-projects" className="font-display text-xl font-extrabold">{t('portfolio.projects')}</h2>
                {data.projects.length === 0 ? (
                    <div className="rounded-[var(--lm-radius-lg,24px)] border p-5" style={card}>
                        <p style={{ color: w.colors.textMuted }}>{t('portfolio.projects.empty')}</p>
                        {!family && <Link href="/learn/build" className="mt-3 inline-block rounded-2xl px-4 py-2.5 font-display font-extrabold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{t('portfolio.projects.start')}</Link>}
                    </div>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2">
                        {data.projects.map((p) => <Project key={p.uuid} project={p} world={world} family={family} />)}
                    </div>
                )}
            </section>

            <section aria-labelledby="pf-badges" className="rounded-[var(--lm-radius-lg,24px)] border p-5" style={card}>
                <h2 id="pf-badges" className="font-display text-xl font-extrabold">{t('portfolio.badges')}</h2>
                {data.badges.length === 0 && <p className="mt-2" style={{ color: w.colors.textMuted }}>{t('portfolio.badges.empty')}</p>}
                <ul className="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {data.badges.map((b) => (
                        <li key={b.key} className="flex items-center gap-3 rounded-2xl p-3" style={{ background: w.colors.accentSoft }}>
                            <span aria-hidden className="grid h-12 w-12 shrink-0 place-items-center rounded-full bg-white text-2xl">{b.icon}</span>
                            <span><b className="block">{pick(b.title, locale)}</b><span className="text-sm" style={{ color: w.colors.textMuted }}>{pick(b.about, locale)}</span></span>
                        </li>
                    ))}
                </ul>
                {data.still_to_earn.length > 0 && (
                    <>
                        <h3 className="mt-5 font-bold" style={{ color: w.colors.textMuted }}>{t('portfolio.still')}</h3>
                        <ul className="mt-2 flex flex-wrap gap-2">
                            {data.still_to_earn.map((b) => (
                                <li key={b.key} title={pick(b.about, locale)} className="flex items-center gap-2 rounded-full border px-3 py-1.5 text-sm opacity-70" style={{ borderColor: w.colors.border }}>
                                    <span aria-hidden className="grayscale">{b.icon}</span>{pick(b.title, locale)}
                                </li>
                            ))}
                        </ul>
                    </>
                )}
                {data.avatar_items.length > 0 && (
                    <>
                        <h3 className="mt-5 font-bold" style={{ color: w.colors.textMuted }}>{t('portfolio.items')}</h3>
                        <p className="mt-1">{data.avatar_items.map((i) => i.name).join(' · ')}</p>
                    </>
                )}
            </section>
        </div>
    );
}

function Project({ project: p, world, family }: { project: PortfolioProject; world: WorldKey; family: boolean }) {
    const t = useT();
    const locale = useLocale();
    const w = worlds[world];
    const title = pick(p.title, locale);
    return (
        <article className="space-y-3 rounded-[var(--lm-radius-lg,24px)] border p-4" style={{ background: w.colors.surface, borderColor: w.colors.border }}>
            <header className="flex items-start justify-between gap-2">
                <div>
                    <p className="text-xs font-bold uppercase tracking-wide" style={{ color: w.colors.textMuted }}>{p.skill.icon} {t(`portfolio.kind.${p.engine}` as 'portfolio.kind.build')}</p>
                    <h3 className="font-display text-lg font-extrabold">{title}</h3>
                    <p className="text-sm" style={{ color: w.colors.textMuted }}>{pick(p.summary, locale)}{p.done_at ? ` · ${new Date(p.done_at).toLocaleDateString(locale === 'zu' ? 'zu-ZA' : 'en-ZA')}` : ''}</p>
                </div>
                {!family && <Link href={`/learn/build/${p.challenge}`} className="shrink-0 text-sm font-bold underline" style={{ color: w.colors.accentText }}>{t('portfolio.open')}</Link>}
            </header>

            {p.build?.scene != null && (
                <div aria-hidden className="pointer-events-none overflow-hidden rounded-2xl" tabIndex={-1}>
                    <View2D scene={p.build.scene as Scene} design={(p.build.design ?? []) as Placement[]} cursor={null} tool={null} weak={[]} testing={false} onCell={() => undefined} label={title} />
                </div>
            )}

            {p.code && (
                <pre className="max-h-64 overflow-auto rounded-2xl bg-slate-900 p-3 font-mono text-xs text-emerald-200">{p.code.program}</pre>
            )}
            {p.venture?.plan != null && <VentureSummary plan={p.venture.plan as VenturePlan} />}
            {p.design?.artboard && p.design.doc != null && (
                <div aria-hidden className="pointer-events-none mx-auto max-w-sm overflow-hidden rounded-2xl ring-1 ring-slate-200" tabIndex={-1}>
                    <DesignView artboard={p.design.artboard} doc={p.design.doc as DesignDoc} label={title} />
                </div>
            )}

            {p.lab && (
                <div className="space-y-2">
                    {p.lab.results.length > 0 && (
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead><tr className="text-left" style={{ color: w.colors.textMuted }}>{Object.keys(p.lab.results[0]!).map((k) => <th key={k} className="py-1 pr-3">{labLabel(t, p.lab!.model, k)}</th>)}</tr></thead>
                                <tbody>{p.lab.results.map((row, i) => <tr key={i}>{Object.entries(row).map(([k, v]) => <td key={k} className="py-1 pr-3">{typeof v === 'boolean' ? (v ? '✓' : '✗') : v}</td>)}</tr>)}</tbody>
                            </table>
                        </div>
                    )}
                    {p.lab.answer && <p><b>{t('portfolio.lab.found')}:</b> {pick(p.lab.answer as { en: string; zu?: string }, locale)}</p>}
                </div>
            )}

            {p.make && (
                <div className="space-y-2">
                    <div className="flex flex-wrap gap-2">
                        {p.make.evidence.map((e) => e.kind === 'photo'
                            ? <img key={e.uuid} src={e.url} alt={title} className="h-28 w-28 rounded-xl object-cover" loading="lazy" />
                            : e.kind === 'video'
                                ? <video key={e.uuid} src={e.url} poster={e.poster ?? undefined} controls preload="none" className="h-28 rounded-xl" aria-label={title} />
                                : <figure key={e.uuid} className="w-full"><figcaption className="text-sm font-bold">{t('workbench.make.voice')}</figcaption><audio src={e.url} controls preload="none" className="w-full" /></figure>)}
                    </div>
                    {p.make.reflection && <blockquote className="rounded-2xl p-3 text-sm" style={{ background: w.colors.accentSoft }}><b className="block">{t('portfolio.reflection')}</b>{p.make.reflection}</blockquote>}
                </div>
            )}
        </article>
    );
}

function labLabel(t: ReturnType<typeof useT>, model: string | null, key: string): string {
    const spec = model && model in LAB_MODELS ? LAB_MODELS[model as LabModel] : null;
    if (spec?.inputs.includes(key)) return t(`workbench.lab.var.${key}` as 'workbench.lab.var.length');
    if (spec?.outputs.some((o) => o.key === key)) return t(`workbench.lab.out.${key}` as 'workbench.lab.out.period');
    return key;
}

/** The child's portfolio on the parent's page (Sprint 10C): a summary that opens to the full portfolio. */
export function ParentPortfolioCard({ learnerUuid, name, world }: { learnerUuid: string; name: string; world: WorldKey }) {
    const t = useT();
    const [data, setData] = useState<PortfolioView | null>(null);
    const [open, setOpen] = useState(false);
    useEffect(() => {
        void api<{ data: PortfolioView }>('GET', `/api/v1/learners/${learnerUuid}/portfolio`).then((r) => setData(r.data)).catch(() => undefined);
    }, [learnerUuid]);
    if (!data) return null;
    return (
        <section className="space-y-3 rounded-3xl border border-lumora-line bg-white p-5" aria-label={t('portfolio.title', { name })}>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 className="font-display text-lg font-extrabold">{t('portfolio.title', { name })}</h3>
                    <p className="text-sm text-lumora-muted">{t('portfolio.parent.summary', { projects: data.projects.length, badges: data.badges.length })}</p>
                </div>
                <button type="button" aria-expanded={open} onClick={() => setOpen(!open)} className="rounded-2xl px-4 py-2 text-sm font-bold ring-1 ring-lumora-line">{t('portfolio.parent.view', { name })}</button>
            </div>
            {!open && data.badges.length > 0 && <p className="text-2xl" aria-hidden>{data.badges.slice(0, 8).map((b) => b.icon).join(' ')}</p>}
            {open && <PortfolioBody data={data} world={world} family />}
        </section>
    );
}

/** Sprint 23A: a passed venture plan in the portfolio. */
function VentureSummary({ plan }: { plan: VenturePlan }) {
    const t = useT();
    const n = ventureNumbers(plan);
    return (
        <div className="space-y-1 rounded-2xl bg-amber-50 p-3 text-sm">
            {plan.idea?.name && <p className="font-display text-lg font-extrabold">💡 {plan.idea.name}</p>}
            {plan.idea?.problem && <p><b>{t('venture.idea.problem')}:</b> {plan.idea.problem}</p>}
            {plan.idea?.solution && <p><b>{t('venture.idea.solution')}:</b> {plan.idea.solution}</p>}
            {plan.customer?.who && <p><b>{t('venture.customer.who')}</b> {plan.customer.who}</p>}
            {n.profit_cents !== null && <p>💰 {t('venture.n.profit')}: <b>{formatRand(n.profit_cents)}</b>{n.margin !== null ? ` · ${t('venture.n.margin')} ${n.margin}%` : ''}{n.breakeven !== null && plan.price?.units != null ? ` · ${t('venture.n.breakeven')} ${t('venture.n.perMonth', { n: n.breakeven })}` : ''}</p>}
            {plan.pitch && <p className="italic">📣 “{plan.pitch}”</p>}
        </div>
    );
}
