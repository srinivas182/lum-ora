import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import { AvatarFigure } from '../../components/avatar';
import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import PortfolioBody from '../../components/PortfolioBody';
import { api, type PortfolioView } from '../../lib/api';
import { useT } from '../../lib/i18n';

/** My portfolio (Sprint 10C): projects, badges, avatar items and milestones. */
export default function Portfolio({ learner }: LearnPageProps) {
    const t = useT();
    const w = worlds[learner.world.key];
    const [data, setData] = useState<PortfolioView | null>(null);
    const [failed, setFailed] = useState(false);
    useEffect(() => {
        void api<{ data: PortfolioView }>('GET', `/api/v1/learners/${learner.uuid}/portfolio`).then((r) => setData(r.data)).catch(() => setFailed(true));
    }, [learner.uuid]);

    return (
        <LearnLayout title={t('portfolio.title', { name: learner.first_name })} active="portfolio">
            <div className="flex flex-wrap items-center gap-5 rounded-[var(--lm-radius-lg)] border p-5" style={{ borderColor: w.colors.border, background: w.colors.surface }}>
                <AvatarFigure choice={{ ...learner.avatar, pose: 'cheer' }} world={learner.world.key} size={110} />
                <div>
                    <h1 className="font-display text-3xl font-extrabold">{t('portfolio.title', { name: learner.first_name })}</h1>
                    <p style={{ color: w.colors.textMuted }}>{t('portfolio.intro')}</p>
                </div>
            </div>
            {data ? <PortfolioBody data={data} world={learner.world.key} /> : <p role="status" style={{ color: w.colors.textMuted }}>{failed ? t('portfolio.error') : '…'}</p>}
        </LearnLayout>
    );
}
