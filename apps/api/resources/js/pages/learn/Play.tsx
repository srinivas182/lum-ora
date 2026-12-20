import { Link } from '@inertiajs/react';
import { GAMES, GAME_ICON } from '@lumora/core';
import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { api, type GamesView } from '../../lib/api';
import { useT } from '../../lib/i18n';
import { speak } from '../../lib/speech';

/** Play and learn (Sprint 11A): the four early learning games, the same as the app. */
export default function Play({ learner }: LearnPageProps) {
    const t = useT();
    const w = worlds[learner.world.key];
    const [view, setView] = useState<GamesView | null>(null);
    useEffect(() => { void api<{ data: GamesView }>('GET', `/api/v1/learners/${learner.uuid}/games`).then((r) => setView(r.data)).catch(() => undefined); }, [learner.uuid]);
    return (
        <LearnLayout title={t('games.title')} active="home">
            <h1 className="font-display text-4xl font-extrabold">{t('games.title')}</h1>
            <div className="grid grid-cols-2 gap-4">
                {GAMES.map((g) => (
                    <Link key={g} href={`/learn/play/${g}`} onClick={() => speak(t(`games.${g}`), learner.home_language)}
                        className="flex min-h-44 flex-col items-center justify-center gap-3 border-2 p-6 font-display text-3xl font-extrabold motion-safe:transition motion-safe:hover:-translate-y-1 focus-visible:outline focus-visible:outline-4"
                        style={{ background: w.colors.surface, borderColor: w.colors.border, borderRadius: w.radius.lg }}>
                        <span aria-hidden className="text-7xl">{GAME_ICON[g]}</span>
                        {t(`games.${g}`)}
                        {view && <span className="text-xs font-bold" style={{ color: w.colors.textMuted }}>{t('games.grownups', { level: view.games[g].level, max: view.games[g].max })}</span>}
                    </Link>
                ))}
            </div>
        </LearnLayout>
    );
}
