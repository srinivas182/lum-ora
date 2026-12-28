import { GAMES, GAME_ICON } from '@lumora/core';
import { Link } from '@inertiajs/react';
import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import { AvatarFigure } from '../../components/avatar';
import { WeekStrip } from '../../components/LearningCalendar';
import { LumPanel } from '../../components/LumPanel';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { Lumi } from '../../components/ui';
import { api, MASTERY_LABEL, type AvatarState, type LearnerHomeView, type CompetitionView, type RevisionSession, type RevisionView } from '../../lib/api';
import { speak } from '../../lib/speech';
import { useT } from '../../lib/i18n';
import { tr } from '../../lib/i18n';

const greeting = () => {
    const h = new Date().getHours();
    return h < 12 ? tr('home.morning') : h < 18 ? tr('home.afternoon') : tr('home.evening');
};

/** Learner home on the website, per world (Design D), same content as the app. */
export default function Home({ learner }: LearnPageProps) {
    const world = learner.world.key;
    const w = worlds[world];
    const t = useT();
    const name = learner.display_name;
    const [home, setHome] = useState<LearnerHomeView | null>(null);
    const next = home?.continue ?? null;
    const first = home?.today.find((t) => t.ready);
    const line = next
        ? tr('ui.welcome-back', { name, title: next.title })
        : first
          ? world === 'little' ? tr('ui.lets-play-topic', { name, title: first.title }) : tr('ui.next-up-topic', { name, title: first.title })
          : world === 'little' ? tr('home.little.lumi', { name }) : world === 'rising' ? tr('home.rising.lumi', { name }) : tr('home.future.lumi', { name });
    const [grew, setGrew] = useState<AvatarState | null>(null);
    const [lum, setLum] = useState(false);

    useEffect(() => {
        api<{ data: LearnerHomeView }>('GET', `/api/v1/learners/${learner.uuid}/home`).then((r) => setHome(r.data)).catch(() => setHome(null));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    useEffect(() => {
        if (world === 'little' && home !== null) speak(line, learner.home_language);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [home]);

    useEffect(() => {
        if (learner.avatar_set) api<{ data: AvatarState }>('GET', `/api/v1/learners/${learner.uuid}/avatar`).then((r) => r.data.grew_up && setGrew(r.data)).catch(() => undefined);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const doors = [
        { key: 'explore', label: 'Explore', icon: '🧭' },
        { key: 'learn', label: 'Learn', icon: '📘' },
        { key: 'build', label: 'Build', icon: '🧩' },
    ];

    return (
        <LearnLayout title="Home" active="home">
            <p className="text-sm font-bold" style={{ color: w.colors.textMuted }}>{greeting()}</p>

            {!learner.avatar_set && (
                <Link href="/learn/avatar" className="block rounded-3xl p-4 font-bold" style={{ background: w.colors.accentSoft }}>
                    {world === 'little' ? tr('ui.tap-here-to-make-your-avatar') : tr('ui.make-your-avatar-choose-your-hair')}
                </Link>
            )}

            {grew?.grew_up && (
                <button type="button" onClick={() => { setGrew(null); void api('POST', `/api/v1/learners/${learner.uuid}/avatar/seen`); }} className="flex w-full flex-col items-center gap-2 rounded-3xl border-2 bg-white p-4" style={{ borderColor: w.colors.accent }}>
                    <span className="font-display text-xl font-extrabold">{tr('ui.your-avatar-grew-up-too')}</span>
                    <span className="flex items-center gap-4">
                        <AvatarFigure choice={grew.choice} world={grew.grew_up.from} size={100} />
                        <span className="font-display text-3xl" style={{ color: w.colors.accent }}>→</span>
                        <AvatarFigure choice={grew.choice} world={grew.grew_up.to} size={100} />
                    </span>
                </button>
            )}

            <div className="flex items-center gap-4 rounded-[var(--lm-radius-lg)] border p-4" style={{ background: world === 'little' ? w.colors.accentSoft : w.colors.surface, borderColor: w.colors.border }}>
                <Lumi size={world === 'little' ? 96 : 72} />
                <p className="font-display text-lg font-extrabold">{line}</p>
                {world !== 'future' && <button type="button" aria-label={tr('ui.read-aloud')} onClick={() => speak(line, learner.home_language)} className="ml-auto rounded-full p-2 text-xl">🔊</button>}
            </div>

            <button type="button" onClick={() => setLum(true)} className="flex w-full items-center justify-between rounded-full border px-5 py-3 text-left" style={{ background: w.colors.surface, borderColor: w.colors.border, color: w.colors.textMuted }}>
                <span>✦ {world === 'little' ? tr('ui.ask-lumi') : tr('home.askLumi')}</span><span aria-hidden>🎤 📷</span>
            </button>
            {lum && <LumPanel learnerUuid={learner.uuid} world={world} language={learner.home_language} voiceLanguage={learner.voice_language} context={{ type: 'free' }} onClose={() => setLum(false)} />}
            {home?.rest?.resting ? (
                <section aria-label={tr('ui.time-to-rest')} className="flex items-center gap-5 border p-6" style={{ background: w.colors.accentSoft, borderColor: w.colors.border, borderRadius: w.radius.lg }}>
                    <Lumi size={84} mood="thinking" />
                    <div>
                        <p className="font-display text-2xl font-extrabold">{tr('ui.time-to-rest-see-you-tomorrow')}</p>
                        <p className="mt-1" style={{ color: w.colors.textMuted }}>{home.rest.reason === 'bedtime' ? tr('ui.its-past-bedtime-lumi-is-resting') : tr('ui.youve-done-your-learning-for-today')}</p>
                    </div>
                </section>
            ) : home && <LearnBlocks home={home} world={world} />}
            {world === 'little' && !home?.rest?.resting && (
                <section aria-label={t('games.title')} className="space-y-3">
                    <h2 className="font-display text-2xl font-extrabold">{t('games.title')}</h2>
                    <div className="grid grid-cols-4 gap-3">
                        {GAMES.map((g) => (
                            <Link key={g} href={`/learn/play/${g}`} onClick={() => speak(t(`games.${g}`), learner.home_language)} aria-label={t(`games.${g}`)}
                                className="flex min-h-28 flex-col items-center justify-center gap-1 border-2 p-3 font-display text-lg font-extrabold motion-safe:transition motion-safe:hover:-translate-y-1"
                                style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg }}>
                                <span aria-hidden className="text-5xl">{GAME_ICON[g]}</span><span className="hidden sm:inline">{t(`games.${g}`)}</span>
                            </Link>
                        ))}
                    </div>
                </section>
            )}
            {home?.learning_week && <WeekStrip week={home.learning_week} world={world} />}
            {home?.discovery && !home.rest?.resting && (
                <Link href={`/learn/explore/${home.discovery.uuid}`} className="flex items-center gap-4 border p-4" style={{ background: w.colors.accentSoft, borderColor: w.colors.border, borderRadius: w.radius.lg }}>
                    <span aria-hidden className="text-4xl">✨</span>
                    <span className="flex-1">
                        <span className="block text-sm font-bold" style={{ color: w.colors.textMuted }}>{t('discovery.week')}</span>
                        <span className="block font-display text-xl font-extrabold">{home.discovery.title}</span>
                    </span>
                    <span className="rounded-full px-4 py-2 font-display font-extrabold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{t('discovery.start')}</span>
                </Link>
            )}

            {world !== 'little' && !home?.rest?.resting && (
                <Link href="/learn/teachers" className="flex items-center gap-4 border p-4" style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg }}>
                    <span aria-hidden className="text-4xl">🧑🏽‍🏫</span>
                    <span className="flex-1"><span className="block font-display text-xl font-extrabold">{t('tch.open')}</span><span className="block text-sm" style={{ color: w.colors.textMuted }}>{t('tch.intro')}</span></span>
                </Link>
            )}
            {world !== 'little' && !home?.rest?.resting && <TodayRevision learnerUuid={learner.uuid} />}
            {world !== 'little' && !home?.rest?.resting && <OpenCompetitions learnerUuid={learner.uuid} />}
            {world !== 'little' && !home?.rest?.resting && (
                <Link href="/learn/exams" className="flex items-center gap-4 border p-4" style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg }}>
                    <span aria-hidden className="text-4xl">📝</span>
                    <span className="flex-1"><span className="block font-display text-xl font-extrabold">{t('exam.open')}</span><span className="block text-sm" style={{ color: w.colors.textMuted }}>{t('exam.intro')}</span></span>
                </Link>
            )}
            <div className={world === 'little' ? 'grid grid-cols-3 gap-4' : 'grid gap-3 sm:grid-cols-3'}>
                {doors.map((d) => (
                    <Link key={d.key} href={`/learn/${d.key}`} className="flex flex-col items-center justify-center gap-2 rounded-[var(--lm-radius-lg)] border p-6 font-display text-xl font-extrabold transition motion-safe:hover:-translate-y-1"
                        style={{ background: w.colors.surface, borderColor: w.colors.border, minHeight: world === 'little' ? 160 : 110 }}>
                        <span aria-hidden className={world === 'little' ? 'text-6xl' : 'text-4xl'}>{d.icon}</span>{d.label}
                    </Link>
                ))}
            </div>
        </LearnLayout>
    );
}

const coachHref = (topic: string, focus?: string) => `/learn/topics/${topic}/coach${focus ? `?focus=${encodeURIComponent(focus)}` : ''}`;

/** Today, continue, review, weak skills and the term path, per world (Sprint 5A). */
function LearnBlocks({ home, world }: { home: LearnerHomeView; world: keyof typeof worlds }) {
    const w = worlds[world];
    const card = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    const c = home.continue;
    const continueHref = c ? (c.kind === 'coach' ? coachHref(c.topic) : `/learn/topics/${c.topic}/test`) : null;
    const [query, setQuery] = useState('');

    if (!home.available) return null;

    if (world === 'little') {
        return (
            <section aria-label={tr('ui.today')} className="grid gap-4 sm:grid-cols-3">
                {home.today.map((t, i) => (
                    <Link key={t.topic} href={t.ready ? coachHref(t.topic) : `/learn/topics/${t.topic}`} onClick={() => speak(t.title)}
                        className="flex min-h-40 flex-col items-center justify-center gap-2 border-2 p-5 text-center font-display text-2xl font-extrabold motion-safe:transition motion-safe:hover:-translate-y-1"
                        style={{ ...card, background: i === 0 ? w.colors.accentSoft : w.colors.surface }}>
                        <span aria-hidden className="text-6xl">{['🔢', '🔤', '🌱', '🎨', '🧩', '⭐'][i % 6]}</span>
                        {t.title}
                        {t.mastery === 'mastered' && <span className="text-sm">★ {MASTERY_LABEL.mastered}</span>}
                    </Link>
                ))}
            </section>
        );
    }

    const today = (
        <section aria-label={tr('ui.today')} className="border p-5" style={card}>
            <h2 className="font-display text-xl font-extrabold">{tr('ui.today')}</h2>
            {home.today.length === 0 ? <p className="mt-2" style={{ color: w.colors.textMuted }}>{tr('ui.all-done-for-this-terms-plan')}</p> : (
                <ul className="mt-3 space-y-2">
                    {home.today.map((t) => (
                        <li key={t.topic}>
                            <Link href={t.ready ? coachHref(t.topic) : `/learn/topics/${t.topic}`} className="flex items-center justify-between gap-3 rounded-2xl border px-4 py-3 hover:shadow-sm" style={{ borderColor: w.colors.border }}>
                                <span>
                                    <span className="block text-xs font-bold" style={{ color: w.colors.textMuted }}>{t.kind === 'catch_up' && t.ready_for ? `Getting ready for ${t.ready_for}` : t.subject}</span>
                                    <span className="font-display text-lg font-extrabold">{t.title}</span>
                                </span>
                                <span className="shrink-0 text-xs font-bold" style={{ color: w.colors.textMuted }}>{t.ready ? (t.mastery === 'not_started' ? 'Start' : MASTERY_LABEL[t.mastery]) : tr('ui.coming-soon')}</span>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </section>
    );

    const extras = (
        <>
            {home.review.length > 0 && (
                <section aria-label={tr('ui.time-for-a-quick-review')} className="border p-5" style={card}>
                    <h2 className="font-display text-lg font-extrabold">{tr('ui.time-for-a-quick-review')}</h2>
                    <div className="mt-2 flex flex-wrap gap-2">{home.review.map((t) => <Link key={t.topic} href={coachHref(t.topic)} className="rounded-full border px-3 py-1.5 font-bold" style={{ borderColor: w.colors.border }}>↻ {t.title}</Link>)}</div>
                </section>
            )}
            {home.weak.length > 0 && (
                <section aria-label={tr('ui.lets-strengthen')} className="border p-5" style={card}>
                    <h2 className="font-display text-lg font-extrabold">{tr('ui.lets-strengthen')}</h2>
                    <ul className="mt-2 space-y-2">
                        {home.weak.map((t) => (
                            <li key={t.topic}><Link href={coachHref(t.topic, t.skill)} className="block rounded-2xl px-4 py-2.5 font-bold" style={{ background: w.colors.accentSoft }}>{t.title} · <span className="font-normal">practise {t.skill}</span></Link></li>
                        ))}
                    </ul>
                </section>
            )}
        </>
    );

    const resume = c && continueHref && (
        <Link href={continueHref} className="flex items-center justify-between gap-3 border-2 p-4" style={{ ...card, borderColor: w.colors.primary }}>
            <span><span className="block text-xs font-bold" style={{ color: w.colors.textMuted }}>{c.kind === 'coach' ? tr('ui.continue-coaching') : tr('ui.finish-your-test')}</span><span className="font-display text-lg font-extrabold">{c.title}</span></span>
            <span className="rounded-full px-4 py-2 font-display font-extrabold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>Continue{c.length ? ` · ${Math.min(c.answered ?? 0, c.length)}/${c.length}` : ''}</span>
        </Link>
    );

    if (world === 'rising') {
        return (
            <>
                {resume}
                {today}
                {home.trail.length > 0 && (
                    <section aria-label={tr('ui.term-trail', { term: home.term ?? '' })} className="border p-5" style={card}>
                        <h2 className="font-display text-lg font-extrabold">{tr('ui.term-trail', { term: home.term ?? '' })}</h2>
                        <ol className="mt-4 flex gap-3 overflow-x-auto pb-2">
                            {home.trail.map((t) => {
                                const now = home.today.some((d) => d.topic === t.topic);
                                return (
                                    <li key={t.topic} className="flex w-28 shrink-0 flex-col items-center gap-1 text-center">
                                        <Link href={`/learn/topics/${t.topic}`} aria-label={`${t.title}${t.done ? ', done' : ''}`} className="flex h-12 w-12 items-center justify-center rounded-full border-4 font-extrabold"
                                            style={{ borderColor: w.colors.accent, background: t.done ? w.colors.accent : now ? w.colors.accentSoft : w.colors.surface, color: t.done ? '#fff' : w.colors.text }}>
                                            {t.done ? '✓' : t.mastery === 'mastered' ? '★' : ''}
                                        </Link>
                                        <span className="text-xs font-bold">{t.title}</span>
                                    </li>
                                );
                            })}
                        </ol>
                    </section>
                )}
                {extras}
            </>
        );
    }

    const found = query.trim().length > 1 ? home.trail.filter((t) => t.title.toLowerCase().includes(query.trim().toLowerCase())).slice(0, 6) : [];
    return (
        <>
            <div className="relative">
                <input type="search" value={query} onChange={(e) => setQuery(e.target.value)} placeholder={tr('ui.search-my-topics')} aria-label={tr('ui.search-my-topics')}
                    className="w-full rounded-full border px-5 py-3" style={{ borderColor: w.colors.border, background: w.colors.surface }} />
                {found.length > 0 && (
                    <ul className="absolute z-10 mt-1 w-full rounded-2xl border bg-white p-2 shadow" style={{ borderColor: w.colors.border }}>
                        {found.map((t) => <li key={t.topic}><Link href={`/learn/topics/${t.topic}`} className="block rounded-xl px-3 py-2 hover:bg-lumora-canvas">{t.title} <span className="text-xs" style={{ color: w.colors.textMuted }}>· {t.subject}</span></Link></li>)}
                    </ul>
                )}
            </div>
            {resume}
            <div className="grid gap-4 lg:grid-cols-2">
                {today}
                <section aria-label={tr('ui.this-term-by-subject')} className="border p-5" style={card}>
                    <h2 className="font-display text-lg font-extrabold">{tr('ui.term-by-subject', { term: home.term ?? '' })}</h2>
                    <ul className="mt-3 space-y-3">
                        {home.week.map((s, i) => (
                            <li key={i}>
                                <div className="flex justify-between text-sm font-bold"><span>{s.subject}</span><span style={{ color: w.colors.textMuted }}>{s.done} of {s.total}</span></div>
                                <div className="mt-1 h-2 overflow-hidden rounded-full" style={{ background: w.colors.accentSoft }}><div className="h-full rounded-full" style={{ width: `${s.total ? (s.done / s.total) * 100 : 0}%`, background: w.colors.primary }} /></div>
                                {s.next && <span className="text-xs" style={{ color: w.colors.textMuted }}>Next: {s.next}</span>}
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
            {extras}
        </>
    );
}

/** Sprint 19C: open competitions this learner can enter. */
function OpenCompetitions({ learnerUuid }: { learnerUuid: string }) {
    const t = useT();
    const [n, setN] = useState(0);
    useEffect(() => { void api<{ data: CompetitionView[] }>('GET', `/api/v1/learners/${learnerUuid}/competitions`).then((r) => setN(r.data.filter((c) => c.state === 'open' && c.eligible && c.entry?.status !== 'submitted').length)).catch(() => undefined); }, [learnerUuid]);
    if (n === 0) return null;
    return (
        <Link href="/learn/competitions" className="flex items-center gap-4 rounded-[var(--lm-radius-lg)] border border-amber-200 bg-amber-50 p-4">
            <span aria-hidden className="text-4xl">🏆</span>
            <span className="flex-1"><span className="block font-display text-xl font-extrabold">{t('comp.home')}</span><span className="block text-sm">{t('comp.homeSub', { n })}</span></span>
        </Link>
    );
}

/** Sprint 18C: today's revision sessions, if the learner has a plan. */
function TodayRevision({ learnerUuid }: { learnerUuid: string }) {
    const t = useT();
    const [today, setToday] = useState<RevisionSession[] | null>(null);
    useEffect(() => { void api<{ data: RevisionView }>('GET', `/api/v1/learners/${learnerUuid}/revision`).then((r) => setToday(r.data.today.filter((s) => s.status === 'planned'))).catch(() => undefined); }, [learnerUuid]);
    if (!today || today.length === 0) return null;
    return (
        <Link href="/learn/revision" className="flex items-center gap-4 rounded-[var(--lm-radius-lg)] border border-amber-200 bg-amber-50 p-4">
            <span aria-hidden className="text-4xl">🗓️</span>
            <span className="flex-1"><span className="block font-display text-xl font-extrabold">{t('rev.today')}</span><span className="block text-sm">{today.map((s) => `${s.subject}: ${s.topic.title}`).join(' · ')}</span></span>
        </Link>
    );
}
