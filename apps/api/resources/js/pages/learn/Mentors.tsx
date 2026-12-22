import { lessonTime, rands } from '@lumora/core';
import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import { RateLesson, RatingLine } from '../../components/HelpNow';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { api, messageOf, type LessonView, type MentorCard, type MentorsHome } from '../../lib/api';
import { useT } from '../../lib/i18n';

/**
 * Sprint 20B: mentors for ages 13–18, ranked by the learner's Strength Map and
 * saved careers. A learner's booking waits for the parent; sessions are in the
 * recorded Lumora room; the mentor's notes show afterwards. Same as the app.
 */
export default function Mentors({ learner }: LearnPageProps) {
    const t = useT();
    const tk = (k: string, v?: Record<string, string | number>) => t(k as Parameters<typeof t>[0], v);
    const w = worlds[learner.world.key];
    const base = `/api/v1/learners/${learner.uuid}`;
    const [home, setHome] = useState<MentorsHome | null>(null);
    const [free, setFree] = useState(false);
    const [area, setArea] = useState('');
    const [open, setOpen] = useState<MentorCard | null>(null);
    const [error, setError] = useState<string | null>(null);
    const [message, setMessage] = useState<string | null>(null);
    const load = () => {
        const q = new URLSearchParams({ ...(free ? { free: '1' } : {}), ...(area ? { area } : {}) });
        void api<{ data: MentorsHome }>('GET', `${base}/mentors?${q.toString()}`).then((r) => setHome(r.data)).catch((e) => setError(messageOf(e)));
    };
    useEffect(load, [base, free, area]);
    const choose = (m: MentorCard) => { setError(null); void api<{ data: MentorCard }>('GET', `${base}/mentors/${m.id}`).then((r) => setOpen(r.data)).catch((e) => setError(messageOf(e))); };
    const card = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    const btn = { background: w.colors.primary, color: w.colors.onPrimary };

    return (
        <LearnLayout title={t('men.title')} active="explore">
            <h1 className="font-display text-3xl font-extrabold">🧭 {t('men.title')}</h1>
            <p className="mt-1 max-w-3xl">{t('men.intro')}</p>
            {error && <p role="alert" className="mt-3 rounded-xl p-3 font-bold" style={{ background: w.colors.accentSoft }}>{error}</p>}
            {message && <p role="status" className="mt-3 rounded-xl p-3 font-bold" style={{ background: w.colors.accentSoft }}>{message}</p>}
            {home && (
                <div className="mt-5 grid gap-6 lg:grid-cols-[1fr_22rem]">
                    <section className="space-y-4">
                        {home.top_areas.length > 0 && <p className="text-sm">{t('men.matched', { areas: home.top_areas.map((a) => a.name).join(', ') })}</p>}
                        <div className="flex flex-wrap items-center gap-2">
                            <select aria-label={t('men.area')} value={area} onChange={(e) => setArea(e.target.value)} className="rounded-full border px-3 py-1.5 text-sm" style={{ borderColor: w.colors.border }}>
                                <option value="">{t('men.allAreas')}</option>
                                {home.top_areas.map((a) => <option key={a.key} value={a.key}>{a.name}</option>)}
                            </select>
                            <label className="flex items-center gap-2 text-sm font-bold"><input type="checkbox" checked={free} onChange={(e) => setFree(e.target.checked)} /> {t('men.freeOnly')}</label>
                        </div>
                        {home.mentors.length === 0 && <p className="border p-4" style={card}>{t('men.none')}</p>}
                        {home.mentors.map((m) => (
                            <article key={m.id} className="border p-4" style={card}>
                                <div className="flex items-start gap-3">
                                    <span aria-hidden className="grid h-12 w-12 shrink-0 place-items-center rounded-full font-display text-lg font-extrabold" style={{ background: w.colors.accentSoft }}>{m.initials}</span>
                                    <div className="min-w-0 flex-1">
                                        <h2 className="font-display text-xl font-extrabold">{m.name}</h2>
                                        <p className="text-sm font-bold">{m.job_title}{m.organisation ? ` · ${m.organisation}` : ''}</p>
                                        {(m.why_areas?.length || m.why_careers?.length) ? <p className="mt-1 text-sm" style={{ color: w.colors.accentText }}>✨ {[m.why_areas?.length ? t('men.whyAreas', { areas: m.why_areas.join(', ') }) : '', m.why_careers?.length ? t('men.whyCareers', { careers: m.why_careers.join(', ') }) : ''].filter(Boolean).join(' · ')}</p> : null}
                                        {m.story && <p className="mt-2 text-sm">{m.story}</p>}
                                        <p className="mt-2 text-xs" style={{ color: w.colors.textMuted }}>{m.areas.map((a) => a.name).join(' · ')}{m.careers.length ? ` · ${m.careers.map((c) => c.title).join(', ')}` : ''}</p>
                                        {m.rating?.average != null && <RatingLine rating={m.rating} />}
                                    </div>
                                    <div className="text-right">
                                        <p className="font-bold">{m.volunteer ? t('men.free') : t('men.price', { n: rands(m.price_30) })}</p>
                                        <button type="button" onClick={() => choose(m)} className="mt-2 rounded-full px-4 py-1.5 text-sm font-bold" style={btn}>{t('men.book')}</button>
                                    </div>
                                </div>
                                {open?.id === m.id && <Book base={base} mentor={open} colours={w.colors} onBooked={(l) => { setOpen(null); setMessage(l.status === 'awaiting_parent' ? t('men.asked') : t('men.booked')); load(); }} onError={setError} />}
                            </article>
                        ))}
                    </section>
                    <aside className="space-y-3 border p-4" style={card}>
                        <h2 className="font-display text-xl font-extrabold">{t('men.sessions')}</h2>
                        <p className="text-xs" style={{ color: w.colors.textMuted }}>{t('men.rules', { n: home.per_week })}</p>
                        {home.sessions.upcoming.length + home.sessions.past.length === 0 && <p className="text-sm" style={{ color: w.colors.textMuted }}>{t('men.noSessions')}</p>}
                        {[...home.sessions.upcoming, ...home.sessions.past.slice(0, 8)].map((l) => (
                            <div key={l.uuid} className="rounded-xl p-3 text-sm" style={{ background: w.colors.backgroundAlt }}>
                                <p className="font-bold">{lessonTime(l.starts_at)}</p>
                                <p>{l.focus} · {l.teacher.name} · {tk(`tch.st.${l.status}`)}</p>
                                {l.can_join && <a href={`/learn/lessons/${l.uuid}/room`} className="my-2 inline-block rounded-full px-4 py-1.5 text-sm font-bold" style={btn}>{t('room.join')}</a>}
                                {l.notes && <Notes notes={l.notes} />}
                                <RateLesson base={base} lesson={l} onDone={() => { setMessage(t('rate.thanks')); load(); }} />
                                {l.can_cancel && <button type="button" className="mt-1 text-xs font-bold underline" onClick={() => void api('POST', `${base}/lessons/${l.uuid}/cancel`, {}).then(load).catch((e) => setError(messageOf(e)))}>{t('tch.cancelFree')}</button>}
                            </div>
                        ))}
                    </aside>
                </div>
            )}
        </LearnLayout>
    );
}

function Notes({ notes }: { notes: NonNullable<LessonView['notes']> }) {
    const t = useT();
    return (
        <div className="mt-2 rounded-lg bg-white/70 p-2">
            <p className="text-xs font-bold uppercase tracking-wide">{t('men.notes')}</p>
            <p>{notes.summary}</p>
            {notes.next_steps && <p className="mt-1"><b>{t('men.next')}:</b> {notes.next_steps}</p>}
            {notes.links.length > 0 && <p className="mt-1 flex flex-wrap gap-2">{notes.links.map((l) => <a key={l.type + l.ref} href={l.type === 'career' ? `/learn/careers/${l.ref}` : '/learn/build'} className="font-bold underline">{l.type === 'career' ? '💼' : '🧩'} {l.ref.replace(/-/g, ' ')}</a>)}</p>}
        </div>
    );
}

function Book({ base, mentor, colours, onBooked, onError }: { base: string; mentor: MentorCard; colours: (typeof worlds)['rising']['colors']; onBooked: (l: LessonView) => void; onError: (e: string) => void }) {
    const t = useT();
    const [minutes, setMinutes] = useState<30 | 60>(30);
    const [slot, setSlot] = useState('');
    const [focus, setFocus] = useState('');
    const [note, setNote] = useState('');
    const [busy, setBusy] = useState(false);
    const slots = mentor.slots?.[String(minutes) as '30' | '60'] ?? [];
    const book = async () => {
        setBusy(true);
        try { onBooked((await api<{ data: LessonView }>('POST', `${base}/mentoring`, { mentor_id: mentor.id, focus, starts_at: slot, minutes, note: note || null })).data); } catch (e) { onError(messageOf(e)); } finally { setBusy(false); }
    };
    return (
        <div className="mt-4 space-y-3 rounded-xl p-3" style={{ background: colours.backgroundAlt }}>
            <label className="block text-sm font-bold">{t('men.focus')}
                <input value={focus} maxLength={120} onChange={(e) => setFocus(e.target.value)} placeholder={t('men.focusHint')} className="mt-1 block w-full rounded-lg border px-3 py-2 font-normal" style={{ borderColor: colours.border }} />
            </label>
            <div className="flex gap-2">{([30, 60] as const).map((m) => <button key={m} type="button" aria-pressed={minutes === m} onClick={() => { setMinutes(m); setSlot(''); }} className="rounded-full border px-3 py-1 text-sm font-bold" style={{ borderColor: colours.border, background: minutes === m ? colours.accentSoft : colours.surface }}>{t('men.minutes', { n: m })}</button>)}</div>
            {slots.length === 0 ? <p className="text-sm">{t('men.noSlots')}</p> : (
                <div className="flex flex-wrap gap-2">{slots.slice(0, 12).map((s) => <button key={s} type="button" aria-pressed={slot === s} onClick={() => setSlot(s)} className="rounded-lg border px-2 py-1 text-xs font-bold" style={{ borderColor: colours.border, background: slot === s ? colours.accentSoft : colours.surface }}>{lessonTime(s)}</button>)}</div>
            )}
            <label className="block text-sm font-bold">{t('men.note')}
                <textarea value={note} maxLength={500} rows={2} onChange={(e) => setNote(e.target.value)} className="mt-1 block w-full rounded-lg border px-3 py-2 font-normal" style={{ borderColor: colours.border }} />
            </label>
            <p className="text-xs">{t('men.safety')}</p>
            <button type="button" disabled={busy || !slot || focus.trim().length < 3} onClick={() => void book()} className="rounded-full px-5 py-2 font-bold disabled:opacity-50" style={{ background: colours.primary, color: colours.onPrimary }}>{mentor.volunteer ? t('men.askFree') : t('men.askPaid', { n: rands(minutes === 30 ? mentor.price_30 : mentor.price_60) })}</button>
        </div>
    );
}
