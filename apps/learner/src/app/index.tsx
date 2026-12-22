import { router } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import Svg, { Path } from 'react-native-svg';
import { Avatar } from '@/components/avatar';
import { OpenCompetitions } from '@/components/open-competitions';
import { TodayRevision } from '@/components/today-revision';
import { DoorCard } from '@/components/door-card';
import { GrewUp } from '@/components/grew-up';
import { LearnBlocks, useLearnerHome } from '@/components/learn-home';
import { WeekStrip } from '@/components/learning-calendar';
import { LumSheet } from '@/components/lum-sheet';
import { Lumi, LumiSays } from '@/components/lumi';
import { PinGate } from '@/components/pin-gate';
import { Notice, WorldScreen } from '@/components/ui';
import { WorldNav } from '@/components/world-nav';
import { useT } from '@/i18n/use-t';
import { partOfDay } from '@/lib/logic';
import { markGatePassed } from '@/session/gate-pass';
import { useSession } from '@/session/session';
import { useLowData } from '@/theme/low-data';
import { fontFamily, useWorld } from '@/theme/world';
import { tr } from '@/i18n/tr';

/**
 * Home in the learner's own world: greeting, Lumi, today's topics, where to
 * continue, reviews and skills to strengthen (Sprint 5A), the term trail
 * (Rising) or term-by-subject view (Studio), and the three doors. No points,
 * levels or streak counters (v1.1).
 */
export default function Home() {
  const { world, justArrived, dismissArrival } = useWorld();
  const { learner, ownLogin, leaveLearner } = useSession();
  const { enabled: lowData } = useLowData();
  const t = useT();
  const [gate, setGate] = useState(false);
  const [lum, setLum] = useState(false);
  const c = world.colors;
  const name = learner?.display_name ?? '';

  const home = useLearnerHome();
  const first = home?.today.find((x) => x.ready);
  const lumiLine = home?.continue
    ? tr('ui.welcome-back', { name, title: home.continue.title })
    : first
      ? world.key === 'little' ? tr('ui.lets-play-topic', { name, title: first.title }) : tr('ui.next-up-topic', { name, title: first.title })
      : world.key === 'little' ? t('home.little.lumi', { name }) : world.key === 'rising' ? t('home.rising.lumi', { name }) : t('home.future.lumi', { name });

  return (
    <WorldScreen footer={<WorldNav />}>
      <View style={styles.top}>
        <View style={styles.who}>
          <Pressable accessibilityRole="button" accessibilityLabel={tr('ui.change-my-avatar')} onPress={() => router.push('/avatar')}>
            <Avatar size={world.key === 'little' ? 56 : 48} />
          </Pressable>
          <View>
            <Text style={[styles.greet, { color: c.textMuted }]}>{t(`home.${partOfDay()}`)}</Text>
            <Text style={[styles.name, { color: c.text, fontSize: 26 * world.typeScale }]}>{name}</Text>
          </View>
        </View>
        {!ownLogin && (
          <Pressable accessibilityRole="button" accessibilityLabel={tr('who.grownUps')} onPress={() => setGate(true)} style={[styles.lock, { backgroundColor: c.surface, borderColor: c.border, width: world.touchTarget, height: world.touchTarget, borderRadius: world.radius.md }]}>
            <Svg width={24} height={24} viewBox="0 0 24 24" fill="none" stroke={c.text} strokeWidth={2.2} strokeLinecap="round"><Path d="M6 11h12v9H6z" /><Path d="M8.5 11V8a3.5 3.5 0 0 1 7 0v3" /></Svg>
          </Pressable>
        )}
      </View>

      {lowData && <Text style={[styles.chip, { color: c.textMuted, borderColor: c.border }]}>{t('lowData.chip')}</Text>}

      <GrewUp />
      {learner && !learner.avatar_set && (
        <Pressable accessibilityRole="button" onPress={() => router.push('/avatar')}>
          <Notice tone="info">{world.key === 'little' ? tr('ui.tap-here-to-make-your-avatar') : tr('ui.make-your-avatar-choose-your-hair')}</Notice>
        </Pressable>
      )}
      {justArrived && learner && (
        <Pressable onPress={dismissArrival} accessibilityRole="button" accessibilityLabel={tr('strengths.close')}>
          <Notice tone="success">{t('birthday.welcome', { world: world.name })} {t('birthday.body', { name })}</Notice>
        </Pressable>
      )}

      <View style={[styles.hero, { backgroundColor: world.key === 'little' ? c.accentSoft : c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
        <LumiSays text={lumiLine} />
      </View>

      <Pressable accessibilityRole="button" accessibilityLabel={tr('ui.ask-lumi')} onPress={() => setLum(true)} style={[styles.ask, { backgroundColor: c.surface, borderColor: c.border }]}>
        <Text style={[styles.askText, { color: c.textMuted }]}>✦ {world.key === 'little' ? tr('ui.ask-lumi') : tr('home.askLumi')}</Text>
        <Text accessibilityElementsHidden>🎤 📷</Text>
      </Pressable>
      <LumSheet visible={lum} onClose={() => setLum(false)} context={{ type: 'free' }} />
      {home?.rest?.resting ? (
        <View accessible accessibilityLabel={tr('ui.time-to-rest')} style={[styles.rest, { backgroundColor: c.accentSoft, borderColor: c.border, borderRadius: world.radius.lg }]}>
          <Lumi size={72} mood="resting" />
          <View style={{ flex: 1, gap: 4 }}>
            <Text style={[styles.restTitle, { color: c.text }]}>{tr('ui.time-to-rest-see-you-tomorrow')}</Text>
            <Text style={[styles.askText, { color: c.textMuted }]}>{home.rest.reason === 'bedtime' ? tr('ui.its-past-bedtime-lumi-is-resting') : tr('ui.youve-done-your-learning-for-today')}</Text>
          </View>
        </View>
      ) : home && <LearnBlocks home={home} />}
      {home?.learning_week && <WeekStrip week={home.learning_week} />}
      {home?.discovery && !home.rest?.resting && (
        <Pressable accessibilityRole="button" onPress={() => router.push(`/discover/${home.discovery!.uuid}`)}
          style={[styles.discovery, { backgroundColor: c.accentSoft, borderColor: c.border, borderRadius: world.radius.lg }]}>
          <Text style={{ fontSize: 34 }}>✨</Text>
          <View style={{ flex: 1 }}>
            <Text style={[styles.discoveryLabel, { color: c.textMuted }]}>{t('discovery.week')}</Text>
            <Text style={[styles.restTitle, { color: c.text }]}>{home.discovery.title}</Text>
          </View>
          <View style={[styles.discoveryGo, { backgroundColor: c.primary }]}><Text style={[styles.discoveryLabel, { color: c.onPrimary }]}>{t('discovery.start')}</Text></View>
        </Pressable>
      )}

      {world.key !== 'little' && !home?.rest?.resting && (
        <Pressable accessibilityRole="link" onPress={() => router.push('/teachers')} style={[styles.discovery, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
          <Text style={{ fontSize: 32 }}>🧑🏽‍🏫</Text>
          <View style={{ flex: 1 }}>
            <Text style={[styles.restTitle, { color: c.text }]}>{t('tch.open')}</Text>
          </View>
        </Pressable>
      )}
      {world.key !== 'little' && !home?.rest?.resting && learner && <TodayRevision learnerUuid={learner.uuid} />}
      {world.key !== 'little' && !home?.rest?.resting && learner && <OpenCompetitions learnerUuid={learner.uuid} />}
      {world.key !== 'little' && !home?.rest?.resting && (
        <Pressable accessibilityRole="link" onPress={() => router.push('/exams')} style={[styles.discovery, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
          <Text style={{ fontSize: 32 }}>📝</Text>
          <View style={{ flex: 1 }}>
            <Text style={[styles.restTitle, { color: c.text }]}>{t('exam.open')}</Text>
          </View>
        </Pressable>
      )}

      <View style={world.key === 'little' ? styles.doorsRow : styles.doorsCol}>
        <DoorCard door="explore" />
        <DoorCard door="learn" />
        <DoorCard door="build" />
      </View>

      <PinGate visible={gate} onCancel={() => setGate(false)} onPass={async () => { setGate(false); markGatePassed(); await leaveLearner(); router.replace('/who'); }} />
    </WorldScreen>
  );
}

const styles = StyleSheet.create({
  top: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  who: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  greet: { fontFamily: fontFamily.body, fontSize: 14 },
  name: { fontFamily: fontFamily.heading },
  lock: { borderWidth: 1, alignItems: 'center', justifyContent: 'center' },
  chip: { alignSelf: 'flex-start', fontFamily: fontFamily.bodyBold, fontSize: 12, borderWidth: 1, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4 },
  hero: { padding: 16, borderWidth: 1 },
  rest: { flexDirection: 'row', alignItems: 'center', gap: 14, padding: 18, borderWidth: 1 },
  discovery: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 16, borderWidth: 1 },
  discoveryLabel: { fontFamily: fontFamily.bodyBold, fontSize: 13 },
  discoveryGo: { borderRadius: 999, paddingHorizontal: 14, paddingVertical: 10 },
  restTitle: { fontFamily: fontFamily.heading, fontSize: 20 },
  ask: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', borderWidth: 1, borderRadius: 999, paddingHorizontal: 18, minHeight: 48 },
  askText: { fontFamily: fontFamily.body, fontSize: 15 },
  doorsRow: { flexDirection: 'row', gap: 12 },
  doorsCol: { gap: 12 },
});
