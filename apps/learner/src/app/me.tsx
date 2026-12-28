import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Avatar } from '@/components/avatar';
import { MonthCalendar } from '@/components/learning-calendar';
import { MySubjects } from '@/components/my-subjects';
import { VoiceLanguage } from '@/components/voice-language';
import { PinGate } from '@/components/pin-gate';
import { Button, WorldBadge, WorldScreen } from '@/components/ui';
import { WorldNav } from '@/components/world-nav';
import { useT } from '@/i18n/use-t';
import { MASTERY_LABEL, request, type MasteryView } from '@/lib/api';
import { deviceReadAloud } from '@/speech/read-aloud';
import { markGatePassed } from '@/session/gate-pass';
import { useSession } from '@/session/session';
import { useLowData } from '@/theme/low-data';
import { fontFamily, useWorld } from '@/theme/world';
import { SchoolLinkCard } from '@/components/school-link';
import { tr } from '@/i18n/tr';

/** Me: profile, world, low-data mode; switch learner or sign out (behind the parent gate for child sessions). */
export default function Me() {
  const { world } = useWorld();
  const { learner, ownLogin, leaveLearner, signOut, learnerToken, guardianToken } = useSession();
  const { preference, setPreference, enabled } = useLowData();
  const t = useT();
  const [gate, setGate] = useState<null | 'switch' | 'signOut'>(null);
  const c = world.colors;

  async function passed() {
    const action = gate;
    setGate(null);
    markGatePassed();
    if (action === 'switch') {
      await leaveLearner();
      router.replace('/who');
    } else {
      await signOut();
      router.replace('/welcome');
    }
  }

  return (
    <WorldScreen footer={<WorldNav />}>
      <View style={[styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
        <Avatar size={72} />
        <View style={{ flex: 1, gap: 6 }}>
          <Text style={[styles.name, { color: c.text }]}>{learner?.display_name}</Text>
          <Text style={[styles.meta, { color: c.textMuted }]}>{t('me.world')}: {world.band}{learner?.grade ? ` · ${learner.grade.name}` : ''}</Text>
          <WorldBadge world={world.key} />
        </View>
      </View>

      <Button variant="dark" label={learner?.avatar_set ? tr('ui.change-my-avatar') : tr('ui.make-my-avatar')} onPress={() => router.push('/avatar')} />
      <Button variant="ghost" label={tr('ui.my-portfolio')} onPress={() => router.push('/portfolio')} />

      <MyProgress />
      <MonthCalendar />
      <MySubjects />
      <VoiceLanguage />
      {ownLogin && learner && <SchoolLinkCard learnerUuid={learner.uuid} name={learner.first_name} token={learnerToken ?? guardianToken} />}

      <View style={[styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg, flexDirection: 'column', alignItems: 'stretch' }]}>
        <Text style={[styles.section, { color: c.text }]}>{t('me.lowData')}{enabled ? ' · on' : ''}</Text>
        <Text style={[styles.meta, { color: c.textMuted }]}>{t('me.lowDataAuto')}</Text>
        <View style={styles.segment} accessibilityRole="radiogroup">
          {(['auto', 'on', 'off'] as const).map((p) => (
            <Pressable key={p} accessibilityRole="radio" accessibilityState={{ checked: preference === p }} onPress={() => setPreference(p)} style={[styles.option, { minHeight: Math.min(world.touchTarget, 52) }, preference === p && styles.optionOn]}>
              <Text style={[styles.optionText, preference === p && { color: '#FFFFFF' }]}>{p === 'auto' ? 'Auto' : p === 'on' ? 'On' : 'Off'}</Text>
            </Pressable>
          ))}
        </View>
      </View>

      {!ownLogin && <Button variant="ghost" label={t('me.switch')} onPress={() => setGate('switch')} />}
      <Button variant="link" label={t('me.signOut')} onPress={() => (ownLogin ? void signOut().then(() => router.replace('/welcome')) : setGate('signOut'))} />
      <PinGate visible={gate !== null} onCancel={() => setGate(null)} onPass={passed} />
    </WorldScreen>
  );
}

/** Badges and topic levels (Sprint 4D): words, never points. New badges are celebrated once. */
function MyProgress() {
  const { world } = useWorld();
  const { learner, learnerToken, guardianToken } = useSession();
  const token = learnerToken ?? guardianToken;
  const [data, setData] = useState<MasteryView | null>(null);
  const c = world.colors;

  useEffect(() => {
    if (!learner) return;
    request<{ data: MasteryView }>('GET', `/learners/${learner.uuid}/mastery`, undefined, token).then((r) => {
      setData(r.data);
      const fresh = r.data.badges.filter((b) => b.new);
      if (fresh.length > 0) {
        if (world.key === 'little') void deviceReadAloud.speak(`You earned a new badge: ${fresh[0]!.name}!`, { language: learner.home_language ?? 'en' });
        void request('POST', `/learners/${learner.uuid}/badges/seen`, {}, token).catch(() => undefined);
      }
    }).catch(() => undefined);
  }, [learner, token, world.key]);

  if (!data) return null;
  const card = [styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg, flexDirection: 'column' as const, alignItems: 'stretch' as const }];
  const review = data.topics.filter((t) => t.review_due);
  const started = data.topics.filter((t) => t.level !== 'not_started');
  return (
    <>
      {review.length > 0 && (
        <View style={card}>
          <Text style={[styles.section, { color: c.text }]}>{tr('ui.time-for-a-quick-review')}</Text>
          {review.map((t) => (
            <Pressable key={t.uuid} accessibilityRole="button" onPress={() => router.push(`/coach/${t.uuid}`)} style={{ paddingVertical: 8 }}>
              <Text style={[styles.meta, { color: c.text, fontSize: 16 }]}>↻ {t.title}</Text>
            </Pressable>
          ))}
        </View>
      )}
      <View style={card} accessibilityLabel={tr('ui.my-badges')}>
        <Text style={[styles.section, { color: c.text }]}>{tr('ui.my-badges')}</Text>
        <View style={styles.badges}>
          {data.badges.map((b) => (
            <View key={b.key} accessible accessibilityLabel={`${b.name}${b.earned_at ? ', earned' : ', not yet earned'}. ${b.description}`}
              style={[styles.badge, { backgroundColor: b.earned_at ? c.accentSoft : '#F5F7FA', opacity: b.earned_at ? 1 : 0.45, borderRadius: world.radius.md }]}>
              {b.new && <Text style={[styles.newTag, { backgroundColor: c.primary, color: c.onPrimary }]}>{tr('ui.new')}</Text>}
              <Text style={{ fontSize: 34 }}>{b.icon}</Text>
              <Text style={[styles.badgeName, { color: c.text }]}>{b.name}</Text>
              <Text style={[styles.meta, { color: c.textMuted, fontSize: 12, textAlign: 'center' }]}>{b.description}</Text>
            </View>
          ))}
        </View>
      </View>
      {started.length > 0 && (
        <View style={card} accessibilityLabel={tr('ui.my-topics')}>
          <Text style={[styles.section, { color: c.text }]}>{tr('ui.my-topics')}</Text>
          {started.map((t) => (
            <View key={t.uuid} style={styles.topicRow}>
              <Text style={[styles.meta, { color: c.text, flex: 1, fontSize: 15 }]}>{t.title}</Text>
              <Text style={[styles.level, { backgroundColor: t.level === 'mastered' ? c.primary : c.accentSoft, color: t.level === 'mastered' ? c.onPrimary : c.text }]}>{t.level === 'mastered' ? '★ ' : ''}{MASTERY_LABEL[t.level]}</Text>
            </View>
          ))}
        </View>
      )}
      {data.week.limit !== null && <Text style={[styles.meta, { color: c.textMuted }]}>{tr('ui.coaching-week', { used: data.week.used, limit: data.week.limit })}</Text>}
    </>
  );
}

const styles = StyleSheet.create({
  card: { flexDirection: 'row', alignItems: 'center', gap: 16, padding: 18, borderWidth: 1 },
  name: { fontFamily: fontFamily.heading, fontSize: 24 },
  meta: { fontFamily: fontFamily.body, fontSize: 14 },
  section: { fontFamily: fontFamily.heading, fontSize: 17 },
  segment: { flexDirection: 'row', gap: 6, backgroundColor: '#F5F7FA', borderRadius: 16, padding: 4, marginTop: 10 },
  option: { flex: 1, borderRadius: 12, alignItems: 'center', justifyContent: 'center' },
  optionOn: { backgroundColor: '#17202D' },
  optionText: { fontFamily: fontFamily.headingBold, fontSize: 14, color: '#647084' },
  badges: { flexDirection: 'row', flexWrap: 'wrap', gap: 10, marginTop: 10 },
  badge: { width: '47%', alignItems: 'center', gap: 4, padding: 12 },
  badgeName: { fontFamily: fontFamily.headingBold, fontSize: 14, textAlign: 'center' },
  newTag: { position: 'absolute', top: 6, right: 6, fontFamily: fontFamily.headingBold, fontSize: 10, paddingHorizontal: 6, paddingVertical: 2, borderRadius: 999, overflow: 'hidden' },
  topicRow: { flexDirection: 'row', alignItems: 'center', gap: 10, paddingVertical: 6 },
  level: { fontFamily: fontFamily.headingBold, fontSize: 12, paddingHorizontal: 10, paddingVertical: 4, borderRadius: 999, overflow: 'hidden' },
});
