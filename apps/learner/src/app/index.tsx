import { router } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import Svg, { Circle, Path } from 'react-native-svg';
import { Avatar } from '@/components/avatar';
import { DoorCard } from '@/components/door-card';
import { GrewUp } from '@/components/grew-up';
import { LumiSays } from '@/components/lumi';
import { PinGate } from '@/components/pin-gate';
import { Notice, WorldScreen } from '@/components/ui';
import { WorldNav } from '@/components/world-nav';
import { useT } from '@/i18n/use-t';
import { partOfDay } from '@/lib/logic';
import { markGatePassed } from '@/session/gate-pass';
import { useSession } from '@/session/session';
import { useLowData } from '@/theme/low-data';
import { fontFamily, useWorld } from '@/theme/world';

/**
 * Home in the learner's own world. Sprint 1 shows the shell: greeting, Lumi
 * and the three doors. There are no points, levels or streak counters (v1.1);
 * the learning path (Rising) and daily rings (Future) fill in after onboarding.
 */
export default function Home() {
  const { world, justArrived, dismissArrival } = useWorld();
  const { learner, ownLogin, leaveLearner } = useSession();
  const { enabled: lowData } = useLowData();
  const t = useT();
  const [gate, setGate] = useState(false);
  const c = world.colors;
  const name = learner?.display_name ?? '';

  const lumiLine = world.key === 'little' ? t('home.little.lumi', { name }) : world.key === 'rising' ? t('home.rising.lumi', { name }) : t('home.future.lumi', { name });

  return (
    <WorldScreen footer={<WorldNav />}>
      <View style={styles.top}>
        <View style={styles.who}>
          <Pressable accessibilityRole="button" accessibilityLabel="Change my avatar" onPress={() => router.push('/avatar')}>
            <Avatar size={world.key === 'little' ? 56 : 48} />
          </Pressable>
          <View>
            <Text style={[styles.greet, { color: c.textMuted }]}>{t(`home.${partOfDay()}`)}</Text>
            <Text style={[styles.name, { color: c.text, fontSize: 26 * world.typeScale }]}>{name}</Text>
          </View>
        </View>
        {!ownLogin && (
          <Pressable accessibilityRole="button" accessibilityLabel="Grown-ups" onPress={() => setGate(true)} style={[styles.lock, { backgroundColor: c.surface, borderColor: c.border, width: world.touchTarget, height: world.touchTarget, borderRadius: world.radius.md }]}>
            <Svg width={24} height={24} viewBox="0 0 24 24" fill="none" stroke={c.text} strokeWidth={2.2} strokeLinecap="round"><Path d="M6 11h12v9H6z" /><Path d="M8.5 11V8a3.5 3.5 0 0 1 7 0v3" /></Svg>
          </Pressable>
        )}
      </View>

      {lowData && <Text style={[styles.chip, { color: c.textMuted, borderColor: c.border }]}>{t('lowData.chip')}</Text>}

      <GrewUp />
      {learner && !learner.avatar_set && (
        <Pressable accessibilityRole="button" onPress={() => router.push('/avatar')}>
          <Notice tone="info">{world.key === 'little' ? 'Tap here to make your avatar!' : 'Make your avatar: choose your hair, clothes and style.'}</Notice>
        </Pressable>
      )}
      {justArrived && learner && (
        <Pressable onPress={dismissArrival} accessibilityRole="button" accessibilityLabel="Close">
          <Notice tone="success">{t('birthday.welcome', { world: world.name })} {t('birthday.body', { name })}</Notice>
        </Pressable>
      )}

      <View style={[styles.hero, { backgroundColor: world.key === 'little' ? c.accentSoft : c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
        <LumiSays text={lumiLine} />
      </View>

      {world.key === 'future' && (
        <Pressable accessibilityRole="button" accessibilityHint={t('home.askLumiSoon')} style={[styles.command, { backgroundColor: c.surface, borderColor: c.border }]} disabled>
          <Text style={[styles.commandText, { color: c.textMuted }]}>✦ {t('home.askLumi')}</Text>
          <Text style={[styles.soon, { color: c.textMuted }]}>{t('home.askLumiSoon')}</Text>
        </Pressable>
      )}

      {world.key === 'rising' && (
        <View style={[styles.path, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
          <Svg width="100%" height={70} viewBox="0 0 320 70" preserveAspectRatio="none">
            <Path d="M10 55 C80 10 140 70 210 30 S300 20 310 15" stroke={c.accentSoft} strokeWidth={14} fill="none" strokeLinecap="round" />
            <Path d="M10 55 C80 10 140 70 210 30 S300 20 310 15" stroke={c.accent} strokeWidth={3} strokeDasharray="2 8" fill="none" strokeLinecap="round" />
            {[[10, 55], [160, 45], [310, 15]].map(([x, y], i) => <Circle key={i} cx={x} cy={y} r={8} fill={i === 0 ? c.accent : c.surface} stroke={c.accent} strokeWidth={3} />)}
          </Svg>
          <Text style={[styles.pathText, { color: c.text }]}>{t('home.rising.path')}</Text>
        </View>
      )}

      {world.key === 'future' && (
        <View style={[styles.rings, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
          <Svg width={84} height={84} viewBox="0 0 84 84">
            {[36, 27, 18].map((r) => <Circle key={r} cx={42} cy={42} r={r} stroke="#E6EBF2" strokeWidth={7} fill="none" />)}
          </Svg>
          <Text style={[styles.ringsText, { color: c.textMuted }]}>{t('home.future.rings')}</Text>
        </View>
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
  command: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', borderWidth: 1, borderRadius: 999, paddingHorizontal: 18, minHeight: 48 },
  commandText: { fontFamily: fontFamily.body, fontSize: 15 },
  soon: { fontFamily: fontFamily.bodyBold, fontSize: 11 },
  path: { padding: 16, borderWidth: 1, gap: 8 },
  pathText: { fontFamily: fontFamily.headingBold, fontSize: 15 },
  rings: { padding: 16, borderWidth: 1, flexDirection: 'row', alignItems: 'center', gap: 16 },
  ringsText: { flex: 1, fontFamily: fontFamily.bodyBold, fontSize: 14 },
  doorsRow: { flexDirection: 'row', gap: 12 },
  doorsCol: { gap: 12 },
});
