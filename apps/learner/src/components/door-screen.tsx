import { router } from 'expo-router';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useT } from '@/i18n/use-t';
import { fontFamily, useWorld } from '@/theme/world';
import { DoorIcon, type DoorKey } from './icons';
import { LumiSays } from './lumi';
import { WorldScreen } from './ui';
import { WorldNav } from './world-nav';

/** A door until its feature sprint lands. Little Builders get a big picture "home" button instead of menus. */
export function DoorScreen({ door }: { door: DoorKey }) {
  const { world } = useWorld();
  const t = useT();
  const c = world.colors;

  return (
    <WorldScreen footer={<WorldNav />}>
      <View style={styles.wrap}>
        <View style={[styles.badge, { backgroundColor: c.accentSoft, borderRadius: world.radius.lg }]}>
          <DoorIcon door={door} size={44} color={c.text} />
        </View>
        <Text style={[styles.title, { color: c.text, fontSize: 30 * world.typeScale }]} accessibilityRole="header">{t(`door.${door}`)}</Text>
      </View>
      <LumiSays text={t(`door.${door}.soon`)} mood="thinking" />
      {world.key === 'little' && (
        <Pressable onPress={() => router.replace('/')} accessibilityRole="button" accessibilityLabel={t('door.home')}
          style={[styles.home, { backgroundColor: c.primary, borderRadius: world.radius.lg, minHeight: world.touchTarget + 16 }]}>
          <Text style={[styles.homeText, { color: c.onPrimary }]}>🏠 {t('door.home')}</Text>
        </Pressable>
      )}
    </WorldScreen>
  );
}

const styles = StyleSheet.create({
  wrap: { alignItems: 'center', gap: 12, marginTop: 24 },
  badge: { width: 96, height: 96, alignItems: 'center', justifyContent: 'center' },
  title: { fontFamily: fontFamily.heading },
  home: { alignItems: 'center', justifyContent: 'center' },
  homeText: { fontFamily: fontFamily.heading, fontSize: 22 },
});
