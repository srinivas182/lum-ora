import { router } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { Card, Row, Toggle } from '@/components/grown-up-ui';
import { MASTERY_LABEL, messageOf, request, type Approval, type ChildDashboard, type FamilyDashboard } from '@/lib/api';

/** Requests waiting for the parent (Sprint 6D), the same as on the website. */
export function Approvals({ items, token, onDone }: { items: Approval[]; token: string | null; onDone: () => void }) {
  const [error, setError] = useState<string>();
  if (items.length === 0) return null;
  async function decide(a: Approval, decision: 'approve' | 'decline') {
    try {
      const r = await request<{ data: { next: string | null } }>('POST', `/approvals/${a.uuid}`, { decision }, token);
      if (r.data.next) router.push(`/family/${a.learner}`);
      onDone();
    } catch (e) {
      setError(messageOf(e));
    }
  }
  return (
    <Card title="Waiting for you">
      {items.map((a) => (
        <View key={a.uuid} style={styles.approval}>
          <Text style={styles.body}><Text style={styles.bold}>{a.first_name}</Text> asked: {a.summary}</Text>
          <View style={styles.row}>
            <Pressable accessibilityRole="button" onPress={() => void decide(a, 'approve')} style={[styles.btn, styles.dark]}><Text style={styles.btnDark}>{a.kind === 'plan' ? 'Yes, choose plan' : 'Approve'}</Text></Pressable>
            <Pressable accessibilityRole="button" onPress={() => void decide(a, 'decline')} style={[styles.btn, styles.light]}><Text style={styles.btnLight}>Not now</Text></Pressable>
          </View>
        </View>
      ))}
      {error && <Text style={styles.error}>{error}</Text>}
    </Card>
  );
}

/** All children's week on one screen (Sprint 6D). */
export function FamilyOverview({ token }: { token: string | null }) {
  const [data, setData] = useState<FamilyDashboard | null>(null);
  const load = useCallback(() => { request<{ data: FamilyDashboard }>('GET', '/parent/dashboard', undefined, token).then((r) => setData(r.data)).catch(() => undefined); }, [token]);
  useEffect(load, [load]);
  if (!data || data.children.length === 0) return null;
  return (
    <>
      <Approvals items={data.approvals} token={token} onDone={load} />
      <Card title="This week">
        {data.children.map((c) => (
          <Pressable key={c.uuid} accessibilityRole="button" onPress={() => router.push(`/family/${c.uuid}`)} style={styles.child}>
            <Text style={styles.bold}>{c.first_name}</Text>
            <Text style={styles.body}>{c.days} of {c.goal} learning days · {c.minutes} min · {c.sessions} sessions</Text>
            <Text style={styles.muted}>{c.mastered > 0 ? `★ ${c.mastered} mastered` : 'No new mastered topics yet'}</Text>
            {c.alerts > 0 && <Text style={[styles.bold, { color: '#B42318' }]}>⚑ Safety alert: please check in</Text>}
          </Pressable>
        ))}
      </Card>
    </>
  );
}

const BEDTIMES = [null, '19:00', '19:30', '20:00', '20:30', '21:00', '21:30', '22:00'];
const LIMITS = [null, 15, 30, 45, 60, 90, 120];

/** One child's dashboard and controls (Sprint 6D). */
export function ChildOverview({ learnerUuid, name, token }: { learnerUuid: string; name: string; token: string | null }) {
  const [data, setData] = useState<ChildDashboard | null>(null);
  const load = useCallback(() => { request<{ data: ChildDashboard }>('GET', `/learners/${learnerUuid}/dashboard`, undefined, token).then((r) => setData(r.data)).catch(() => undefined); }, [learnerUuid, token]);
  useEffect(load, [load]);
  if (!data) return null;
  const c = data.controls;
  const save = async (body: Partial<ChildDashboard['controls']>) => {
    const r = await request<{ data: ChildDashboard['controls'] }>('PUT', `/learners/${learnerUuid}/controls`, { daily_minutes: c.daily_minutes, bedtime: c.bedtime, lum_enabled: c.lum_enabled, ...body }, token);
    setData({ ...data, controls: r.data });
  };
  const w = data.week;
  return (
    <>
      <Approvals items={data.approvals} token={token} onDone={load} />
      <Card title="This week">
        <View style={styles.stats}>
          {[['Learning days', `${w.days} of ${w.goal}`], ['Minutes', String(w.minutes)], ['Sessions', String(w.sessions)], ['Mastered', String(w.mastered)]].map(([k, v]) => (
            <View key={k} style={styles.stat}><Text style={styles.muted}>{k}</Text><Text style={styles.big}>{v}</Text></View>
          ))}
        </View>
        {data.mastery_changes.map((m, i) => <Text key={i} style={styles.body}>{m.title}: {MASTERY_LABEL[m.from]} → {MASTERY_LABEL[m.to]}</Text>)}
      </Card>
      {data.weak.length > 0 && (
        <Card title={`Where ${name} needs help`}>
          {data.weak.map((t) => (
            <View key={t.topic} style={styles.tip}>
              <Text style={styles.bold}>{t.title} · {t.skill}</Text>
              {t.tip && <Text style={styles.body}>How to help at home: {t.tip}</Text>}
            </View>
          ))}
        </Card>
      )}
      {data.by_subject.length > 0 && (
        <Card title="Mastery by subject" body={`${name} sees words like “Confident”, never these numbers.`}>
          {data.by_subject.map((s) => <Text key={s.subject} style={styles.body}>{s.subject}: {s.practising} practising · {s.confident} confident · {s.mastered} mastered</Text>)}
        </Card>
      )}
      <Card title="Learning time" body={c.now.resting ? `${name} is resting now.` : `${name} has learned ${c.now.minutes_today} minutes today. Applies on the apps and the website.`}>
        <Text style={styles.muted}>Daily limit</Text>
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chips}>
          {LIMITS.map((m) => (
            <Pressable key={String(m)} accessibilityRole="radio" accessibilityState={{ checked: c.daily_minutes === m }} onPress={() => void save({ daily_minutes: m })} style={[styles.chip, c.daily_minutes === m && styles.dark]}>
              <Text style={c.daily_minutes === m ? styles.btnDark : styles.btnLight}>{m === null ? 'No limit' : `${m} min`}</Text>
            </Pressable>
          ))}
        </ScrollView>
        <Text style={styles.muted}>Bedtime</Text>
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chips}>
          {BEDTIMES.map((b) => (
            <Pressable key={String(b)} accessibilityRole="radio" accessibilityState={{ checked: c.bedtime === b }} onPress={() => void save({ bedtime: b })} style={[styles.chip, c.bedtime === b && styles.dark]}>
              <Text style={c.bedtime === b ? styles.btnDark : styles.btnLight}>{b ?? 'None'}</Text>
            </Pressable>
          ))}
        </ScrollView>
        <Row label="Lum AI" right={<Toggle label="Lum AI on" value={c.lum_enabled} onChange={(v) => void save({ lum_enabled: v })} />} />
      </Card>
    </>
  );
}

const styles = StyleSheet.create({
  body: { fontFamily: 'DMSans_400Regular', fontSize: 14, color: '#17202D' },
  bold: { fontFamily: 'Manrope_800ExtraBold', fontSize: 15, color: '#17202D' },
  muted: { fontFamily: 'DMSans_700Bold', fontSize: 12, color: '#647084' },
  big: { fontFamily: 'Manrope_800ExtraBold', fontSize: 22, color: '#17202D' },
  error: { fontFamily: 'DMSans_700Bold', fontSize: 13, color: '#B42318' },
  approval: { gap: 8, paddingVertical: 8, borderTopWidth: 1, borderTopColor: '#E6E9EF' },
  row: { flexDirection: 'row', gap: 8 },
  btn: { borderRadius: 12, paddingHorizontal: 14, minHeight: 44, justifyContent: 'center' },
  dark: { backgroundColor: '#17202D' },
  light: { backgroundColor: '#F5F7FA' },
  btnDark: { color: '#FFFFFF', fontFamily: 'Manrope_800ExtraBold', fontSize: 14 },
  btnLight: { color: '#17202D', fontFamily: 'Manrope_800ExtraBold', fontSize: 14 },
  child: { gap: 2, paddingVertical: 10, borderTopWidth: 1, borderTopColor: '#E6E9EF' },
  stats: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  stat: { flexBasis: '47%', flexGrow: 1, backgroundColor: '#F5F7FA', borderRadius: 14, padding: 10 },
  tip: { gap: 2, paddingVertical: 6 },
  chips: { gap: 6, paddingVertical: 4 },
  chip: { borderRadius: 999, paddingHorizontal: 14, minHeight: 40, justifyContent: 'center', backgroundColor: '#F5F7FA' },
});
