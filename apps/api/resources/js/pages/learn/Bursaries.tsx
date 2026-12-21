import { Link } from '@inertiajs/react';
import { shortDate } from '@lumora/core';
import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { api, type BursaryItem, type BursarySearch } from '../../lib/api';
import { useT } from '../../lib/i18n';

interface Filters { q: string; field: string; province: string; level: string; cover: string; deadline: string; saved: boolean }
const EMPTY: Filters = { q: '', field: '', province: '', level: '', cover: '', deadline: '', saved: false };

/**
 * The bursary finder (Sprint 15), the same as the app: verified bursaries,
 * filters, "matches your careers" first, and save for reminders.
 */
export default function Bursaries({ learner }: LearnPageProps) {
    const t = useT();
    /** Labels for keys that come from the server (fields, covers, deadlines). */
    const tk = (key: string) => t(key as Parameters<typeof t>[0]);
    const w = worlds[learner.world.key];
    const base = `/api/v1/learners/${learner.uuid}`;
    const [f, setF] = useState<Filters>(EMPTY);
    const [data, setData] = useState<BursarySearch | null>(null);
    const [open, setOpen] = useState<string | null>(typeof window !== 'undefined' ? new URLSearchParams(window.location.search).get('b') : null);

    useEffect(() => {
        const params = new URLSearchParams();
        Object.entries(f).forEach(([k, v]) => { if (v) params.set(k, v === true ? '1' : String(v)); });
        const id = setTimeout(() => { void api<{ data: BursarySearch }>('GET', `${base}/bursaries?${params.toString()}`).then((r) => setData(r.data)); }, f.q ? 300 : 0);
        return () => clearTimeout(id);
    }, [base, f]);

    const toggle = async (b: BursaryItem) => {
        await api(b.saved ? 'DELETE' : 'POST', `${base}/bursaries/${b.slug}/save`);
        setData((d) => (d ? { ...d, bursaries: d.bursaries.map((x) => (x.slug === b.slug ? { ...x, saved: !x.saved } : x)) } : d));
    };
    const box = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    const select = (key: keyof Filters, label: string, options: [string, string][]) => (
        <label className="text-sm font-bold">{label}
            <select value={String(f[key])} onChange={(e) => setF({ ...f, [key]: e.target.value })} className="mt-1 block w-full rounded-xl border px-2 py-2 font-normal" style={{ borderColor: w.colors.border }}>
                <option value="">{t('bur.any')}</option>
                {options.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
            </select>
        </label>
    );

    return (
        <LearnLayout title={t('bur.title')} active="explore">
            <Link href="/learn/careers" className="font-bold underline" style={{ color: w.colors.accentText }}>← {t('careers.all')}</Link>
            <h1 className="mt-3 font-display text-3xl font-extrabold">{t('bur.title')}</h1>
            <p className="mt-1 max-w-3xl">{t('bur.intro')}</p>
            {data && (
                <div className="mt-5 space-y-4">
                    <section className="grid gap-3 border p-4 sm:grid-cols-2 lg:grid-cols-3" style={box}>
                        <label className="text-sm font-bold sm:col-span-2 lg:col-span-3">{t('bur.search')}
                            <input value={f.q} onChange={(e) => setF({ ...f, q: e.target.value })} maxLength={60} className="mt-1 block w-full rounded-xl border px-3 py-2 font-normal" style={{ borderColor: w.colors.border }} />
                        </label>
                        {select('field', t('bur.field'), data.options.fields.map((k) => [k, tk(`bur.f.${k}`)]))}
                        {select('province', t('bur.province'), Object.entries(data.options.provinces))}
                        {select('level', t('bur.level'), [['university', t('bur.level.university')], ['tvet', t('bur.level.tvet')]])}
                        {select('cover', t('bur.cover'), data.options.covers.map((k) => [k, tk(`bur.c.${k}`)]))}
                        {select('deadline', t('bur.deadline'), data.options.deadlines.map((k) => [k, tk(`bur.dl.${k}`)]))}
                        <label className="flex items-center gap-2 self-end text-sm font-bold"><input type="checkbox" checked={f.saved} onChange={(e) => setF({ ...f, saved: e.target.checked })} /> {t('bur.savedOnly')}</label>
                    </section>
                    <p className="text-sm" style={{ color: w.colors.textMuted }}>{t('bur.reminders')}</p>
                    {data.bursaries.length === 0 && <p className="font-bold">{t('bur.none')}</p>}
                    <ul className="space-y-3">
                        {data.bursaries.map((b) => (
                            <li key={b.slug} className="border p-4" style={{ ...box, borderColor: b.slug === open ? w.colors.primary : w.colors.border }}>
                                <div className="flex flex-wrap items-start gap-3">
                                    <div className="min-w-0 flex-1">
                                        {b.for_you && <p className="text-xs font-bold uppercase tracking-wide" style={{ color: w.colors.accentText }}>★ {t('bur.forYou')}</p>}
                                        <button type="button" onClick={() => setOpen(open === b.slug ? null : b.slug)} className="text-left font-display text-xl font-extrabold" aria-expanded={open === b.slug}>{b.name}</button>
                                        <p className="text-sm">{b.provider} · {b.fields.map((k) => tk(`bur.f.${k}`)).join(', ')} · {b.provinces?.length ? b.provinces.join(', ') : t('bur.national')}</p>
                                        <p className="text-sm font-bold" style={{ color: b.days_left !== null && b.days_left <= 14 ? w.colors.accentText : w.colors.text }}>
                                            {b.rolling ? t('bur.rolling') : `${t('bur.closes', { date: shortDate(b.closes_on) })} · ${b.days_left === 0 ? t('bur.lastDay') : t('bur.daysLeft', { n: b.days_left ?? 0 })}`}
                                            {!b.open && b.opens_on ? ` · ${t('bur.opens', { date: shortDate(b.opens_on) })}` : ''}
                                        </p>
                                    </div>
                                    <button type="button" onClick={() => void toggle(b)} aria-pressed={b.saved} className="rounded-2xl px-4 py-2 font-bold"
                                        style={{ background: b.saved ? w.colors.accentSoft : w.colors.primary, color: b.saved ? w.colors.text : w.colors.onPrimary }}>{b.saved ? t('bur.saved') : t('bur.save')}</button>
                                </div>
                                {open === b.slug && (
                                    <div className="mt-3 space-y-1 text-sm">
                                        {b.description && <p>{b.description}</p>}
                                        {b.covers.length > 0 && <p>{t('bur.covers', { items: b.covers.map((k) => tk(`bur.c.${k}`)).join(', ') })}</p>}
                                        {b.requirements && <p>{t('bur.needs', { text: b.requirements })}</p>}
                                        <p className="text-xs" style={{ color: b.stale ? w.colors.accentText : w.colors.textMuted }}>{b.stale ? t('bur.stale') : t('bur.checked', { date: shortDate(b.verified_at) })}</p>
                                        {b.url && <a href={b.url} target="_blank" rel="noreferrer" className="inline-block font-bold underline" style={{ color: w.colors.accentText }}>{t('bur.apply')} ↗</a>}
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            )}
        </LearnLayout>
    );
}
