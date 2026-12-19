import LearnLayout, { type LearnPageProps } from '../../components/LearnLayout';
import { DiscoveryPlay } from '../../components/DiscoveryPlay';
import { useT } from '../../lib/i18n';

/** Playing a discovery activity from Explore (Sprint 7C). */
export default function Discover({ learner, activityUuid }: LearnPageProps & { activityUuid: string }) {
    const t = useT();
    return (
        <LearnLayout title={t('discovery.title')} active="explore">
            <DiscoveryPlay learnerUuid={learner.uuid} world={learner.world.key} activityUuid={activityUuid} />
        </LearnLayout>
    );
}
