import { Link } from '@inertiajs/react';
import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import { AvatarFigure } from '../../components/avatar';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { Lumi } from '../../components/ui';
import { api, type AvatarState } from '../../lib/api';
import { speak } from '../../lib/speech';

const greeting = () => {
    const h = new Date().getHours();
    return h < 12 ? 'Good morning' : h < 18 ? 'Good afternoon' : 'Good evening';
};

/** Learner home on the website, per world (Design D), same content as the app. */
export default function Home({ learner }: LearnPageProps) {
    const world = learner.world.key;
    const w = worlds[world];
    const name = learner.display_name;
    const line = world === 'little' ? `Hi ${name}! Tap a picture to play.` : world === 'rising' ? `Hi ${name}! Your learning path starts after onboarding.` : `Hi ${name}, I'm Lumi, your coach.`;
    const [grew, setGrew] = useState<AvatarState | null>(null);

    useEffect(() => {
        if (world === 'little') speak(line, learner.home_language);
        if (learner.avatar_set) api<{ data: AvatarState }>('GET', `/api/v1/learners/${learner.uuid}/avatar`).then((r) => r.data.grew_up && setGrew(r.data)).catch(() => undefined);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const doors = [
        { key: 'explore', label: 'Explore', icon: '🧭' },
        { key: 'learn', label: 'Learn', icon: '📘' },
        { key: 'build', label: 'Build', icon: '🧩' },
    ];

    return (
        <LearnLayout title="Home" active="home">
            <p className="text-sm font-bold" style={{ color: w.colors.textMuted }}>{greeting()}</p>

            {!learner.avatar_set && (
                <Link href="/learn/avatar" className="block rounded-3xl p-4 font-bold" style={{ background: w.colors.accentSoft }}>
                    {world === 'little' ? 'Tap here to make your avatar!' : 'Make your avatar: choose your hair, clothes and style.'}
                </Link>
            )}

            {grew?.grew_up && (
                <button type="button" onClick={() => { setGrew(null); void api('POST', `/api/v1/learners/${learner.uuid}/avatar/seen`); }} className="flex w-full flex-col items-center gap-2 rounded-3xl border-2 bg-white p-4" style={{ borderColor: w.colors.accent }}>
                    <span className="font-display text-xl font-extrabold">Your avatar grew up too!</span>
                    <span className="flex items-center gap-4">
                        <AvatarFigure choice={grew.choice} world={grew.grew_up.from} size={100} />
                        <span className="font-display text-3xl" style={{ color: w.colors.accent }}>→</span>
                        <AvatarFigure choice={grew.choice} world={grew.grew_up.to} size={100} />
                    </span>
                </button>
            )}

            <div className="flex items-center gap-4 rounded-[var(--lm-radius-lg)] border p-4" style={{ background: world === 'little' ? w.colors.accentSoft : w.colors.surface, borderColor: w.colors.border }}>
                <Lumi size={world === 'little' ? 96 : 72} />
                <p className="font-display text-lg font-extrabold">{line}</p>
                {world !== 'future' && <button type="button" aria-label="Read aloud" onClick={() => speak(line, learner.home_language)} className="ml-auto rounded-full p-2 text-xl">🔊</button>}
            </div>

            {world === 'future' && (
                <div className="flex items-center justify-between rounded-full border px-5 py-3" style={{ background: w.colors.surface, borderColor: w.colors.border, color: w.colors.textMuted }}>
                    <span>✦ Ask Lumi anything…</span><span className="text-xs font-bold">Lum AI arrives in Sprint 5</span>
                </div>
            )}

            <div className={world === 'little' ? 'grid grid-cols-3 gap-4' : 'grid gap-3 sm:grid-cols-3'}>
                {doors.map((d) => (
                    <Link key={d.key} href={`/learn/${d.key}`} className="flex flex-col items-center justify-center gap-2 rounded-[var(--lm-radius-lg)] border p-6 font-display text-xl font-extrabold transition motion-safe:hover:-translate-y-1"
                        style={{ background: w.colors.surface, borderColor: w.colors.border, minHeight: world === 'little' ? 160 : 110 }}>
                        <span aria-hidden className={world === 'little' ? 'text-6xl' : 'text-4xl'}>{d.icon}</span>{d.label}
                    </Link>
                ))}
            </div>
        </LearnLayout>
    );
}
