import { router } from 'expo-router';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { fontFamily, useWorld } from '@/theme/world';
import { DoorIcon, type DoorKey } from './icons';
import { Lumi } from './lumi';

const plan: Record<DoorKey, { title: string; sprint: string }> = {
  explore: { title: 'Explore', sprint: 'Discovery activities and the Strength Map arrive in Sprints 5–6.' },
  learn: { title: 'Learn', sprint: 'Grade-based lessons and Lum AI arrive in Sprints 3–4.' },
  build: { title: 'Build', sprint: 'The Skills Workbench arrives in Sprints 7–8.' },
};

/** Placeholder for a door until its feature sprint lands. */
export function DoorScreen({ door }: { door: DoorKey }) {
  const { world } = useWorld();
  const c = world.colors;
  return (
    <SafeAreaView style={[styles.safe, { backgroundColor: c.background }]}>
      <View style={styles.wrap}>
        <View style={[styles.badge, { backgroundColor: c.accentSoft, borderRadius: world.radius.lg }]}>
          <DoorIcon door={door} size={44} color={c.accentText} />
        </View>
        <Text style={[styles.title, { color: c.text, fontSize: 28 * world.typeScale }]}>{plan[door].title}</Text>
        <Text style={[styles.body, { color: c.textMuted }]}>{plan[door].sprint}</Text>
        <Lumi size={88} />
          <Pressable
            onPress={() => router.replace('/')}
            accessibilityRole="button"
            style={[styles.button, { backgroundColor: c.primary, borderRadius: world.radius.md, minHeight: world.touchTarget }]}
          >
            <Text style={[styles.buttonText, { color: c.onPrimary }]}>Back home</Text>
          </Pressable>
      </View>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1 },
  wrap: { flex: 1, alignItems: 'center', justifyContent: 'center', padding: 24, gap: 14 },
  badge: { width: 96, height: 96, alignItems: 'center', justifyContent: 'center' },
  title: { fontFamily: fontFamily.heading },
  body: { fontFamily: fontFamily.body, fontSize: 15, textAlign: 'center', maxWidth: 320 },
  button: { paddingHorizontal: 28, justifyContent: 'center', alignItems: 'center' },
  buttonText: { fontFamily: fontFamily.headingBold, fontSize: 16 },
});
