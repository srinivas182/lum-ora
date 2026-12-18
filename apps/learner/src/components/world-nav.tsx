import { router, usePathname, type Href } from 'expo-router';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import Svg, { Circle, Path } from 'react-native-svg';
import { useT } from '@/i18n/use-t';
import { navFor } from '@/lib/logic';
import { fontFamily, useWorld } from '@/theme/world';
import { DoorIcon } from './icons';

type Tab = { href: string; key: 'home' | 'explore' | 'learn' | 'build' | 'me' };
const tabs: Tab[] = [
  { href: '/', key: 'home' },
  { href: '/explore', key: 'explore' },
  { href: '/learn', key: 'learn' },
  { href: '/build', key: 'build' },
  { href: '/me', key: 'me' },
];

function TabIcon({ tab, color, size }: { tab: Tab['key']; color: string; size: number }) {
  if (tab === 'explore' || tab === 'learn' || tab === 'build') return <DoorIcon door={tab} size={size} color={color} />;
  return (
    <Svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke={color} strokeWidth={2.2} strokeLinecap="round" strokeLinejoin="round">
      {tab === 'home' ? <Path d="M3 11 12 4l9 7v8a2 2 0 0 1-2 2h-4v-6H9v6H5a2 2 0 0 1-2-2v-8Z" /> : <><Circle cx="12" cy="8" r="4" /><Path d="M4 21a8 8 0 0 1 16 0" /></>}
    </Svg>
  );
}

/**
 * Navigation per world (Design D v2.1):
 * - Little Builders: no menus (Lumi and pictures guide; the lock opens grown-ups).
 * - Rising Builders: a bottom bar with Home, Explore, Learn, Build, Me.
 * - Future Builders: a floating dock; the active item shows its label.
 */
export function WorldNav() {
  const { world } = useWorld();
  const t = useT();
  const path = usePathname();
  const insets = useSafeAreaInsets();
  const pattern = navFor(world.key);
  if (pattern === 'pictures') return null;

  const labels = { home: t('door.home'), explore: t('door.explore'), learn: t('door.learn'), build: t('door.build'), me: t('door.me') };
  const c = world.colors;

  if (pattern === 'bar') {
    return (
      <View style={[styles.bar, { backgroundColor: c.surface, borderColor: c.border, paddingBottom: Math.max(insets.bottom, 10) }]} accessibilityRole="tablist">
        {tabs.map((tab) => {
          const on = path === tab.href;
          const color = on ? '#CF4426' : c.textMuted;
          return (
            <Pressable key={tab.key} accessibilityRole="tab" accessibilityState={{ selected: on }} accessibilityLabel={labels[tab.key]} onPress={() => router.navigate(tab.href as Href)} style={[styles.barItem, { minHeight: world.touchTarget }]}>
              <TabIcon tab={tab.key} color={color} size={24} />
              <Text style={[styles.barLabel, { color }]}>{labels[tab.key]}</Text>
            </Pressable>
          );
        })}
      </View>
    );
  }

  return (
    <View style={[styles.dockWrap, { bottom: Math.max(insets.bottom, 12) }]} pointerEvents="box-none">
      <View style={[styles.dock, { backgroundColor: c.surface, borderColor: c.border }]} accessibilityRole="tablist">
        {tabs.map((tab) => {
          const on = path === tab.href;
          return (
            <Pressable key={tab.key} accessibilityRole="tab" accessibilityState={{ selected: on }} accessibilityLabel={labels[tab.key]} onPress={() => router.navigate(tab.href as Href)}
              style={[styles.dockItem, { minHeight: world.touchTarget }, on && styles.dockOn]}>
              <TabIcon tab={tab.key} color={on ? '#FFFFFF' : c.textMuted} size={22} />
              {on && <Text style={styles.dockLabel}>{labels[tab.key]}</Text>}
            </Pressable>
          );
        })}
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  bar: { position: 'absolute', left: 0, right: 0, bottom: 0, flexDirection: 'row', borderTopWidth: 1, paddingTop: 6 },
  barItem: { flex: 1, alignItems: 'center', justifyContent: 'center', gap: 2 },
  barLabel: { fontFamily: fontFamily.headingBold, fontSize: 12 },
  dockWrap: { position: 'absolute', left: 0, right: 0, alignItems: 'center' },
  dock: { flexDirection: 'row', gap: 4, padding: 6, borderRadius: 999, borderWidth: 1, shadowColor: '#17202D', shadowOpacity: 0.12, shadowRadius: 18, shadowOffset: { width: 0, height: 8 }, elevation: 6 },
  dockItem: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 14, borderRadius: 999 },
  dockOn: { backgroundColor: '#17202D' },
  dockLabel: { color: '#FFFFFF', fontFamily: fontFamily.headingBold, fontSize: 14 },
});
