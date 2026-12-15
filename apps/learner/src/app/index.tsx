import { ScrollView, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { Avatar } from '@/components/avatar';
import { DoorCard } from '@/components/door-card';
import { Lumi } from '@/components/lumi';
import { WorldSwitcher } from '@/components/world-switcher';
import { fontFamily, useWorld } from '@/theme/world';

const greeting = {
  little: { name: 'Lwazi', line: 'Hi Lwazi! What shall we do today?' },
  rising: { name: 'Thabo', line: 'Grade 6 · Term 2 · ready for lesson 3?' },
  future: { name: 'Amahle', line: 'Grade 10 · your plan for today' },
} as const;

/** Home: the app shell with the three doors, styled for the active age world. */
export default function Home() {
  const { world } = useWorld();
  const c = world.colors;
  const g = greeting[world.key];
  const little = world.key === 'little';

  return (
    <SafeAreaView style={[styles.safe, { backgroundColor: c.background }]}>
      <ScrollView contentContainerStyle={styles.content}>
        <View style={styles.top}>
          <WorldSwitcher />
        </View>

        <View style={styles.header}>
          <Avatar size={52} />
          <View style={{ flex: 1 }}>
            <Text style={[styles.hello, { color: c.textMuted }]}>{world.band}</Text>
            <Text style={[styles.name, { color: c.text, fontSize: 24 * world.typeScale }]}>{g.name}</Text>
          </View>
        </View>

        <View
          style={[
            styles.hero,
            { backgroundColor: little ? c.accentSoft : c.surface, borderRadius: world.radius.lg, borderColor: c.border },
          ]}
        >
          <Lumi size={little ? 110 : 72} />
          <View style={[styles.bubble, { backgroundColor: c.surface, borderRadius: world.radius.md }]}>
            <Text style={[styles.bubbleText, { color: c.text, fontSize: 16 * world.typeScale }]}>{g.line}</Text>
            {world.speakPrompts && <Text style={[styles.speaking, { color: c.accentText }]}>Lumi reads this aloud</Text>}
          </View>
        </View>

        <View style={little ? styles.doorsRow : styles.doorsCol}>
          <DoorCard door="explore" />
          <DoorCard door="learn" />
          <DoorCard door="build" />
        </View>

        <Text style={[styles.footer, { color: c.textMuted }]}>
          {world.name} · Sprint 0 preview of the Lumora app shell
        </Text>
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1 },
  content: { padding: 20, gap: 18, maxWidth: 720, width: '100%', alignSelf: 'center' },
  top: { alignItems: 'center' },
  header: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  hello: { fontFamily: fontFamily.body, fontSize: 13 },
  name: { fontFamily: fontFamily.heading },
  hero: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 16, borderWidth: 1 },
  bubble: { flex: 1, padding: 14 },
  bubbleText: { fontFamily: fontFamily.headingBold },
  speaking: { fontFamily: fontFamily.bodyBold, fontSize: 12, marginTop: 6 },
  doorsRow: { flexDirection: 'row', gap: 12 },
  doorsCol: { gap: 12 },
  footer: { fontFamily: fontFamily.body, fontSize: 12, textAlign: 'center', marginTop: 8 },
});
