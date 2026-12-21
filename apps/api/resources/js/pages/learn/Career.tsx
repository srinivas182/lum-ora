import { Link } from '@inertiajs/react';
import { careerSpeech, nqfLabel, requirementText, shortDate } from '@lumora/core';
import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import { WhyThis } from '../../components/Careers';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { api, type CareerPage } from '../../lib/api';
import { useLocale, useT } from '../../lib/i18n';
import { speak } from '../../lib/speech';

/** A career page (Sprint 8C), the same as the app. 1–7 get the short helper story; older learners the full page. */
export default function Career({ learner, slug }: LearnPageProps & { slug: string }) {
    const t = useT();
    const locale = useLocale();
    const world = learner.world.key;
    const w = worlds[world];
    const [c, setC] = useState<CareerPage | null>(null);
    const [missing, setMissing] = useState(false);
    useEffect(() => {
        void api<{ data: CareerPage }>('GET', `/api/v1/learners/${learner.uuid}/careers/${slug}?lang=${locale}`).then((r) => setC(r.data)).catch(() => setMissing(true));
    }, [learner.uuid, slug, locale]);
    const little = world === 'little';
    const box = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    const toggle = () => c && void api(c.saved ? 'DELETE' : 'POST', `/api/v1/learners/${learner.uuid}/careers/${c.slug}/save`).then(() => setC({ ...c, saved: !c.saved })).catch(() => undefined);

    return (
        <LearnLayout title={c?.name ?? t('careers.all')} active="explore">
            <Link href={little ? '/learn/explore' : '/learn/careers'} className="font-bold underline" style={{ color: w.colors.accentText }}>← {t('careers.back')}</Link>
            {missing && <p className="font-bold">{t('careers.none')}</p>}
            {c && (
                <article className="space-y-4">
                    <header className="flex flex-wrap items-center gap-3">
                        <span aria-hidden className="text-5xl">{c.icon}</span>
                        <div className="flex-1">
                            <h1 className="font-display text-3xl font-extrabold">{c.name}</h1>
                            {!little && <p className="text-sm font-bold" style={{ color: w.colors.textMuted }}>{[c.demand === 'high' && t('careers.demand'), nqfLabel(c.nqf, t)].filter(Boolean).join(' · ')}</p>}
                        </div>
                        <button type="button" onClick={() => speak(careerSpeech(c, little), locale)} className="rounded-full border px-4 py-2 font-bold" style={{ borderColor: w.colors.border, minHeight: w.touchTarget }}>🔊 {t('careers.listen')}</button>
                        {c.can_save && !little && (
                            <button type="button" aria-pressed={c.saved} onClick={toggle} className="rounded-full px-4 py-2 font-bold" style={{ background: c.saved ? w.colors.accentSoft : w.colors.primary, color: c.saved ? w.colors.text : w.colors.onPrimary, minHeight: w.touchTarget }}>
                                {c.saved ? `★ ${t('careers.unsave')}` : `☆ ${t('careers.save')}`}
                            </button>
                        )}
                    </header>
                    {little ? <p className="border p-5 text-xl font-bold" style={box}>{c.little || c.about}</p> : (
                        <>
                            {c.match && (
                                <section className="border p-4" style={box}>
                                    <p className="font-display text-lg font-extrabold">{c.match.percent !== null ? t('careers.percent', { n: c.match.percent }) : t(`careers.level.${c.match.level}`)}</p>
                                    <WhyThis why={c.match.why} world={world} />
                                </section>
                            )}
                            <VideoBlock />
                            <Section title={t('careers.about')}><p>{c.about}</p></Section>
                            {c.simulation && (
                                <section className="flex flex-wrap items-center gap-4 border p-4" style={{ ...box, background: w.colors.accentSoft }}>
                                    <span aria-hidden className="text-4xl">🦺</span>
                                    <div className="min-w-0 flex-1">
                                        <h2 className="font-display text-xl font-extrabold">{c.simulation.title}</h2>
                                        <p className="text-sm">{c.simulation.summary} · {t('sim.minutes', { n: c.simulation.minutes })}{c.simulation.finished ? ` · ✓ ${t('sim.done')}` : ''}</p>
                                    </div>
                                    <Link href={`/learn/simulations/${c.simulation.key}`} className="rounded-2xl px-5 py-3 font-bold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>
                                        {c.simulation.finished ? t('sim.tryAgain') : t('sim.try')}
                                    </Link>
                                </section>
                            )}
                            <Section title={t('careers.day')}><p>{c.day}</p></Section>
                            {c.skills.length > 0 && <Section title={t('careers.skills')}><ul className="flex flex-wrap gap-2">{c.skills.map((s) => <li key={s} className="rounded-full px-3 py-1 text-sm font-bold" style={{ background: w.colors.accentSoft }}>{s}</li>)}</ul></Section>}
                            <Section title={t('careers.areas')}><p className="font-semibold">{c.areas.filter((a) => a.weight >= 0.5).map((a) => `${a.icon} ${a.name}`).join(' · ')}</p></Section>
                            {c.subjects.length > 0 && (
                                <Section title={t('careers.subjects')}>
                                    <ul className="space-y-1">{c.subjects.map((s) => <li key={s.name} className="flex justify-between gap-2"><span>{s.name}</span><span className="text-sm font-bold" style={{ color: s.need === 'required' ? w.colors.accentText : w.colors.textMuted }}>{t(`careers.${s.need}`)}</span></li>)}</ul>
                                </Section>
                            )}
                            <Section title={t('careers.paths')}>
                                <ul className="space-y-2">
                                    {c.paths.map((p, i) => (
                                        <li key={i} className="rounded-2xl p-3" style={{ background: w.colors.backgroundAlt }}>
                                            <p className="font-bold">{t(`careers.route.${p.route}`)} · {t('careers.nqf', { n: p.nqf })}{p.duration ? ` · ${p.duration}` : ''}</p>
                                            <p className="text-sm">{p.description}</p>
                                        </li>
                                    ))}
                                </ul>
                                <p className="mt-2 text-xs" style={{ color: w.colors.textMuted }}>{t('careers.paths.note')}</p>
                            </Section>
                            <Section title={t('careers.study')}>
                                {c.where_to_study.length === 0 && <p className="text-sm" style={{ color: w.colors.textMuted }}>{t('careers.study.empty')}</p>}
                                <ul className="space-y-2">
                                    {c.where_to_study.map((p) => (
                                        <li key={p.id} className="rounded-2xl p-3" style={{ background: w.colors.backgroundAlt }}>
                                            <p className="font-bold">{p.institution.short_name ?? p.institution.name} · {p.name}</p>
                                            <p className="text-sm">
                                                {t(`careers.study.q.${p.qualification}`)}
                                                {p.duration_years ? ` · ${t('careers.study.years', { n: p.duration_years })}` : ''}
                                                {p.min_aps !== null ? ` · ${t('careers.study.aps', { n: p.min_aps })}` : ''}
                                                {p.aps_maths_lit !== null ? ` · ${t('careers.study.apsMl', { n: p.aps_maths_lit })}` : ''}
                                            </p>
                                            {p.requirements.length > 0 && (
                                                <p className="text-sm"><b>{t('careers.study.needs')}:</b> {p.requirements.map((g) => requirementText(g, (n) => t('careers.study.level', { n }), t('careers.study.or'))).join('; ')}</p>
                                            )}
                                            <p className="mt-1 text-xs" style={{ color: p.stale ? w.colors.accentText : w.colors.textMuted }}>
                                                {p.stale ? t('careers.study.stale') : t('careers.study.verified', { year: p.requirements_year ?? '', date: shortDate(p.verified_at) })}
                                                {p.source_url && <> · <a href={p.source_url} target="_blank" rel="noreferrer" className="underline">{t('careers.study.source')}</a></>}
                                            </p>
                                        </li>
                                    ))}
                                </ul>
                            </Section>
                            {c.sources.length > 0 && (
                                <p className="text-xs" style={{ color: w.colors.textMuted }}>
                                    {t('careers.source', { source: c.sources.map((s) => s.label).join('; ') + (c.ofo_code ? ` (OFO ${c.ofo_code})` : ''), date: c.checked_at ?? '' })}
                                </p>
                            )}
                        </>
                    )}
                </article>
            )}
        </LearnLayout>
    );

    /** Sprint 8D: the AI presenter video, labelled "Made with AI", with the script underneath in the learner's language; read-aloud until it is ready. */
    function VideoBlock() {
        if (!c) return null;
        const v = c.video;
        if (!v) return <p className="border p-4 text-sm font-semibold" style={{ ...box, color: w.colors.textMuted }}>🎬 {t('careers.video.soon')}</p>;
        return (
            <section className="space-y-3 border p-4" style={box} aria-label={t('careers.video.title')}>
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="font-display text-xl font-extrabold">🎬 {t('careers.video.title')}</h2>
                    <span className="rounded-full px-3 py-1 text-xs font-extrabold" style={{ background: w.colors.accentSoft }}>✨ {t('careers.video.label')}</span>
                </div>
                {v.status === 'ready' && v.url ? (
                    <video controls preload="metadata" playsInline poster={v.poster ?? undefined} src={v.url} className="w-full bg-black" style={{ borderRadius: w.radius.md }} aria-label={`${c.name} · ${t('careers.video.label')}`} />
                ) : (
                    <div className="flex flex-wrap items-center gap-3">
                        <p className="flex-1 text-sm font-semibold" style={{ color: w.colors.textMuted }}>{t('careers.video.script')}</p>
                        <button type="button" onClick={() => speak(v.script, locale)} className="rounded-full border px-4 py-2 font-bold" style={{ borderColor: w.colors.border, minHeight: w.touchTarget }}>🔊 {t('careers.video.listen')}</button>
                    </div>
                )}
                <details>
                    <summary className="cursor-pointer text-sm font-bold">{t('careers.video.transcript')}</summary>
                    <p className="mt-2 whitespace-pre-line text-sm">{v.script}</p>
                </details>
            </section>
        );
    }

    function Section({ title, children }: { title: string; children: React.ReactNode }) {
        return <section className="space-y-2 border p-4" style={box}><h2 className="font-display text-xl font-extrabold">{title}</h2>{children}</section>;
    }
}
