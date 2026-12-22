import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useT } from '@/i18n/use-t';
import { request, type RevisionSession, type RevisionView } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily } from '@/theme/world';

/** Sprint 18C: today's revision sessions on Home, if the learner has a plan (same as the website). */
export function TodayRevision({ learnerUuid }: { learnerUuid: string }) {
  const t = useT();
  const { learnerToken, guardianToken } = useSession();
  const [today, setToday] = useState<RevisionSession[] | null>(null);
  useEffect(() => {
    request<{ data: RevisionView }>('GET', `/learners/${learnerUuid}/revision`, undefined, learnerToken ?? guardianToken).then((r) => setToday(r.data.today.filter((s) => s.status === 'planned'))).catch(() => undefined);
  }, [learnerUuid, learnerToken, guardianToken]);
  if (!today || today.length === 0) return null;
  return (
    <Pressable accessibilityRole="link" onPress={() => router.push('/revision')} style={styles.card}>
      <Text style={{ fontSize: 30 }}>🗓️</Text>
      <View style={{ flex: 1 }}>
        <Text style={styles.title}>{t('rev.today')}</Text>
        <Text style={styles.body}>{today.map((s) => `${s.subject}: ${s.topic.title}`).join(' · ')}</Text>
      </View>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  card: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, borderRadius: 20, borderWidth: 1, borderColor: '#FEDF89', backgroundColor: '#FFFAEB' },
  title: { fontFamily: fontFamily.heading, fontSize: 18, color: '#17202D' },
  body: { fontFamily: fontFamily.body, fontSize: 13, color: '#17202D' },
});
