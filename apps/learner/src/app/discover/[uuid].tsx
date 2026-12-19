import { useLocalSearchParams } from 'expo-router';
import { DiscoveryPlay } from '@/components/discovery-play';
import { WorldScreen } from '@/components/ui';

/** Playing a discovery activity from Explore (Sprint 7C). */
export default function DiscoverScreen() {
  const { uuid } = useLocalSearchParams<{ uuid: string }>();
  return (
    <WorldScreen>
      {uuid ? <DiscoveryPlay uuid={uuid} /> : null}
    </WorldScreen>
  );
}
