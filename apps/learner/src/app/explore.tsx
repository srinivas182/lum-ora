import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { CareersSection } from '@/components/careers';
import { StrengthMap } from '@/components/strength-map';
import { WorldScreen } from '@/components/ui';
import { WorldNav } from '@/components/world-nav';
import { useT } from '@/i18n/use-t';
import { request, type DiscoveryList, type DiscoverySummary, type StrengthMapView } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

const KIND_ICON: Record<string, string> = { picture_choice: '🖼️', play: '🧸', scenario: '🗺️', ability: '🧩', day_in: '🕘' };

/** Explore (Sprint 7C): my Strength Map and discovery activities, the same as the website. */
export default function ExploreScreen() {
  const { world } = useWorld();
  const t = useT();
  const { learner, learnerToken, guardianToken, account } = useSession();
  const token = learnerToken ?? guardianToken;
  const locale = account?.locale ?? 'en';
  const c = world.colors;
  const [map, setMap] = useState<StrengthMapView | null>(null);
  const [list, setList] = useState<DiscoveryList | null>(null);

  useEffect(() => {
    if (!learner) return;
    request<{ data: StrengthMapView }>('GET', `/learners/${learner.uuid}/strength-map?lang=${locale}`, undefined, token).then((r) => setMap(r.data)).catch(() => undefined);
    request<{ data: DiscoveryList }>('GET', `/learners/${learner.uuid}/discovery?lang=${locale}`, undefined, token).then((r) => setList(r.data)).catch(() => undefined);
  }, [learner, token, locale]);

  const card = (a: DiscoverySummary, big = false) => (
    <Pressable key={a.uuid} accessibilityRole="button" onPress={() => router.push(`/discover/${a.uuid}`)}
      style={[styles.activity, { backgroundColor: big ? c.accentSoft : c.surface, borderColor: c.border, borderRadius: world.radius.lg, minHeight: world.touchTarget + 24 }]}>
      <Text style={{ fontSize: big ? 40 : 28 }}>{KIND_ICON[a.kind] ?? '✨'}</Text>
      <View style={{ flex: 1 }}>
        {big && <Text style={[styles.small, { color: c.textMuted }]}>{t('discovery.week')}</Text>}
        <Text style={[styles.title, { color: c.text, fontSize: big ? 20 : 16 }]}>{a.title}</Text>
        {world.key !== 'little' && <Text style={[styles.small, { color: c.textMuted }]} numberOfLines={2}>{a.intro}</Text>}
      </View>
      <Text style={[styles.small, { color: c.textMuted }]}>{a.done ? `✓ ${t('discovery.done')}` : t('discovery.minutes', { n: a.minutes })}</Text>
    </Pressable>
  );

  const others = list?.activities.filter((a) => a.uuid !== list.suggested?.uuid) ?? [];
  return (
    <WorldScreen footer={<WorldNav />}>
      <Text style={[styles.h1, { color: c.text, fontSize: 28 * world.typeScale }]} accessibilityRole="header">{world.key === 'little' ? t('strengths.sparks') : t('strengths.title')}</Text>
      {map && <StrengthMap map={map} />}
      {list?.suggested ? card(list.suggested, true) : list && (
        <Text style={[styles.empty, { color: c.text, backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>{t('discovery.nothing')}</Text>
      )}
      {others.length > 0 && (
        <View style={{ gap: 10 }}>
          <Text style={[styles.h2, { color: c.text }]} accessibilityRole="header">{t('discovery.more')}</Text>
          {others.map((a) => card(a))}
        </View>
      )}
      <CareersSection />
    </WorldScreen>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading },
  h2: { fontFamily: fontFamily.heading, fontSize: 20 },
  title: { fontFamily: fontFamily.heading },
  small: { fontFamily: fontFamily.bodyBold, fontSize: 13 },
  activity: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, borderWidth: 1 },
  empty: { fontFamily: fontFamily.bodyBold, fontSize: 15, padding: 16, borderWidth: 1 },
});
