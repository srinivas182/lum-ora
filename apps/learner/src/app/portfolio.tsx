import { useEffect, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { Avatar } from '@/components/avatar';
import { PortfolioBody } from '@/components/portfolio';
import { WorldScreen } from '@/components/ui';
import { WorldNav } from '@/components/world-nav';
import { useT } from '@/i18n/use-t';
import { request, type PortfolioView } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

/** My portfolio (Sprint 10C), the same as the website: projects, badges, avatar items and milestones. */
export default function PortfolioScreen() {
  const t = useT();
  const { world } = useWorld();
  const { learner, learnerToken, guardianToken } = useSession();
  const token = learnerToken ?? guardianToken;
  const c = world.colors;
  const [data, setData] = useState<PortfolioView | null>(null);
  const [failed, setFailed] = useState(false);
  useEffect(() => {
    if (!learner) return;
    request<{ data: PortfolioView }>('GET', `/learners/${learner.uuid}/portfolio`, undefined, token).then((r) => setData(r.data)).catch(() => setFailed(true));
  }, [learner, token]);
  const name = learner?.first_name ?? '';
  return (
    <WorldScreen footer={<WorldNav />}>
      <View style={[styles.head, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
        <Avatar size={96} />
        <View style={{ flex: 1, gap: 4 }}>
          <Text style={[styles.h1, { color: c.text }]} accessibilityRole="header">{t('portfolio.title', { name })}</Text>
          <Text style={[styles.body, { color: c.textMuted }]}>{t('portfolio.intro')}</Text>
        </View>
      </View>
      {data ? <PortfolioBody data={data} token={token} /> : <Text accessibilityLiveRegion="polite" style={[styles.body, { color: c.textMuted }]}>{failed ? t('portfolio.error') : '…'}</Text>}
    </WorldScreen>
  );
}

const styles = StyleSheet.create({
  head: { flexDirection: 'row', alignItems: 'center', gap: 14, borderWidth: 1, padding: 16 },
  h1: { fontFamily: fontFamily.heading, fontSize: 26 },
  body: { fontFamily: fontFamily.body, fontSize: 15 },
});
