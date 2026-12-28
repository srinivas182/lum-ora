import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { api, messageOf, type CompetitionView } from '../../lib/api';
import { useT } from '../../lib/i18n';

const day = (iso: string) => new Date(iso).toLocaleDateString('en-ZA', { day: 'numeric', month: 'long', timeZone: 'Africa/Johannesburg' });
const medal: Record<string, string> = { winner: '🥇', runner_up: '🥈', third: '🥉', mention: '🎖️' };

/**
 * Sprint 19C: Lumora competitions. Make the entry on the design canvas or in the
 * code lab, then submit before it closes (under 13 a grown-up says yes first).
 * Judges see an anonymous code; winners are shown by first name and grade. Same as the app.
 */
export default function Competitions({ learner }: LearnPageProps) {
    const t = useT();
    const tk = (k: string, v?: Record<string, string | number>) => t(k as Parameters<typeof t>[0], v);
    const w = worlds[learner.world.key];
    const base = `/api/v1/learners/${learner.uuid}/competitions`;
    const [list, setList] = useState<CompetitionView[] | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState<string | null>(null);
    useEffect(() => { void api<{ data: CompetitionView[] }>('GET', base).then((r) => setList(r.data)).catch((e) => setError(messageOf(e))); }, [base]);
    const act = async (c: CompetitionView, what: 'enter' | 'withdraw') => {
        setError(null); setBusy(c.uuid);
        try {
            const r = await api<{ data: CompetitionView }>('POST', `${base}/${c.uuid}/${what}`);
            setList((l) => (l ?? []).map((x) => (x.uuid === c.uuid ? r.data : x)));
        } catch (e) { setError(messageOf(e)); } finally { setBusy(null); }
    };
    const card = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    const btn = { background: w.colors.primary, color: w.colors.onPrimary };
    const soft = { background: w.colors.backgroundAlt };

    return (
        <LearnLayout title={t('comp.title')} active="build">
            <h1 className="font-display text-3xl font-extrabold">🏆 {t('comp.title')}</h1>
            <p className="mt-1 max-w-3xl">{t('comp.intro')}</p>
            {error && <p role="alert" className="mt-3 rounded-xl p-3 font-bold" style={{ background: w.colors.accentSoft }}>{error}</p>}
            {list && list.length === 0 && <p className="mt-6 border p-5" style={card}>{t('comp.none')}</p>}
            <div className="mt-5 grid gap-5 lg:grid-cols-2">
                {list?.map((c) => {
                    const entered = c.entry?.status === 'submitted';
                    return (
                        <article key={c.uuid} className="flex flex-col border p-5" style={card}>
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="rounded-full px-3 py-0.5 text-xs font-bold" style={{ background: w.colors.accentSoft }}>{tk(`comp.state.${c.state}`)}</span>
                                <span className="text-xs font-bold" style={{ color: w.colors.textMuted }}>{c.engine === 'design' ? `🎨 ${t('comp.engine.design')}` : `💻 ${t('comp.engine.code')}`} · {t('comp.ages', { from: c.age_from, to: c.age_to })}</span>
                            </div>
                            <h2 className="mt-2 font-display text-2xl font-extrabold">{c.title}</h2>
                            <p className="mt-1">{c.brief}</p>
                            <p className="mt-3 rounded-xl p-3 text-sm" style={soft}>🎁 <b>{t('comp.prize')}:</b> {c.prize}</p>
                            {c.sponsor && <p className="mt-2 flex items-center gap-2 text-xs" style={{ color: w.colors.textMuted }}>{c.sponsor.logo && <img src={c.sponsor.logo} alt="" className="h-6 w-auto" />}{t('talk.sponsor', { name: c.sponsor.name })}</p>}
                            {c.state === 'open' && <p className="mt-2 text-sm font-bold">{t('comp.closes', { date: day(c.closes_at) })}</p>}
                            <details className="mt-3 text-sm">
                                <summary className="cursor-pointer font-bold">{t('comp.how')}</summary>
                                <ul className="mt-2 space-y-1">{c.rubric.map((r) => <li key={r.key}>• {r.label}{r.weight > 1 ? ` (×${r.weight})` : ''}</li>)}</ul>
                                <p className="mt-2 whitespace-pre-line">{c.rules}</p>
                                <p className="mt-2" style={{ color: w.colors.textMuted }}>{t('comp.fair')}</p>
                            </details>
                            {c.state === 'open' && c.eligible && (
                                <div className="mt-4 flex flex-wrap items-center gap-3">
                                    {c.challenge && <a href={`/learn/build/${c.challenge}`} className="rounded-2xl px-5 py-2 font-bold" style={btn}>{entered ? t('comp.change') : t('comp.make')}</a>}
                                    {!entered && c.entry?.status !== 'awaiting_parent' && <button type="button" disabled={busy === c.uuid} onClick={() => void act(c, 'enter')} className="rounded-2xl border-2 px-5 py-2 font-bold disabled:opacity-50" style={{ borderColor: w.colors.primary }}>{t('comp.submit')}</button>}
                                    {entered && <button type="button" disabled={busy === c.uuid} onClick={() => void act(c, 'enter')} className="text-sm font-bold underline">{t('comp.resubmit')}</button>}
                                    {c.entry && c.entry.status !== 'withdrawn' && <button type="button" disabled={busy === c.uuid} onClick={() => void act(c, 'withdraw')} className="text-sm underline">{t('comp.withdraw')}</button>}
                                </div>
                            )}
                            {c.entry && <p className="mt-3 rounded-xl p-3 text-sm font-bold" style={{ background: w.colors.accentSoft }}>{tk(`comp.entry.${c.entry.status}`)}</p>}
                            {c.state === 'results' && c.results && (
                                <div className="mt-4">
                                    {c.entry?.award && <p className="mb-2 font-display text-xl font-extrabold">{medal[c.entry.award]} {tk(`comp.you.${c.entry.award}`)}</p>}
                                    <h3 className="font-bold">{t('comp.results')}</h3>
                                    <ul className="mt-1 space-y-1">{c.results.map((r, i) => <li key={i}>{medal[r.award]} {tk(`comp.award.${r.award}`)}: <b>{r.first_name}</b>{r.grade ? `, ${t('comp.grade', { g: r.grade })}` : ''}</li>)}</ul>
                                </div>
                            )}
                        </article>
                    );
                })}
            </div>
        </LearnLayout>
    );
}
