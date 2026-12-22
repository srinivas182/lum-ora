import { useEffect, useState } from 'react';
import { api, messageOf, type HelpNowHome, type LessonView, type TeacherRating } from '../lib/api';
import { tr } from '../lib/i18n';

/**
 * Sprint 18A on the website: Help Now for learners, star ratings for
 * finished sessions, and the rating line on teacher cards. Same flow as the app.
 */

type Colours = { primary: string; onPrimary: string; surface: string; border: string; backgroundAlt: string; textMuted: string; accentSoft: string; accentText: string };

export function HelpNowCard({ base, colours, summary, onMatched }: { base: string; colours: Colours; summary?: string | null; onMatched?: () => void }) {
    const [home, setHome] = useState<HelpNowHome | null>(null);
    const [subject, setSubject] = useState('');
    const [question, setQuestion] = useState('');
    const [error, setError] = useState<string | null>(null);
    const [now, setNow] = useState(() => Date.now());
    const load = () => void api<{ data: HelpNowHome }>('GET', `${base}/help-now`).then((r) => { setHome(r.data); setSubject((s) => s || r.data.subjects[0]?.code || ''); }).catch((e) => setError(messageOf(e)));
    useEffect(load, [base]); // eslint-disable-line react-hooks/exhaustive-deps

    const req = home?.request ?? null;
    useEffect(() => {
        if (req?.status !== 'open') return;
        const tick = setInterval(() => setNow(Date.now()), 1000);
        const poll = setInterval(() => {
            void api<{ data: NonNullable<HelpNowHome['request']> }>('GET', `${base}/help-now/${req.uuid}`).then((r) => {
                setHome((h) => (h ? { ...h, request: r.data } : h));
                if (r.data.status === 'matched') onMatched?.();
            });
        }, 4000);
        return () => { clearInterval(tick); clearInterval(poll); };
    }, [req?.uuid, req?.status, base, onMatched]);

    if (!home) return null;
    const ask = async () => {
        setError(null);
        try {
            const r = await api<{ data: NonNullable<HelpNowHome['request']> }>('POST', `${base}/help-now`, { subject, question, lum_summary: summary ?? null });
            setHome({ ...home, request: r.data });
        } catch (e) { setError(messageOf(e)); }
    };
    const price = home.price_cents / 100;
    const box = { background: colours.surface, borderColor: colours.border };
    return (
        <section className="space-y-3 rounded-3xl border p-4" style={box} aria-live="polite">
            <div className="flex items-center justify-between gap-2">
                <h2 className="font-display text-xl font-extrabold">⚡ {tr('help.title')}</h2>
                {home.teachers_on_duty > 0 && <span className="rounded-full px-3 py-1 text-xs font-bold" style={{ background: colours.accentSoft }}>{tr('help.onDuty', { n: home.teachers_on_duty })}</span>}
            </div>
            <p className="text-sm">{tr('help.intro', { n: home.minutes })}</p>
            {!home.allowed ? <p className="text-sm font-bold">{tr('help.needsParent')}</p>
                : req?.status === 'open' ? (
                    <div className="space-y-2">
                        <p className="font-bold">{tr('help.waiting', { s: Math.max(0, Math.round((new Date(req.expires_at).getTime() - now) / 1000)) })}</p>
                        <button type="button" className="text-sm font-bold underline" onClick={() => void api('POST', `${base}/help-now/${req.uuid}/cancel`).then(load)}>{tr('help.cancel')}</button>
                    </div>
                ) : req?.status === 'matched' && req.lesson && req.lesson.can_join ? (
                    <div className="space-y-2">
                        <p className="font-bold">{tr('help.matched', { name: req.lesson.teacher.name })}</p>
                        <a href={`/learn/lessons/${req.lesson.uuid}/room`} className="inline-block rounded-full px-5 py-2 font-bold" style={{ background: colours.primary, color: colours.onPrimary }}>{tr('help.join')}</a>
                    </div>
                ) : home.teachers_on_duty === 0 || home.subjects.length === 0 ? <p className="text-sm">{tr('help.noneOnDuty')}</p> : (
                    <div className="space-y-2">
                        {req?.status === 'expired' && <p className="text-sm font-bold">{tr('help.expired')}</p>}
                        <label className="block text-sm font-bold">{tr('help.subject')}
                            <select value={subject} onChange={(e) => setSubject(e.target.value)} className="mt-1 block w-full rounded-xl border px-2 py-2 font-normal" style={{ borderColor: colours.border }}>
                                {home.subjects.map((s) => <option key={s.code} value={s.code}>{s.name}</option>)}
                            </select>
                        </label>
                        <label className="block text-sm font-bold">{tr('help.question')}
                            <textarea value={question} onChange={(e) => setQuestion(e.target.value)} maxLength={1000} rows={2} className="mt-1 block w-full rounded-xl border p-2 font-normal" style={{ borderColor: colours.border }} />
                        </label>
                        {home.wallet_cents < home.price_cents && <p className="text-sm font-bold" style={{ color: colours.accentText }}>{tr('help.walletLow', { price })}</p>}
                        <button type="button" disabled={question.trim().length < 5 || !subject || home.wallet_cents < home.price_cents} onClick={() => void ask()}
                            className="rounded-full px-5 py-2 font-bold disabled:opacity-50" style={{ background: colours.primary, color: colours.onPrimary }}>{tr('help.ask', { price })}</button>
                    </div>
                )}
            {error && <p role="alert" className="text-sm font-bold" style={{ color: colours.accentText }}>{error}</p>}
        </section>
    );
}

/** Five tappable stars and an optional comment; shown only for verified sessions. */
export function RateLesson({ base, lesson, onDone }: { base: string; lesson: LessonView; onDone: () => void }) {
    const [open, setOpen] = useState(false);
    const [stars, setStars] = useState(0);
    const [comment, setComment] = useState('');
    const [error, setError] = useState<string | null>(null);
    if (!lesson.can_review) return null;
    if (!open) return <button type="button" className="mr-3 text-xs font-bold underline" onClick={() => setOpen(true)}>{tr('rate.cta')}</button>;
    return (
        <div className="mt-2 space-y-2 rounded-2xl bg-white/70 p-2">
            <p className="text-sm font-bold">{tr('rate.title')}</p>
            <div className="flex gap-1" role="radiogroup" aria-label={tr('rate.title')}>
                {[1, 2, 3, 4, 5].map((n) => (
                    <button key={n} type="button" role="radio" aria-checked={stars === n} aria-label={tr('rate.stars', { n })} onClick={() => setStars(n)} className="text-2xl leading-none" style={{ color: n <= stars ? '#F5B301' : '#C9CED6' }}>★</button>
                ))}
            </div>
            <textarea value={comment} onChange={(e) => setComment(e.target.value)} maxLength={500} rows={2} placeholder={tr('rate.comment')} aria-label={tr('rate.comment')} className="block w-full rounded-xl border border-lumora-line p-2 text-sm" />
            <button type="button" disabled={stars === 0} className="rounded-full bg-lumora-charcoal px-4 py-1.5 text-sm font-bold text-white disabled:opacity-50"
                onClick={() => void api('POST', `${base}/lessons/${lesson.uuid}/review`, { rating: stars, comment: comment.trim() || null }).then(onDone).catch((e) => setError(messageOf(e)))}>{tr('rate.send')}</button>
            {error && <p role="alert" className="text-xs font-bold text-red-700">{error}</p>}
        </div>
    );
}

export function RatingLine({ rating }: { rating: TeacherRating }) {
    return rating.average !== null
        ? <span className="text-sm font-bold"><span aria-hidden style={{ color: '#F5B301' }}>★</span> {rating.average.toFixed(1)} <span className="font-normal">· {tr('rate.reviews', { n: rating.count })}</span></span>
        : <span className="text-sm">{tr('rate.new')}</span>;
}
