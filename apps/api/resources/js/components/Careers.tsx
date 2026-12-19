import { Link } from '@inertiajs/react';
import { careerSpeech, nqfLabel, whyLines } from '@lumora/core';
import { worlds, type WorldKey } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import { api, type CareerCard, type CareerHelper, type CareersOverview } from '../lib/api';
import { useLocale, useT } from '../lib/i18n';
import { speak } from '../lib/speech';

/**
 * Careers in Explore (Sprint 8C), the same as the app:
 * - 1–7: "People who help us", tap to hear (no matching, S8-2);
 * - 8–13 and 14–18: matches across at least three areas with "Why this?",
 *   saved careers and a link to browse every career (S8-3).
 */
export function CareersSection({ learnerUuid, world }: { learnerUuid: string; world: WorldKey }) {
    const t = useT();
    const locale = useLocale();
    const w = worlds[world];
    const [data, setData] = useState<CareersOverview | null>(null);
    useEffect(() => {
        void api<{ data: CareersOverview }>('GET', `/api/v1/learners/${learnerUuid}/careers?lang=${locale}`).then((r) => setData(r.data)).catch(() => undefined);
    }, [learnerUuid, locale]);
    if (!data) return null;

    if (data.world === 'little') {
        if (data.helpers.length === 0) return null;
        return (
            <section aria-label={t('careers.helpers')} className="space-y-3">
                <h2 className="font-display text-2xl font-extrabold">{t('careers.helpers')}</h2>
                <p className="font-bold" style={{ color: w.colors.textMuted }}>{t('careers.helpers.body')}</p>
                <ul className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    {data.helpers.map((h) => <li key={h.slug}><HelperTile h={h} world={world} /></li>)}
                </ul>
            </section>
        );
    }

    const toggle = (c: CareerCard) => {
        const on = !c.saved;
        void api(on ? 'POST' : 'DELETE', `/api/v1/learners/${learnerUuid}/careers/${c.slug}/save`).then(() => {
            setData((d) => d && {
                ...d,
                matches: d.matches.map((m) => (m.slug === c.slug ? { ...m, saved: on } : m)),
                saved: on ? [{ ...c, saved: true, match: null }, ...d.saved.filter((s) => s.slug !== c.slug)] : d.saved.filter((s) => s.slug !== c.slug),
            });
        }).catch(() => undefined);
    };

    return (
        <section aria-label={t(world === 'future' ? 'careers.title.future' : 'careers.title')} className="space-y-3">
            <div className="flex flex-wrap items-end justify-between gap-2">
                <h2 className="font-display text-2xl font-extrabold">{t(world === 'future' ? 'careers.title.future' : 'careers.title')}</h2>
                <Link href="/learn/careers" className="font-bold underline" style={{ color: w.colors.accentText }}>{t('careers.browse')}</Link>
            </div>
            {data.starter && <p className="text-sm font-semibold" style={{ color: w.colors.textMuted }}>{t('careers.starter')}</p>}
            {data.sharpen && <p className="text-sm font-semibold" style={{ color: w.colors.textMuted }}>{t('careers.sharpen')}</p>}
            {!data.starter && <p className="font-bold">{t('careers.might')}</p>}
            <ul className="grid gap-3 md:grid-cols-2">
                {data.matches.map((c) => <li key={c.slug}><CareerTile c={c} world={world} onSave={data.can_save ? toggle : undefined} /></li>)}
            </ul>
            {data.saved.length > 0 && (
                <>
                    <h3 className="font-display text-xl font-extrabold">{t('careers.saved')}</h3>
                    <ul className="grid gap-3 md:grid-cols-2">
                        {data.saved.map((c) => <li key={c.slug}><CareerTile c={c} world={world} onSave={data.can_save ? toggle : undefined} /></li>)}
                    </ul>
                </>
            )}
        </section>
    );
}

export function HelperTile({ h, world }: { h: CareerHelper; world: WorldKey }) {
    const locale = useLocale();
    const w = worlds[world];
    return (
        <button type="button" onClick={() => speak(careerSpeech({ name: h.name, about: '', little: h.little }, true), locale)}
            className="flex w-full flex-col items-center gap-2 border p-4 text-center" style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg, minHeight: w.touchTarget * 2 }}>
            <span aria-hidden className="text-5xl">{h.icon}</span>
            <span className="font-display text-lg font-extrabold">{h.name}</span>
            <span className="text-sm" style={{ color: w.colors.textMuted }}>🔊</span>
        </button>
    );
}

export function CareerTile({ c, world, onSave, href }: { c: CareerCard; world: WorldKey; onSave?: (c: CareerCard) => void; href?: string }) {
    const t = useT();
    const w = worlds[world];
    const [open, setOpen] = useState(false);
    const nqf = nqfLabel(c.nqf, t);
    return (
        <div className="h-full space-y-2 border p-4" style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg }}>
            <div className="flex items-start gap-3">
                <span aria-hidden className="text-3xl">{c.icon}</span>
                <div className="min-w-0 flex-1">
                    <Link href={href ?? `/learn/careers/${c.slug}`} className="block font-display text-lg font-extrabold hover:underline">{c.name}</Link>
                    <p className="text-xs font-bold" style={{ color: w.colors.textMuted }}>
                        {[c.match && (c.match.percent !== null ? t('careers.percent', { n: c.match.percent }) : t(`careers.level.${c.match.level}`)), c.demand === 'high' && t('careers.demand'), nqf].filter(Boolean).join(' · ')}
                    </p>
                </div>
                {onSave && (
                    <button type="button" aria-pressed={c.saved} onClick={() => onSave(c)} className="rounded-full border px-3 py-1 text-sm font-bold"
                        style={{ borderColor: w.colors.border, background: c.saved ? w.colors.accentSoft : 'transparent', minHeight: 36 }}>
                        {c.saved ? `★ ${t('careers.unsave')}` : `☆ ${t('careers.save')}`}
                    </button>
                )}
            </div>
            {c.about && <p className="text-sm">{c.about}</p>}
            {c.match && (
                <div>
                    <button type="button" className="text-sm font-bold underline" style={{ color: w.colors.accentText }} aria-expanded={open} onClick={() => setOpen(!open)}>{t('strengths.why')}</button>
                    {open && <WhyThis why={c.match.why} world={world} />}
                </div>
            )}
        </div>
    );
}

export function WhyThis({ why, world }: { why: NonNullable<CareerCard['match']>['why']; world: WorldKey }) {
    const t = useT();
    const w = worlds[world];
    return (
        <div className="mt-2 space-y-1 rounded-2xl p-3 text-sm" style={{ background: w.colors.accentSoft }}>
            <p className="font-bold">{why.areas.map((a) => a.icon).join(' ')} {whyLines(why, t).join(' ')}</p>
            {why.notes.length > 0 && (
                <>
                    <p className="font-semibold">{t('careers.why.did')}</p>
                    <ul className="list-disc pl-5">{why.notes.map((n) => <li key={n}>{n}</li>)}</ul>
                </>
            )}
        </div>
    );
}

/** The parent's view (Sprint 8C): top matches and what the child saved; helpers for 1–7. */
export function ParentCareersCard({ learnerUuid, name, world }: { learnerUuid: string; name: string; world: WorldKey }) {
    const t = useT();
    const locale = useLocale();
    const [data, setData] = useState<CareersOverview | null>(null);
    useEffect(() => {
        void api<{ data: CareersOverview }>('GET', `/api/v1/learners/${learnerUuid}/careers?lang=${locale}`).then((r) => setData(r.data)).catch(() => undefined);
    }, [learnerUuid, locale]);
    if (!data) return null;
    if (data.world === 'little') {
        if (data.helpers.length === 0) return null;
        return (
            <section className="space-y-2 rounded-3xl border border-lumora-line bg-white p-5" aria-label={t('parent.careers.title', { name })}>
                <h3 className="font-display text-lg font-extrabold">{t('careers.helpers')}</h3>
                <p className="text-sm text-lumora-muted">{t('parent.careers.helpers', { name })}</p>
                <p className="text-2xl" aria-hidden>{data.helpers.map((h) => h.icon).join(' ')}</p>
            </section>
        );
    }
    return (
        <section className="space-y-3 rounded-3xl border border-lumora-line bg-white p-5" aria-label={t('parent.careers.title', { name })}>
            <h3 className="font-display text-lg font-extrabold">{t('parent.careers.title', { name })}</h3>
            <p className="text-sm text-lumora-muted">{t('parent.careers.body', { name })}</p>
            <h4 className="font-bold">{t('parent.careers.saved', { name })}</h4>
            {data.saved.length === 0 ? <p className="text-sm">{t('parent.careers.none', { name })}</p> : (
                <ul className="flex flex-wrap gap-2">{data.saved.map((c) => <li key={c.slug} className="rounded-full bg-lumora-yellow/40 px-3 py-1 text-sm font-bold">{c.icon} {c.name}</li>)}</ul>
            )}
            {!data.starter && data.matches.length > 0 && (
                <>
                    <h4 className="font-bold">{t('parent.careers.top')}</h4>
                    <ul className="space-y-2">
                        {data.matches.slice(0, 4).map((c) => (
                            <li key={c.slug} className="rounded-2xl bg-slate-50 p-3 text-sm">
                                <p className="font-bold">{c.icon} {c.name}{c.match?.percent != null ? ` · ${t('careers.percent', { n: c.match.percent })}` : ''}</p>
                                {c.match && <p className="text-lumora-muted">{whyLines(c.match.why, t).join(' ')}{c.match.why.notes[0] ? ` ${c.match.why.notes[0]}.` : ''}</p>}
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </section>
    );
}
