import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { api, messageOf, type OpportunitiesHome, type OpportunityApplicationView, type OpportunityListing } from '../../lib/api';
import { useT } from '../../lib/i18n';

const day = (d: string) => new Date(`${d}T12:00:00`).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' });

/**
 * Sprint 21B: job shadowing and internships from vetted partners, best match
 * first. A learner's application waits for the grown-up; the host never sees
 * contact details; offers go to the grown-up. Same as the app.
 */
export default function Opportunities({ learner }: LearnPageProps) {
    const t = useT();
    const tk = (k: string, v?: Record<string, string | number>) => t(k as Parameters<typeof t>[0], v);
    const w = worlds[learner.world.key];
    const base = `/api/v1/learners/${learner.uuid}`;
    const [home, setHome] = useState<OpportunitiesHome | null>(null);
    const [type, setType] = useState('');
    const [open, setOpen] = useState<string | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [message, setMessage] = useState<string | null>(null);
    const load = () => { void api<{ data: OpportunitiesHome }>('GET', `${base}/opportunities${type ? `?type=${type}` : ''}`).then((r) => setHome(r.data)).catch((e) => setError(messageOf(e))); };
    useEffect(load, [base, type]);
    const card = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    const chip = (on: boolean) => ({ borderColor: w.colors.border, background: on ? w.colors.accentSoft : w.colors.surface });

    return (
        <LearnLayout title={t('opp.title')} active="explore">
            <h1 className="font-display text-3xl font-extrabold">🏗️ {t('opp.title')}</h1>
            <p className="mt-1 max-w-3xl">{t('opp.intro')}</p>
            {error && <p role="alert" className="mt-3 rounded-xl p-3 font-bold" style={{ background: w.colors.accentSoft }}>{error}</p>}
            {message && <p role="status" className="mt-3 rounded-xl p-3 font-bold" style={{ background: w.colors.accentSoft }}>{message}</p>}
            <div className="mt-4 flex flex-wrap gap-2">
                {['', 'job_shadowing', 'internship'].map((k) => <button key={k} type="button" aria-pressed={type === k} onClick={() => setType(k)} className="rounded-full border px-3 py-1 text-sm font-bold" style={chip(type === k)}>{k ? tk(`opp.type.${k}`) : t('opp.all')}</button>)}
            </div>
            {home && (
                <div className="mt-4 grid gap-6 lg:grid-cols-[1fr_22rem]">
                    <section className="space-y-4">
                        {home.listings.length === 0 && <p className="border p-4" style={card}>{t('opp.none')}</p>}
                        {home.listings.map((o) => (
                            <article key={o.uuid} className="border p-4" style={card}>
                                <p className="text-xs font-bold uppercase tracking-wide" style={{ color: w.colors.textMuted }}>{tk(`opp.type.${o.type}`)} · {o.organisation}</p>
                                <h2 className="font-display text-xl font-extrabold">{o.title}</h2>
                                {o.why_careers && o.why_careers.length > 0 && <p className="text-sm" style={{ color: w.colors.accentText }}>✨ {t('opp.why', { careers: o.why_careers.join(', ') })}</p>}
                                <p className="mt-2 text-sm">{o.description}</p>
                                <Facts o={o} />
                                {o.application ? <p className="mt-3 inline-block rounded-full px-3 py-1 text-sm font-bold" style={{ background: w.colors.accentSoft }}>{tk(`opp.st.${o.application.status}`)}</p>
                                    : open === o.uuid ? <Apply base={base} o={o} colours={w.colors} onDone={(msg) => { setOpen(null); setMessage(msg); load(); }} onError={setError} />
                                        : <button type="button" onClick={() => setOpen(o.uuid)} className="mt-3 rounded-full px-4 py-1.5 text-sm font-bold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{t('opp.apply')}</button>}
                            </article>
                        ))}
                    </section>
                    <aside className="space-y-3 border p-4" style={card}>
                        <h2 className="font-display text-xl font-extrabold">{t('opp.mine')}</h2>
                        {home.applications.length === 0 && <p className="text-sm" style={{ color: w.colors.textMuted }}>{t('opp.noApps')}</p>}
                        {home.applications.map((a) => <Mine key={a.uuid} a={a} colours={w.colors} onWithdraw={() => void api('POST', `${base}/applications/${a.uuid}/withdraw`, {}).then(load).catch((e) => setError(messageOf(e)))} />)}
                    </aside>
                </div>
            )}
        </LearnLayout>
    );
}

export function Facts({ o }: { o: OpportunityListing }) {
    const t = useT();
    return (
        <p className="mt-2 text-xs font-bold">
            📍 {o.virtual ? t('opp.virtual') : o.town} · 📅 {o.flexible ? t('opp.flexible') : t('opp.when', { from: day(o.starts_on ?? ''), to: day(o.ends_on ?? '') })} · 🕗 {t('opp.hours', { days: o.days ?? 1, start: o.day_start ?? '', end: o.day_end ?? '' })} · {t('opp.places', { n: o.places ?? 1 })} · {t('opp.closes', { date: day(o.closes_on ?? '') })}
            {o.bring ? <span className="block font-normal">{t('opp.bring', { what: o.bring })}</span> : null}
        </p>
    );
}

function Apply({ base, o, colours, onDone, onError }: { base: string; o: OpportunityListing; colours: (typeof worlds)['rising']['colors']; onDone: (m: string) => void; onError: (e: string) => void }) {
    const t = useT();
    const [motivation, setMotivation] = useState('');
    const [cv, setCv] = useState(true);
    const [busy, setBusy] = useState(false);
    const send = async () => {
        setBusy(true);
        try { await api('POST', `${base}/opportunities/${o.uuid}/apply`, { motivation, share_cv: cv }); onDone(t('opp.sent')); } catch (e) { onError(messageOf(e)); } finally { setBusy(false); }
    };
    return (
        <div className="mt-3 space-y-2 rounded-xl p-3" style={{ background: colours.backgroundAlt }}>
            <label className="block text-sm font-bold">{t('opp.motivation')}
                <textarea value={motivation} maxLength={1000} rows={4} onChange={(e) => setMotivation(e.target.value)} className="mt-1 block w-full rounded-lg border p-2 font-normal" style={{ borderColor: colours.border }} />
            </label>
            <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={cv} onChange={(e) => setCv(e.target.checked)} /> {t('opp.shareCv')}</label>
            <button type="button" disabled={busy || motivation.trim().length < 30} onClick={() => void send()} className="rounded-full px-5 py-2 font-bold disabled:opacity-50" style={{ background: colours.primary, color: colours.onPrimary }}>{t('opp.send')}</button>
        </div>
    );
}

function Mine({ a, colours, onWithdraw }: { a: OpportunityApplicationView; colours: (typeof worlds)['rising']['colors']; onWithdraw: () => void }) {
    const t = useT();
    const tk = (k: string) => t(k as Parameters<typeof t>[0]);
    return (
        <div className="rounded-xl p-3 text-sm" style={{ background: colours.backgroundAlt }}>
            <p className="font-bold">{a.listing.title}</p>
            <p>{a.listing.organisation} · {tk(`opp.st.${a.status}`)}</p>
            {a.status === 'offered' && <p className="mt-1">{t('opp.offeredKid')}</p>}
            {a.status === 'accepted' && <p className="mt-1">{t('opp.acceptedKid')}</p>}
            {a.host_note && <p className="mt-1 italic">“{a.host_note}”</p>}
            {['awaiting_parent', 'sent', 'shortlisted', 'offered'].includes(a.status) && <button type="button" className="mt-1 text-xs font-bold underline" onClick={onWithdraw}>{t('opp.withdraw')}</button>}
        </div>
    );
}
