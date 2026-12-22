import { lessonTime, rands, sastDay } from '@lumora/core';
import { worlds } from '@lumora/tokens';
import { useEffect, useMemo, useState } from 'react';
import { HelpNowCard, RateLesson, RatingLine } from '../../components/HelpNow';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { api, type AskTeacherHome, type LessonView, type TeacherCard, type TeacherDetail } from '../../lib/api';
import { useT } from '../../lib/i18n';

const LANG: Record<string, string> = { en: 'English', zu: 'isiZulu', xh: 'isiXhosa', af: 'Afrikaans', st: 'Sesotho', tn: 'Setswana', nso: 'Sepedi', ts: 'Xitsonga', ss: 'siSwati', ve: 'Tshivenda', nr: 'isiNdebele' };

/**
 * Ask a Teacher (Sprint 17A), the same as the app: find a checked teacher,
 * pick a free time, book (under 13 the grown-up approves), and see your
 * lessons. The price is held from the family lesson wallet.
 */
export default function Teachers({ learner }: LearnPageProps) {
    const t = useT();
    const tk = (key: string) => t(key as Parameters<typeof t>[0]);
    const w = worlds[learner.world.key];
    const base = `/api/v1/learners/${learner.uuid}`;
    const [home, setHome] = useState<AskTeacherHome | null>(null);
    const [filters, setFilters] = useState({ subject: '', language: '', q: '' });
    const [subjects, setSubjects] = useState<{ code: string; name: string }[]>([]);
    const [open, setOpen] = useState<TeacherDetail | null>(null);
    const [disputing, setDisputing] = useState<string | null>(null);
    const [reason, setReason] = useState('');
    const [message, setMessage] = useState<string | null>(null);
    // Sprint 17C: a summary the learner approved in Lum AI ("Ask a teacher").
    const [handoff, setHandoff] = useState<{ summary: string; subject: string | null } | null>(() => {
        try { return JSON.parse(sessionStorage.getItem('lumora.handoff') ?? 'null'); } catch { return null; }
    });
    useEffect(() => { if (handoff?.subject) setFilters((f) => ({ ...f, subject: handoff.subject ?? '' })); }, []); // eslint-disable-line react-hooks/exhaustive-deps
    const dropHandoff = () => { try { sessionStorage.removeItem('lumora.handoff'); } catch { /* storage unavailable */ } setHandoff(null); };
    const watch = async (l: LessonView) => {
        try { window.open((await api<{ data: { url: string } }>('GET', `${base}/lessons/${l.uuid}/recording`)).data.url, '_blank', 'noopener'); } catch (e) { setMessage(e instanceof Error ? e.message : String(e)); }
    };

    const load = () => {
        const p = new URLSearchParams(Object.entries(filters).filter(([, v]) => v) as [string, string][]);
        void api<{ data: AskTeacherHome }>('GET', `${base}/teachers?${p.toString()}`).then((r) => {
            setHome(r.data);
            if (!filters.subject) setSubjects(Array.from(new Map(r.data.teachers.flatMap((x) => x.subjects).map((s) => [s.code, s])).values()).sort((a, b) => a.name.localeCompare(b.name)));
        });
    };
    useEffect(load, [base, filters]); // eslint-disable-line react-hooks/exhaustive-deps

    const cancel = async (l: LessonView) => {
        if (!l.free_cancel && !window.confirm(t('tch.cancelLate'))) return;
        await api('POST', `${base}/lessons/${l.uuid}/cancel`);
        load();
    };
    const box = { background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg };
    const select = 'mt-1 block w-full rounded-xl border px-2 py-2 font-normal';

    return (
        <LearnLayout title={t('tch.title')} active="explore">
            <h1 className="font-display text-3xl font-extrabold">{t('tch.title')}</h1>
            <p className="mt-1 max-w-3xl">{t('tch.intro')}</p>
            {handoff && !open && (
                <div className="mt-3 rounded-xl p-3" style={{ background: w.colors.backgroundAlt }}>
                    <p className="text-sm font-bold">{t('room.handoffTitle')}</p>
                    <p className="text-sm">“{handoff.summary}”</p>
                    <button type="button" className="text-xs font-bold underline" onClick={dropHandoff}>{t('room.handoffDrop')}</button>
                </div>
            )}
            {message && <p role="status" className="mt-3 rounded-xl p-3 font-bold" style={{ background: w.colors.accentSoft }}>{message}</p>}
            {home && (
                <div className="mt-5 grid gap-6 lg:grid-cols-[1fr_20rem]">
                    <div className="space-y-4">
                        {open ? (
                            <Booking teacher={open} home={home} base={base} t={t} w={w} onBack={() => setOpen(null)} lumSummary={handoff?.summary ?? null}
                                onDone={(msg) => { setOpen(null); setMessage(msg); dropHandoff(); load(); }} />
                        ) : (
                            <>
                                <section className="grid gap-3 border p-4 sm:grid-cols-3" style={box}>
                                    <label className="text-sm font-bold">{t('tch.subject')}
                                        <select value={filters.subject} onChange={(e) => setFilters({ ...filters, subject: e.target.value })} className={select} style={{ borderColor: w.colors.border }}>
                                            <option value="">{t('tch.any')}</option>
                                            {subjects.map((s) => <option key={s.code} value={s.code}>{s.name}</option>)}
                                        </select>
                                    </label>
                                    <label className="text-sm font-bold">{t('tch.language')}
                                        <select value={filters.language} onChange={(e) => setFilters({ ...filters, language: e.target.value })} className={select} style={{ borderColor: w.colors.border }}>
                                            <option value="">{t('tch.any')}</option>
                                            {Object.entries(LANG).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                                        </select>
                                    </label>
                                    <label className="text-sm font-bold">{t('tch.search')}
                                        <input value={filters.q} maxLength={60} onChange={(e) => setFilters({ ...filters, q: e.target.value })} className={select} style={{ borderColor: w.colors.border }} />
                                    </label>
                                </section>
                                {home.teachers.length === 0 && <p className="font-bold">{t('tch.none')}</p>}
                                <ul className="grid gap-3 sm:grid-cols-2">
                                    {home.teachers.map((x) => <TeacherTile key={x.id} x={x} t={t} w={w} onOpen={() => void api<{ data: TeacherDetail }>('GET', `${base}/teachers/${x.id}`).then((r) => setOpen(r.data))} />)}
                                </ul>
                            </>
                        )}
                    </div>
                    <div className="space-y-4">
                    <HelpNowCard base={base} colours={w.colors} summary={handoff?.summary ?? null} onMatched={load} />
                    <aside className="space-y-3 border p-4" style={box}>
                        <h2 className="font-display text-xl font-extrabold">{t('tch.lessons')}</h2>
                        <p className="text-sm font-bold">{t('tch.wallet', { n: rands(home.wallet_cents) })}</p>
                        {home.lessons.upcoming.length + home.lessons.past.length === 0 && <p className="text-sm" style={{ color: w.colors.textMuted }}>{t('tch.noLessons')}</p>}
                        {home.lessons.upcoming.length > 0 && <h3 className="text-xs font-bold uppercase tracking-wide" style={{ color: w.colors.textMuted }}>{t('tch.upcoming')}</h3>}
                        {home.lessons.upcoming.map((l) => (
                            <div key={l.uuid} className="rounded-xl p-3" style={{ background: w.colors.backgroundAlt }}>
                                <p className="font-bold">{lessonTime(l.starts_at)}</p>
                                <p className="text-sm">{l.subject} {t('tch.with', { name: l.teacher.name })} · {tk(`tch.st.${l.status}`)}</p>
                                {l.can_join && <a href={`/learn/lessons/${l.uuid}/room`} className="my-2 mr-3 inline-block rounded-full px-4 py-1.5 text-sm font-bold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{t('room.join')}</a>}
                                {!l.can_join && l.status === 'confirmed' && <p className="text-xs" style={{ color: w.colors.textMuted }}>{t('room.joinSoon')}</p>}
                                {l.can_cancel && <button type="button" className="mt-1 text-xs font-bold underline" onClick={() => void cancel(l)}>{l.free_cancel ? t('tch.cancelFree') : t('tch.cancel')}</button>}
                            </div>
                        ))}
                        {home.lessons.past.length > 0 && <h3 className="text-xs font-bold uppercase tracking-wide" style={{ color: w.colors.textMuted }}>{t('tch.past')}</h3>}
                        {home.lessons.past.slice(0, 8).map((l) => (
                            <div key={l.uuid} className="text-sm">
                                <p>{lessonTime(l.starts_at)} · {l.subject} · {tk(`tch.st.${l.status}`)}</p>
                                <RateLesson base={base} lesson={l} onDone={() => { setMessage(t('rate.thanks')); load(); }} />
                                {l.has_recording && <button type="button" className="mr-3 text-xs font-bold underline" onClick={() => void watch(l)}>{t('room.watch')}</button>}
                                {l.status === 'completed' && l.dispute_until && new Date(l.dispute_until) > new Date() && (
                                    <button type="button" className="text-xs font-bold underline" onClick={() => setDisputing(disputing === l.uuid ? null : l.uuid)}>{t('tch.question2')}</button>
                                )}
                                {disputing === l.uuid && (
                                    <div className="mt-1 space-y-2">
                                        <textarea value={reason} onChange={(e) => setReason(e.target.value)} maxLength={1000} rows={3} aria-label={t('tch.questionAsk')} placeholder={t('tch.questionAsk')} className="w-full rounded-2xl border border-lumora-line p-2 text-sm" />
                                        <button type="button" disabled={reason.trim().length < 10} className="rounded-full bg-lumora-charcoal px-4 py-1.5 text-sm font-bold text-white disabled:opacity-50"
                                            onClick={() => void api('POST', `${base}/lessons/${l.uuid}/dispute`, { reason }).then(() => { setDisputing(null); setReason(''); setMessage(t('tch.questionSent')); load(); })}>{t('tch.question2')}</button>
                                    </div>
                                )}
                            </div>
                        ))}
                    </aside>
                    </div>
                </div>
            )}
        </LearnLayout>
    );
}

type T = ReturnType<typeof useT>;
type W = (typeof worlds)['future'];

function TeacherTile({ x, t, w, onOpen }: { x: TeacherCard; t: T; w: W; onOpen: () => void }) {
    return (
        <li className="flex flex-col gap-2 border p-4" style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg }}>
            <div className="flex items-center gap-3">
                <span aria-hidden className="grid h-12 w-12 flex-none place-items-center rounded-full font-display text-lg font-extrabold" style={{ background: w.colors.accentSoft }}>{x.initials}</span>
                <div>
                    <p className="font-display text-lg font-extrabold">{x.name}</p>
                    <p className="text-sm">{x.subjects.map((s) => s.name).join(', ')}</p>
                </div>
            </div>
            <p className="text-sm" style={{ color: w.colors.textMuted }}>{t('tch.languages', { langs: x.languages.map((l) => LANG[l] ?? l).join(', ') })}{x.lessons_taught ? ` · ${t('tch.taught', { n: x.lessons_taught })}` : ''}</p>
            <RatingLine rating={x.rating} />
            <p className="text-sm font-bold">{t('tch.rate', { n: x.hourly_rate })} · {x.next_free ? t('tch.next', { when: lessonTime(x.next_free) }) : t('tch.noTimes')}</p>
            <button type="button" onClick={onOpen} className="mt-auto rounded-2xl px-4 py-2 font-bold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{t('tch.view')}</button>
        </li>
    );
}

function Booking({ teacher, home, base, t, w, onBack, onDone, lumSummary }: { teacher: TeacherDetail; home: AskTeacherHome; base: string; t: T; w: W; onBack: () => void; onDone: (msg: string) => void; lumSummary: string | null }) {
    const [summary, setSummary] = useState(lumSummary ?? '');
    const [minutes, setMinutes] = useState<30 | 60>(60);
    const [slot, setSlot] = useState<string | null>(null);
    const [subject, setSubject] = useState(teacher.subjects[0]?.code ?? '');
    const [note, setNote] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const price = minutes === 60 ? teacher.price_60 : teacher.price_30;
    const days = useMemo(() => {
        const m = new Map<string, string[]>();
        for (const s of teacher.slots[String(minutes) as '30' | '60']) m.set(sastDay(s), [...(m.get(sastDay(s)) ?? []), s]);
        return Array.from(m.entries());
    }, [teacher, minutes]);
    const short = !home.needs_parent && home.wallet_cents < price;
    const book = async () => {
        if (!slot) return;
        setBusy(true);
        setError(null);
        try {
            const r = await api<{ data: LessonView }>('POST', `${base}/lessons`, { teacher_id: teacher.id, subject, starts_at: slot, minutes, note: note || null, lum_summary: summary.trim() || null });
            onDone(r.data.status === 'awaiting_parent' ? t('tch.requested') : t('tch.booked'));
        } catch (e) {
            setError(e instanceof Error ? e.message : String(e));
        } finally {
            setBusy(false);
        }
    };
    return (
        <section className="space-y-4 border p-5" style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg }}>
            <button type="button" onClick={onBack} className="font-bold underline" style={{ color: w.colors.accentText }}>← {t('tch.back')}</button>
            <div className="flex items-center gap-3">
                <span aria-hidden className="grid h-14 w-14 place-items-center rounded-full font-display text-xl font-extrabold" style={{ background: w.colors.accentSoft }}>{teacher.initials}</span>
                <div>
                    <h2 className="font-display text-2xl font-extrabold">{teacher.name}</h2>
                    <RatingLine rating={teacher.rating} />
                    <p className="text-sm">{t('tch.rate', { n: teacher.hourly_rate })} · {t('tch.languages', { langs: teacher.languages.map((l) => LANG[l] ?? l).join(', ') })}</p>
                </div>
            </div>
            {teacher.bio && <p>{teacher.bio}</p>}
            <div className="grid gap-3 sm:grid-cols-2">
                <label className="text-sm font-bold">{t('tch.subject')}
                    <select value={subject} onChange={(e) => setSubject(e.target.value)} className="mt-1 block w-full rounded-xl border px-2 py-2 font-normal" style={{ borderColor: w.colors.border }}>
                        {teacher.subjects.map((s) => <option key={s.code} value={s.code}>{s.name}</option>)}
                    </select>
                </label>
                <fieldset>
                    <legend className="text-sm font-bold">{t('tch.length')}</legend>
                    <div className="mt-1 flex gap-2">
                        {([30, 60] as const).map((m) => (
                            <button key={m} type="button" aria-pressed={minutes === m} onClick={() => { setMinutes(m); setSlot(null); }} className="rounded-full border px-4 py-2 text-sm font-bold"
                                style={{ borderColor: minutes === m ? w.colors.primary : w.colors.border, background: minutes === m ? w.colors.accentSoft : w.colors.surface }}>{t('tch.min', { n: m })} · R{rands(m === 60 ? teacher.price_60 : teacher.price_30)}</button>
                        ))}
                    </div>
                </fieldset>
            </div>
            <fieldset>
                <legend className="text-sm font-bold">{t('tch.pickTime')}</legend>
                {days.length === 0 && <p className="text-sm">{t('tch.noTimes')}</p>}
                <div className="mt-2 space-y-2">
                    {days.map(([day, times]) => (
                        <div key={day} className="flex flex-wrap items-center gap-2">
                            <span className="w-24 text-sm font-bold">{day}</span>
                            {times.map((s) => (
                                <button key={s} type="button" aria-pressed={slot === s} onClick={() => setSlot(s)} className="rounded-full border px-3 py-1 text-sm font-bold"
                                    style={{ borderColor: slot === s ? w.colors.primary : w.colors.border, background: slot === s ? w.colors.primary : w.colors.surface, color: slot === s ? w.colors.onPrimary : w.colors.text }}>
                                    {lessonTime(s).split(', ')[1]}
                                </button>
                            ))}
                        </div>
                    ))}
                </div>
            </fieldset>
            {lumSummary !== null && (
                <label className="block text-sm font-bold">{t('room.handoffTitle')}
                    <span className="block text-xs font-normal" style={{ color: w.colors.textMuted }}>{t('room.handoffBody')}</span>
                    <textarea value={summary} onChange={(e) => setSummary(e.target.value)} maxLength={1500} rows={3} className="mt-1 block w-full rounded-xl border p-2 font-normal" style={{ borderColor: w.colors.border }} />
                </label>
            )}
            <label className="block text-sm font-bold">{t('tch.question')}
                <textarea value={note} onChange={(e) => setNote(e.target.value)} maxLength={500} rows={3} className="mt-1 block w-full rounded-xl border p-2 font-normal" style={{ borderColor: w.colors.border }} />
            </label>
            {home.needs_parent ? <p className="text-sm font-bold">{t('tch.needsParent')}</p> : <p className="text-sm">{t('tch.wallet', { n: rands(home.wallet_cents) })}</p>}
            {short && <p className="text-sm font-bold" style={{ color: w.colors.accentText }}>{t('tch.walletLow')}</p>}
            {error && <p role="alert" className="text-sm font-bold" style={{ color: w.colors.accentText }}>{error}</p>}
            <button type="button" disabled={!slot || busy || short} onClick={() => void book()} className="rounded-2xl px-5 py-3 font-bold disabled:opacity-50" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>
                {t('tch.book', { price: rands(price) })}
            </button>
        </section>
    );
}
