import { Link } from '@inertiajs/react';
import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { api, type CvDocument, type CvEditable, type CvLink, type CvSection, type CvView } from '../../lib/api';
import { useT } from '../../lib/i18n';

/**
 * The digital CV (Sprint 16A), the same as the app: the learner's own words
 * and section choices on the left, a live preview on the right, then
 * download as PDF or share an expiring link.
 */
export default function Cv({ learner }: LearnPageProps) {
    const t = useT();
    const tk = (key: string) => t(key as Parameters<typeof t>[0]);
    const w = worlds[learner.world.key];
    const base = `/api/v1/learners/${learner.uuid}`;
    const [view, setView] = useState<CvView | null>(null);
    const [form, setForm] = useState<CvEditable | null>(null);
    const [days, setDays] = useState(30);
    const [fresh, setFresh] = useState<string | null>(null);
    const [note, setNote] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    useEffect(() => { void api<{ data: CvView }>('GET', `${base}/cv`).then((r) => { setView(r.data); setForm(r.data.cv); }); }, [base]);

    const save = async () => {
        if (!form || !view) return;
        setBusy(true);
        setNote(null);
        try {
            const r = await api<{ data: { cv: CvEditable; document: CvDocument } }>('PUT', `${base}/cv`, form);
            setView({ ...view, cv: r.data.cv, document: r.data.document });
            setNote(t('cv.saved'));
        } catch (e) {
            setNote(e instanceof Error ? e.message : String(e));
        } finally {
            setBusy(false);
        }
    };
    const makeLink = async () => {
        if (!view) return;
        const r = await api<{ data: { url: string; link: CvLink } }>('POST', `${base}/cv/links`, { days });
        setFresh(r.data.url);
        setView({ ...view, links: [r.data.link, ...view.links] });
    };
    const turnOff = async (id: number) => {
        if (!view) return;
        const r = await api<{ data: { links: CvLink[] } }>('DELETE', `${base}/cv/links/${id}`);
        setView({ ...view, links: r.data.links });
    };
    const box = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    const input = 'mt-1 block w-full rounded-xl border px-3 py-2 font-normal';
    const edit = !!view?.can_edit;

    return (
        <LearnLayout title={t('cv.title')} active="explore">
            <Link href="/learn/careers" className="font-bold underline" style={{ color: w.colors.accentText }}>← {t('careers.all')}</Link>
            <h1 className="mt-3 font-display text-3xl font-extrabold">{t('cv.title')}</h1>
            <p className="mt-1 max-w-3xl">{t('cv.intro')}</p>
            <p className="mt-1 text-sm" style={{ color: w.colors.textMuted }}>{t('cv.private')}</p>
            {view && form && (
                <div className="mt-5 grid gap-6 lg:grid-cols-2">
                    <div className="space-y-4">
                        {!edit && <p className="rounded-xl p-3 font-bold" style={{ background: w.colors.accentSoft }}>{t('cv.readOnly', { name: learner.first_name })}</p>}
                        <section className="space-y-3 border p-4" style={box}>
                            <label className="block text-sm font-bold">{t('cv.name')}
                                <input disabled={!edit} value={form.display_name ?? ''} placeholder={learner.first_name} maxLength={120} onChange={(e) => setForm({ ...form, display_name: e.target.value || null })} className={input} style={{ borderColor: w.colors.border }} />
                                <span className="text-xs font-normal" style={{ color: w.colors.textMuted }}>{t('cv.nameHelp')}</span>
                            </label>
                            <label className="block text-sm font-bold">{t('cv.headline')}
                                <input disabled={!edit} value={form.headline ?? ''} placeholder={t('cv.headlinePh')} maxLength={140} onChange={(e) => setForm({ ...form, headline: e.target.value || null })} className={input} style={{ borderColor: w.colors.border }} />
                            </label>
                            <label className="block text-sm font-bold">{t('cv.about')}
                                <textarea disabled={!edit} value={form.about ?? ''} rows={4} maxLength={800} onChange={(e) => setForm({ ...form, about: e.target.value || null })} className={input} style={{ borderColor: w.colors.border }} />
                            </label>
                            {view.contact_allowed && (
                                <label className="block text-sm font-bold">{t('cv.contact')}
                                    <input disabled={!edit} type="email" value={form.contact_email ?? ''} maxLength={191} onChange={(e) => setForm({ ...form, contact_email: e.target.value || null })} className={input} style={{ borderColor: w.colors.border }} />
                                    <span className="text-xs font-normal" style={{ color: w.colors.textMuted }}>{t('cv.contactHelp')}</span>
                                </label>
                            )}
                        </section>
                        <section className="space-y-3 border p-4" style={box}>
                            <h2 className="font-display text-lg font-extrabold">{t('cv.activities')}</h2>
                            {form.activities.map((a, i) => (
                                <div key={i} className="grid gap-2 rounded-xl p-3 sm:grid-cols-2" style={{ background: w.colors.backgroundAlt }}>
                                    {(['title', 'where', 'year', 'detail'] as const).map((k) => (
                                        <label key={k} className={`text-xs font-bold ${k === 'detail' ? 'sm:col-span-2' : ''}`}>{tk(`cv.${k === 'title' ? 'activity' : k}`)}
                                            <input disabled={!edit} value={a[k] ?? ''} maxLength={k === 'detail' ? 300 : k === 'year' ? 20 : 120}
                                                onChange={(e) => setForm({ ...form, activities: form.activities.map((x, j) => (j === i ? { ...x, [k]: k === 'title' ? e.target.value : e.target.value || null } : x)) })}
                                                className="mt-1 block w-full rounded-lg border px-2 py-1 font-normal" style={{ borderColor: w.colors.border }} />
                                        </label>
                                    ))}
                                    {edit && <button type="button" className="text-left text-xs underline" onClick={() => setForm({ ...form, activities: form.activities.filter((_, j) => j !== i) })}>{t('cv.remove')}</button>}
                                </div>
                            ))}
                            {edit && form.activities.length < 10 && (
                                <button type="button" className="rounded-2xl border px-4 py-2 font-bold" style={{ borderColor: w.colors.border }}
                                    onClick={() => setForm({ ...form, activities: [...form.activities, { title: '', where: null, year: null, detail: null }] })}>+ {t('cv.addActivity')}</button>
                            )}
                        </section>
                        <section className="space-y-2 border p-4" style={box}>
                            <h2 className="font-display text-lg font-extrabold">{t('cv.show')}</h2>
                            <div className="flex flex-wrap gap-2">
                                {view.sections.map((s: CvSection) => (
                                    <label key={s} className="flex items-center gap-1 rounded-full border px-3 py-1 text-sm" style={{ borderColor: w.colors.border }}>
                                        <input type="checkbox" disabled={!edit} checked={form.sections[s]} onChange={(e) => setForm({ ...form, sections: { ...form.sections, [s]: e.target.checked } })} /> {tk(`cv.s.${s}`)}
                                    </label>
                                ))}
                            </div>
                        </section>
                        <div className="flex flex-wrap items-center gap-3">
                            {edit && <button type="button" disabled={busy} onClick={() => void save()} className="rounded-2xl px-5 py-2 font-bold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{t('cv.save')}</button>}
                            <a href="/learn/cv/pdf" className="rounded-2xl border px-5 py-2 font-bold" style={{ borderColor: w.colors.border }}>⬇ {t('cv.download')}</a>
                            {note && <span role="status" className="text-sm font-bold">{note}</span>}
                        </div>
                        {edit && (
                            <section className="space-y-3 border p-4" style={box}>
                                <h2 className="font-display text-lg font-extrabold">{t('cv.share')}</h2>
                                <p className="text-sm" style={{ color: w.colors.textMuted }}>{t('cv.shareHelp')}</p>
                                <div className="flex flex-wrap items-center gap-2">
                                    {view.link_days.map((d) => (
                                        <button key={d} type="button" aria-pressed={days === d} onClick={() => setDays(d)} className="rounded-full border px-3 py-1 text-sm font-bold"
                                            style={{ borderColor: days === d ? w.colors.primary : w.colors.border, background: days === d ? w.colors.accentSoft : w.colors.surface }}>{t('cv.days', { n: d })}</button>
                                    ))}
                                    <button type="button" onClick={() => void makeLink()} className="rounded-2xl px-4 py-2 font-bold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{t('cv.makeLink')}</button>
                                </div>
                                {fresh && (
                                    <div className="flex items-center gap-2 rounded-xl p-2" style={{ background: w.colors.backgroundAlt }}>
                                        <code className="min-w-0 flex-1 truncate text-sm">{fresh}</code>
                                        <button type="button" className="text-sm font-bold underline" onClick={() => { void navigator.clipboard?.writeText(fresh); setNote(t('cv.copied')); }}>{t('cv.copy')}</button>
                                    </div>
                                )}
                                {view.links.length > 0 && (
                                    <ul className="space-y-1 text-sm">
                                        {view.links.map((l) => (
                                            <li key={l.id} className="flex items-center justify-between gap-2">
                                                <span><code>…/cv/{l.hint}…</code> · {l.active ? t('cv.linkActive', { date: l.expires_at, n: l.views }) : t('cv.linkOff')}</span>
                                                {l.active && <button type="button" className="text-xs underline" onClick={() => void turnOff(l.id)}>{t('cv.turnOff')}</button>}
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </section>
                        )}
                    </div>
                    <CvPreview doc={view.document} title={t('cv.preview')} sectionTitle={(s) => tk(`cv.s.${s}`)} about={t('cv.about')} activities={t('cv.activities')} />
                </div>
            )}
        </LearnLayout>
    );
}

function CvPreview({ doc, title, sectionTitle, about, activities }: { doc: CvDocument; title: string; sectionTitle: (s: string) => string; about: string; activities: string }) {
    const h2 = 'mt-4 border-b pb-1 text-xs font-bold uppercase tracking-widest text-[#A0521A]';
    return (
        <section aria-label={title} className="h-fit rounded-2xl bg-white p-6 text-[#1E2430] shadow">
            <p className="text-xs font-bold uppercase tracking-widest text-slate-400">{title}</p>
            <h2 className="mt-2 text-3xl font-extrabold">{doc.name}</h2>
            {doc.headline && <p className="font-bold text-[#A0521A]">{doc.headline}</p>}
            <p className="text-sm text-slate-500">{[doc.grade, doc.school, doc.contact_email].filter(Boolean).join(' · ')}</p>
            {doc.about && <><h3 className={h2}>{about}</h3><p className="mt-1 text-sm">{doc.about}</p></>}
            {doc.strengths.length > 0 && <><h3 className={h2}>{sectionTitle('strengths')}</h3><p className="mt-1 flex flex-wrap gap-1">{doc.strengths.map((s) => <span key={s} className="rounded-full bg-orange-50 px-2 text-sm">{s}</span>)}</p></>}
            {doc.subjects.length > 0 && <><h3 className={h2}>{sectionTitle('subjects')}</h3><ul className="mt-1 text-sm">{doc.subjects.map((s) => <li key={s.name} className="flex justify-between"><span>{s.name}</span><span>{s.mark !== null ? `${s.mark}%` : ''}</span></li>)}</ul></>}
            {doc.projects.length > 0 && <><h3 className={h2}>{sectionTitle('projects')}</h3><ul className="mt-1 list-disc pl-5 text-sm">{doc.projects.map((p) => <li key={p.title}><b>{p.title}</b>{p.summary ? `: ${p.summary}` : ''}</li>)}</ul></>}
            {doc.activities.length > 0 && <><h3 className={h2}>{activities}</h3><ul className="mt-1 list-disc pl-5 text-sm">{doc.activities.map((a, i) => <li key={i}><b>{a.title}</b>{a.where ? `, ${a.where}` : ''}{a.year ? ` (${a.year})` : ''}{a.detail ? ` — ${a.detail}` : ''}</li>)}</ul></>}
            {doc.badges.length > 0 && <><h3 className={h2}>{sectionTitle('badges')}</h3><p className="mt-1 flex flex-wrap gap-1">{doc.badges.map((b) => <span key={b} className="rounded-full bg-orange-50 px-2 text-sm">{b}</span>)}</p></>}
            {doc.careers.length > 0 && <><h3 className={h2}>{sectionTitle('careers')}</h3><p className="mt-1 text-sm">{doc.careers.join(' · ')}</p></>}
        </section>
    );
}
