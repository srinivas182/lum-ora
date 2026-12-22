import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useT } from '@/i18n/use-t';
import { request, type CompetitionView } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily } from '@/theme/world';

/** Sprint 19C: open competitions on Home, if any are open to this learner (same as the website). */
export function OpenCompetitions({ learnerUuid }: { learnerUuid: string }) {
  const t = useT();
  const { learnerToken, guardianToken } = useSession();
  const [n, setN] = useState(0);
  useEffect(() => {
    request<{ data: CompetitionView[] }>('GET', `/learners/${learnerUuid}/competitions`, undefined, learnerToken ?? guardianToken)
      .then((r) => setN(r.data.filter((c) => c.state === 'open' && c.eligible && c.entry?.status !== 'submitted').length)).catch(() => undefined);
  }, [learnerUuid, learnerToken, guardianToken]);
  if (n === 0) return null;
  return (
    <Pressable accessibilityRole="link" onPress={() => router.push('/competitions')} style={styles.card}>
      <Text style={{ fontSize: 30 }}>🏆</Text>
      <View style={{ flex: 1 }}>
        <Text style={styles.title}>{t('comp.home')}</Text>
        <Text style={styles.body}>{t('comp.homeSub', { n })}</Text>
      </View>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  card: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, borderRadius: 20, borderWidth: 1, borderColor: '#FEDF89', backgroundColor: '#FFFAEB' },
  title: { fontFamily: fontFamily.heading, fontSize: 18, color: '#17202D' },
  body: { fontFamily: fontFamily.body, fontSize: 13, color: '#17202D' },
});
