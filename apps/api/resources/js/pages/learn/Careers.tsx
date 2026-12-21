import { Link } from '@inertiajs/react';
import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import { CareerTile, HelperTile } from '../../components/Careers';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { api, type CareerCard, type CareerHelper, type CareersOverview, type StrengthMapView } from '../../lib/api';
import { useLocale, useT } from '../../lib/i18n';

/** Every career, to browse and search (Sprint 8C, S8-3: nothing is ruled out). Ages 1–7 see the helpers. */
export default function Careers({ learner }: LearnPageProps) {
    const t = useT();
    const locale = useLocale();
    const world = learner.world.key;
    const w = worlds[world];
    const [q, setQ] = useState('');
    const [area, setArea] = useState('');
    const [list, setList] = useState<CareerCard[] | null>(null);
    const [helpers, setHelpers] = useState<CareerHelper[]>([]);
    const [canSave, setCanSave] = useState(false);
    const [areas, setAreas] = useState<{ key: string; name: string; icon: string }[]>([]);
    useEffect(() => {
        void api<{ data: CareersOverview }>('GET', `/api/v1/learners/${learner.uuid}/careers?lang=${locale}`).then((r) => { setCanSave(r.data.can_save); setHelpers(r.data.helpers); }).catch(() => undefined);
        void api<{ data: StrengthMapView }>('GET', `/api/v1/learners/${learner.uuid}/strength-map?lang=${locale}`).then((r) => setAreas(r.data.areas.map((a) => ({ key: a.key, name: a.name, icon: a.icon })))).catch(() => undefined);
    }, [learner.uuid, locale]);
    useEffect(() => {
        if (world === 'little') return;
        const id = window.setTimeout(() => {
            const qs = new URLSearchParams({ all: '1', lang: locale, ...(area ? { area } : {}), ...(q.trim() ? { q: q.trim() } : {}) });
            void api<{ data: { careers: CareerCard[] } }>('GET', `/api/v1/learners/${learner.uuid}/careers?${qs}`).then((r) => setList(r.data.careers)).catch(() => undefined);
        }, 250);
        return () => window.clearTimeout(id);
    }, [learner.uuid, locale, q, area, world]);

    const toggle = (c: CareerCard) => {
        void api(c.saved ? 'DELETE' : 'POST', `/api/v1/learners/${learner.uuid}/careers/${c.slug}/save`).then(() => setList((l) => l && l.map((x) => (x.slug === c.slug ? { ...x, saved: !c.saved } : x)))).catch(() => undefined);
    };

    if (world === 'little') {
        return (
            <LearnLayout title={t('careers.helpers')} active="explore">
                <h1 className="font-display text-3xl font-extrabold">{t('careers.helpers')}</h1>
                <ul className="grid grid-cols-2 gap-3 sm:grid-cols-4">{helpers.map((h) => <li key={h.slug}><HelperTile h={h} world={world} /></li>)}</ul>
            </LearnLayout>
        );
    }

    return (
        <LearnLayout title={t('careers.all')} active="explore">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h1 className="font-display text-3xl font-extrabold">{t('careers.all')}</h1>
                <div className="flex flex-wrap gap-2">
                {learner.age >= 13 && <Link href="/learn/cv" className="rounded-2xl px-4 py-2 font-bold" style={{ background: w.colors.accentSoft, color: w.colors.text }}>📄 {t('cv.open')}</Link>}
                {learner.age >= 13 && <Link href="/learn/bursaries" className="rounded-2xl px-4 py-2 font-bold" style={{ background: w.colors.accentSoft, color: w.colors.text }}>💰 {t('bur.open')}</Link>}
                <Link href="/learn/subject-guide" className="rounded-2xl px-4 py-2 font-bold" style={{ background: w.colors.accentSoft, color: w.colors.text }}>🧭 {t('sg.open')}</Link>
                <Link href="/learn/aps" className="rounded-2xl px-4 py-2 font-bold" style={{ background: w.colors.accentSoft, color: w.colors.text }}>🎓 {t('aps.open')}</Link>
                </div>
            </div>
            <div className="flex flex-wrap gap-2">
                <input type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder={t('careers.search')} aria-label={t('careers.search')}
                    className="min-w-0 flex-1 border px-4 py-3" style={{ borderColor: w.colors.border, borderRadius: w.radius.md, background: w.colors.surface }} />
                <select value={area} onChange={(e) => setArea(e.target.value)} aria-label={t('careers.area.all')} className="border px-3 py-3" style={{ borderColor: w.colors.border, borderRadius: w.radius.md, background: w.colors.surface }}>
                    <option value="">{t('careers.area.all')}</option>
                    {areas.map((a) => <option key={a.key} value={a.key}>{a.icon} {a.name}</option>)}
                </select>
            </div>
            {list && list.length === 0 && <p className="font-bold">{t('careers.none')}</p>}
            <ul className="grid gap-3 md:grid-cols-2">{list?.map((c) => <li key={c.slug}><CareerTile c={c} world={world} onSave={canSave ? toggle : undefined} /></li>)}</ul>
        </LearnLayout>
    );
}
