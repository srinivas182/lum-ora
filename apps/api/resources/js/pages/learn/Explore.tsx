import { Link } from '@inertiajs/react';
import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { CareersSection } from '../../components/Careers';
import { StrengthMap } from '../../components/StrengthMap';
import { api, type DiscoveryList, type DiscoverySummary, type StrengthMapView } from '../../lib/api';
import { useLocale, useT } from '../../lib/i18n';

const KIND_ICON: Record<string, string> = { picture_choice: '🖼️', play: '🧸', scenario: '🗺️', ability: '🧩', day_in: '🕘' };

/** Explore (Sprint 7C): my Strength Map and discovery activities, the same as the app. */
const ageOf = (dob: string) => {
    const d = new Date(dob), n = new Date();
    return n.getFullYear() - d.getFullYear() - (n.getMonth() < d.getMonth() || (n.getMonth() === d.getMonth() && n.getDate() < d.getDate()) ? 1 : 0);
};

export default function Explore({ learner }: LearnPageProps) {
    const t = useT();
    const locale = useLocale();
    const world = learner.world.key;
    const w = worlds[world];
    const [map, setMap] = useState<StrengthMapView | null>(null);
    const [list, setList] = useState<DiscoveryList | null>(null);
    useEffect(() => {
        void api<{ data: StrengthMapView }>('GET', `/api/v1/learners/${learner.uuid}/strength-map?lang=${locale}`).then((r) => setMap(r.data)).catch(() => undefined);
        void api<{ data: DiscoveryList }>('GET', `/api/v1/learners/${learner.uuid}/discovery?lang=${locale}`).then((r) => setList(r.data)).catch(() => undefined);
    }, [learner.uuid, locale]);
    const others = list?.activities.filter((a) => a.uuid !== list.suggested?.uuid) ?? [];
    return (
        <LearnLayout title={t('door.explore')} active="explore">
            <h1 className="font-display text-3xl font-extrabold">{world === 'little' ? t('strengths.sparks') : t('strengths.title')}</h1>
            {map && <StrengthMap map={map} world={world} />}
            <section aria-label={t('discovery.title')} className="space-y-3">
                {list?.suggested ? <ActivityCard a={list.suggested} big label={t('discovery.week')} /> : list && <p className="rounded-3xl border p-4 font-bold" style={{ borderColor: w.colors.border, background: w.colors.surface }}>{t('discovery.nothing')}</p>}
                {others.length > 0 && (
                    <>
                        <h2 className="font-display text-xl font-extrabold">{t('discovery.more')}</h2>
                        <ul className="grid gap-3 sm:grid-cols-2">{others.map((a) => <li key={a.uuid}><ActivityCard a={a} /></li>)}</ul>
                    </>
                )}
            </section>
            <CareersSection learnerUuid={learner.uuid} world={world} />
            {/* Sprint 22A: Career Talks from 10. */}
            {ageOf(learner.date_of_birth) >= 10 && (
                <Link href="/learn/talks" className="mt-6 flex items-center gap-4 border p-4" style={{ background: w.colors.accentSoft, borderColor: w.colors.border, borderRadius: w.radius.lg }}>
                    <span aria-hidden className="text-4xl">🎤</span>
                    <span className="flex-1"><span className="block font-display text-xl font-extrabold">{t('talk.home')}</span><span className="block text-sm">{t('talk.homeSub')}</span></span>
                </Link>
            )}
            {/* Sprint 21B: job shadowing and internships from 14. */}
            {ageOf(learner.date_of_birth) >= 14 && (
                <Link href="/learn/opportunities" className="mt-6 flex items-center gap-4 border p-4" style={{ background: w.colors.accentSoft, borderColor: w.colors.border, borderRadius: w.radius.lg }}>
                    <span aria-hidden className="text-4xl">🏗️</span>
                    <span className="flex-1"><span className="block font-display text-xl font-extrabold">{t('opp.home')}</span><span className="block text-sm">{t('opp.homeSub')}</span></span>
                </Link>
            )}
            {/* Sprint 20B: mentors for ages 13–18. */}
            {ageOf(learner.date_of_birth) >= 13 && (
                <Link href="/learn/mentors" className="mt-6 flex items-center gap-4 border p-4" style={{ background: w.colors.accentSoft, borderColor: w.colors.border, borderRadius: w.radius.lg }}>
                    <span aria-hidden className="text-4xl">🧭</span>
                    <span className="flex-1"><span className="block font-display text-xl font-extrabold">{t('men.home')}</span><span className="block text-sm">{t('men.homeSub')}</span></span>
                </Link>
            )}
        </LearnLayout>
    );

    function ActivityCard({ a, big = false, label }: { a: DiscoverySummary; big?: boolean; label?: string }) {
        return (
            <Link href={`/learn/explore/${a.uuid}`} className="flex items-center gap-4 border p-4" style={{ background: big ? w.colors.accentSoft : w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg, minHeight: w.touchTarget + 24 }}>
                <span aria-hidden className={big ? 'text-5xl' : 'text-3xl'}>{KIND_ICON[a.kind] ?? '✨'}</span>
                <span className="flex-1">
                    {label && <span className="block text-sm font-bold" style={{ color: w.colors.textMuted }}>{label}</span>}
                    <span className={`block font-display font-extrabold ${big ? 'text-2xl' : 'text-lg'}`}>{a.title}</span>
                    {world !== 'little' && <span className="block text-sm" style={{ color: w.colors.textMuted }}>{a.intro}</span>}
                </span>
                <span className="text-sm font-bold" style={{ color: w.colors.textMuted }}>{a.done ? `✓ ${t('discovery.done')}` : t('discovery.minutes', { n: a.minutes })}</span>
            </Link>
        );
    }
}
