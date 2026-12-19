import { Link, router } from '@inertiajs/react';
import { sparkStyle } from '@lumora/core';
import { worlds, type WorldKey } from '@lumora/tokens';
import { QuestionView } from './questions';
import type { Response } from '@lumora/core';
import { useEffect, useState } from 'react';
import { api, messageOf, type DiscoveryFinish, type DiscoveryPlay } from '../lib/api';
import { useLocale, useT } from '../lib/i18n';
import { speak, stopSpeaking } from '../lib/speech';
import { Alert, Lumi } from './ui';

/**
 * Playing a discovery activity (Sprint 7C; play tasks in 8A), one question at
 * a time, the same as the app. Used by Explore and by the onboarding step.
 */
export function DiscoveryPlay({ learnerUuid, world, activityUuid, onFinished, embedded = false }: { learnerUuid: string; world: WorldKey; activityUuid: string; onFinished?: (done: DiscoveryFinish) => void; embedded?: boolean }) {
    const t = useT();
    const locale = useLocale();
    const w = worlds[world];
    const base = `/api/v1/learners/${learnerUuid}/discovery`;
    const [play, setPlay] = useState<DiscoveryPlay | null>(null);
    const [index, setIndex] = useState(0);
    const [feedback, setFeedback] = useState<boolean | null>(null);
    const [done, setDone] = useState<DiscoveryFinish | null>(null);
    const [error, setError] = useState<string>();
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        void api<{ data: DiscoveryPlay }>('POST', `${base}/${activityUuid}/attempts?lang=${locale}`).then((r) => {
            setPlay(r.data);
            const next = r.data.items.findIndex((i) => !r.data.answered.includes(i.id));
            setIndex(next === -1 ? r.data.items.length - 1 : next);
        }).catch((e) => setError(messageOf(e)));
        return () => stopSpeaking();
    }, [base, activityUuid, locale]);

    const item = play?.items[index];
    useEffect(() => { if (item && world === 'little') speak(item.prompt, locale); }, [item, world, locale]);

    async function choose(option: number | null, response?: Response) {
        if (!play || !item || busy) return;
        setBusy(true);
        try {
            const r = await api<{ data: { correct: boolean | null } }>('POST', `${base}/attempts/${play.attempt}/responses?lang=${locale}`, option !== null ? { item: item.id, option } : { item: item.id, response });
            if (r.data.correct !== null) {
                setFeedback(r.data.correct);
                if (world === 'little') speak(t(r.data.correct ? 'discovery.right' : 'discovery.tryagain'), locale);
                await new Promise((res) => setTimeout(res, 1400));
                setFeedback(null);
            }
            if (index + 1 < play.items.length) setIndex(index + 1);
            else {
                const f = await api<{ data: DiscoveryFinish }>('POST', `${base}/attempts/${play.attempt}/finish?lang=${locale}`);
                setDone(f.data);
                onFinished?.(f.data);
                if (world === 'little') speak(f.data.areas[0]?.says ?? t('discovery.finish.none'), locale);
            }
        } catch (e) {
            setError(messageOf(e));
        } finally {
            setBusy(false);
        }
    }

    return (
        <div className="space-y-5">
            {error && <Alert tone="error">{error}</Alert>}
            {done ? (
                <section aria-live="polite" className="space-y-4 text-center">
                    <div className="flex justify-center"><Lumi size={120} mood="celebrating" /></div>
                    <h1 className="font-display text-3xl font-extrabold">{done.areas.length ? t('discovery.finish.title') : t('discovery.finish.none')}</h1>
                    <ul className="flex flex-wrap justify-center gap-4">
                        {done.areas.map((a) => (
                            <li key={a.key} className="flex w-40 flex-col items-center gap-2 border p-4" style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg }}>
                                <span aria-hidden className="flex h-16 w-16 items-center justify-center rounded-full text-3xl" style={{ background: `${a.colour}44`, boxShadow: `0 0 ${sparkStyle(a.glow).rays * 4}px ${a.colour}` }}>{a.icon}</span>
                                <span className="font-display font-extrabold">{a.name}</span>
                                {world !== 'little' && <span className="text-sm" style={{ color: w.colors.textMuted }}>{a.says}</span>}
                            </li>
                        ))}
                    </ul>
                    {!embedded && <div className="flex flex-wrap justify-center gap-3">
                        <Link href="/learn/explore" className="rounded-full px-6 py-3 font-display font-extrabold" style={{ background: w.colors.primary, color: w.colors.onPrimary }}>{t('discovery.finish.map')}</Link>
                        <Link href="/learn/home" className="rounded-full border px-6 py-3 font-bold" style={{ borderColor: w.colors.border }}>🏠</Link>
                    </div>}
                </section>
            ) : play && item ? (
                <section aria-label={play.title} className="space-y-5">
                    <div className="flex items-center gap-3">
                        <div className="h-3 flex-1 rounded-full" style={{ background: w.colors.border }} role="progressbar" aria-valuemin={0} aria-valuemax={play.items.length} aria-valuenow={index + 1} aria-label={t('discovery.step', { n: index + 1, total: play.items.length })}>
                            <div className="h-3 rounded-full" style={{ width: `${((index + 1) / play.items.length) * 100}%`, background: w.colors.primary }} />
                        </div>
                        <span className="text-sm font-bold" style={{ color: w.colors.textMuted }}>{t('discovery.step', { n: index + 1, total: play.items.length })}</span>
                    </div>
                    {index === 0 && world !== 'little' && <p style={{ color: w.colors.textMuted }}>{play.intro}</p>}
                    {item.image && <img src={item.image} alt="" className="mx-auto max-h-56 rounded-3xl" />}
                    <div className="flex items-start gap-3">
                        <h1 className={`flex-1 font-display font-extrabold ${world === 'little' ? 'text-3xl' : 'text-2xl'}`}>{item.prompt}</h1>
                        <button type="button" onClick={() => speak(item.prompt, locale)} className="rounded-full border px-3 py-2 font-bold" style={{ borderColor: w.colors.border }} aria-label={t('discovery.listen')}>🔊</button>
                    </div>
                    {feedback !== null && (
                        <p role="status" className="rounded-2xl p-3 font-bold" style={{ background: w.colors.accentSoft }}>{t(feedback ? 'discovery.right' : 'discovery.tryagain')}</p>
                    )}
                    {item.question ? (
                        <QuestionView key={item.id} question={item.question} world={world} disabled={busy || feedback !== null} onAnswer={(r) => void choose(null, r)} />
                    ) : (
                    <ul className={`grid gap-3 ${world === 'little' ? 'grid-cols-2 sm:grid-cols-3' : 'sm:grid-cols-2'}`}>
                        {item.options.map((o) => (
                            <li key={o.id}>
                                <button type="button" disabled={busy || feedback !== null} onClick={() => void choose(o.id)}
                                    className={`flex w-full items-center gap-3 border p-4 text-left font-bold shadow-sm transition hover:-translate-y-0.5 disabled:opacity-60 ${world === 'little' ? 'flex-col justify-center text-center text-xl' : 'text-lg'}`}
                                    style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg, minHeight: world === 'little' ? 160 : w.touchTarget + 16 }}>
                                    {o.image ? <img src={o.image} alt="" className={world === 'little' ? 'h-24 w-24 rounded-2xl object-cover' : 'h-12 w-12 rounded-xl object-cover'} />
                                        : o.icon && <span aria-hidden className={world === 'little' ? 'text-6xl' : 'text-3xl'}>{o.icon}</span>}
                                    {o.label}
                                </button>
                            </li>
                        ))}
                    </ul>
                    )}
                    {index > 0 && !embedded && <button type="button" className="text-sm font-bold underline" onClick={() => router.visit('/learn/explore')}>{t('strengths.close')}</button>}
                </section>
            ) : !error && <p>…</p>}
        </div>
    );
}
