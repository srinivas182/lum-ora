import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { LumiSays } from '@/components/lumi';
import { Notice, WorldScreen } from '@/components/ui';
import { WorldNav } from '@/components/world-nav';
import { messageOf, request, type LearnerPlan, type PlanItem, MASTERY_LABEL } from '@/lib/api';
import { refreshPack, syncQueue, syncWhenOnline } from '@/lib/offline-coach';
import { useLowData } from '@/theme/low-data';
import { deviceReadAloud } from '@/speech/read-aloud';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

/**
 * "My plan" (Sprint 3D) behind the Learn door, the same design as the website:
 * Sunny Clay three big cards for today (read aloud), Sunrise Trail a trail
 * per subject, The Studio a list with progress. Catch-up says why it is there.
 */
export function PlanScreen() {
  const { learner, learnerToken, guardianToken } = useSession();
  const { world } = useWorld();
  const token = learnerToken ?? guardianToken;
  const [plan, setPlan] = useState<LearnerPlan | null>(null);
  const [subject, setSubject] = useState<string | null>(null);
  const [error, setError] = useState<string>();
  const c = world.colors;
  const little = world.key === 'little';

  // Sprint 4A: keep the next two topics for offline coaching and send any answers given offline.
  const { enabled: lowData } = useLowData();
  useEffect(() => {
    if (!learner) return;
    void syncQueue(learner.uuid, token).then(() => refreshPack(learner.uuid, token, lowData));
    return syncWhenOnline(learner.uuid, token);
  }, [learner, token, lowData]);

  useEffect(() => {
    if (!learner) return;
    request<{ data: LearnerPlan }>('GET', `/learners/${learner.uuid}/plan`, undefined, token)
      .then((r) => { setPlan(r.data); setSubject(r.data.subjects[0]?.code ?? null); })
      .catch((e) => setError(messageOf(e)));
  }, [learner, token]);

  const open = (item: PlanItem) => router.push(`/topic/${item.topic}`);

  return (
    <WorldScreen footer={<WorldNav />}>
      <Text accessibilityRole="header" style={[styles.title, { color: c.text, fontSize: (little ? 34 : 28) * world.typeScale }]}>{little ? 'Today' : 'My plan'}</Text>
      {plan?.available && <Text style={[styles.sub, { color: c.textMuted }]}>Term {plan.term} · {plan.year}</Text>}
      {error && <Notice tone="error">{error}</Notice>}
      {!plan ? <Text style={{ color: c.textMuted }}>Loading…</Text> : !plan.available ? (
        <LumiSays text={learner?.grade?.code?.startsWith('EY') ? 'Stories, sounds, counting and shapes are on their way.' : 'Your plan appears here once you’ve chosen your grade and subjects.'} mood="thinking" />
      ) : little ? (
        <View style={{ gap: 14 }}>
          {plan.today.map((item, i) => (
            <Pressable key={item.topic} accessibilityRole="button" accessibilityLabel={item.title} onPress={() => open(item)} onLongPress={() => void deviceReadAloud.speak(item.title, { language: learner?.home_language ?? 'en' })}
              style={[styles.bigCard, { backgroundColor: i % 2 === 0 ? c.accentSoft : c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
              <Text style={{ fontSize: 52 }}>{['🌟', '🎈', '🧩'][i % 3]}</Text>
              <Text style={[styles.bigText, { color: c.text }]}>{item.title}</Text>
              {!item.ready && <Text style={[styles.badge, { color: c.textMuted }]}>Coming soon</Text>}
            </Pressable>
          ))}
          {plan.today.length === 0 && <Text style={[styles.bigText, { color: c.text }]}>All done for now! 🎉</Text>}
        </View>
      ) : (
        <View style={{ gap: 14 }}>
          {plan.today.length > 0 && (
            <View style={{ gap: 8 }}>
              <Text style={[styles.section, { color: c.text }]}>Next up</Text>
              {plan.today.map((item) => <ItemCard key={item.topic} item={item} onPress={() => open(item)} />)}
            </View>
          )}
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }} accessibilityRole="tablist">
            {plan.subjects.map((s) => (
              <Pressable key={s.code} accessibilityRole="tab" accessibilityState={{ selected: subject === s.code }} onPress={() => setSubject(s.code)}
                style={[styles.tab, subject === s.code ? { backgroundColor: c.text, borderColor: c.text } : { backgroundColor: c.surface, borderColor: c.border }]}>
                <Text style={[styles.tabText, { color: subject === s.code ? c.surface : c.text }]}>{s.name} {s.done}/{s.total}</Text>
              </Pressable>
            ))}
          </ScrollView>
          {plan.subjects.filter((s) => s.code === subject).map((s) => (
            s.items.length === 0 ? <Notice key={s.code} tone="info">{`${s.name} topics are coming soon.`}</Notice> : (
              <View key={s.code} style={world.key === 'rising' ? [styles.trail, { borderColor: c.border }] : { gap: 8 }}>
                {s.items.map((item) => (
                  <View key={item.topic} style={world.key === 'rising' ? styles.stop : undefined}>
                    {world.key === 'rising' && <View style={[styles.node, { backgroundColor: item.status === 'done' ? c.primary : c.surface, borderColor: item.kind === 'catch_up' ? c.accent : c.border }]} />}
                    <ItemCard item={item} onPress={() => open(item)} />
                  </View>
                ))}
              </View>
            )
          ))}
        </View>
      )}
    </WorldScreen>
  );
}

function ItemCard({ item, onPress }: { item: PlanItem; onPress: () => void }) {
  const { world } = useWorld();
  const c = world.colors;
  const level = item.review_due ? 'Time for a quick review' : item.kind === 'grade' && item.mastery && item.mastery !== 'not_started' ? `${item.mastery === 'mastered' ? '★ ' : ''}${MASTERY_LABEL[item.mastery]}` : null;
  const badge = (item.kind === 'catch_up' ? `Catch-up · ${item.grade} · ${item.reason}` : item.needs_work ? 'Let’s work on this' : `${item.grade} · Term ${item.term}`) + (level ? ` · ${level}` : '');
  return (
    <Pressable accessibilityRole="button" accessibilityLabel={`${item.title}. ${badge}${item.status === 'done' ? '. Done' : ''}`} onPress={onPress}
      style={[styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.md, minHeight: world.touchTarget }]}>
      <Text style={[styles.badge, { color: c.textMuted }]}>{badge}</Text>
      <Text style={[styles.cardTitle, { color: c.text }]}>{item.status === 'done' ? '✓ ' : ''}{item.title}</Text>
      {!item.ready && <Text style={[styles.badge, { color: c.textMuted }]}>Coming soon</Text>}
    </Pressable>
  );
}

const styles = StyleSheet.create({
  title: { fontFamily: fontFamily.heading, letterSpacing: -0.4 },
  sub: { fontFamily: fontFamily.bodyBold, fontSize: 15, marginBottom: 12 },
  section: { fontFamily: fontFamily.headingBold, fontSize: 18 },
  bigCard: { borderWidth: 2, minHeight: 170, alignItems: 'center', justifyContent: 'center', padding: 18, gap: 8 },
  bigText: { fontFamily: fontFamily.heading, fontSize: 24, textAlign: 'center' },
  tab: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 14, paddingVertical: 9 },
  tabText: { fontFamily: fontFamily.bodyBold, fontSize: 14 },
  card: { borderWidth: 1, padding: 14, gap: 3, justifyContent: 'center' },
  cardTitle: { fontFamily: fontFamily.headingBold, fontSize: 17 },
  badge: { fontFamily: fontFamily.bodyBold, fontSize: 12 },
  trail: { borderLeftWidth: 4, borderStyle: 'dashed', marginLeft: 14, paddingLeft: 22, gap: 12 },
  stop: { position: 'relative' },
  node: { position: 'absolute', left: -39, top: 14, width: 30, height: 30, borderRadius: 15, borderWidth: 4 },
});
