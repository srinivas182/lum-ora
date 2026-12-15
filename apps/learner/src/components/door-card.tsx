import { router, type Href } from 'expo-router';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { fontFamily, useWorld } from '@/theme/world';
import { DoorIcon, type DoorKey } from './icons';

const copy: Record<DoorKey, { title: string; little: string; rising: string; future: string }> = {
  explore: { title: 'Explore', little: 'Find what you love', rising: 'Discover your strengths', future: 'Careers, subjects and your path' },
  learn: { title: 'Learn', little: 'Stories and counting', rising: 'Your grade, lesson by lesson', future: 'Your subjects, mocks and help' },
  build: { title: 'Build', little: 'Blocks and drawing', rising: 'Try real skills on the workbench', future: 'Projects for your portfolio' },
};

const tone: Record<DoorKey, 0 | 1 | 2> = { explore: 0, learn: 1, build: 2 };

/** One of the three doors, styled for the active age world. */
export function DoorCard({ door }: { door: DoorKey }) {
  const { world } = useWorld();
  const c = world.colors;
  const big = world.key === 'little';
  const fills = {
    little: ['#7CC8FF', '#F5C84B', '#FF9C76'],
    rising: ['#EF5B37', '#F5C84B', '#FF8F3A'],
    future: ['#17202D', '#F5C84B', '#E6EBF2'],
  }[world.key];
  const fill = fills[tone[door]]!;
  const iconColor = fill === '#17202D' || fill === '#EF5B37' ? '#FFFFFF' : '#17202D';

  return (
      <Pressable
        onPress={() => router.push(`/${door}` as Href)}
        accessibilityRole="button"
        accessibilityLabel={`${copy[door].title}: ${copy[door][world.key]}`}
        style={({ pressed }) => [
          styles.card,
          big ? styles.cardBig : styles.cardRow,
          {
            backgroundColor: c.surface,
            borderRadius: world.radius.lg,
            borderColor: c.border,
            minHeight: world.touchTarget + 24,
            transform: [{ scale: pressed ? 0.97 : 1 }],
          },
        ]}
      >
        <View
          style={[
            styles.icon,
            { backgroundColor: fill, width: big ? 72 : 52, height: big ? 72 : 52, borderRadius: big ? 36 : world.radius.md },
          ]}
        >
          <DoorIcon door={door} size={big ? 34 : 26} color={iconColor} />
        </View>
        <View style={big ? styles.textBig : styles.textRow}>
          <Text style={[styles.title, { color: c.text, fontSize: 18 * world.typeScale }]}>{copy[door].title}</Text>
          <Text style={[styles.sub, { color: c.textMuted, textAlign: big ? 'center' : 'left' }]}>{copy[door][world.key]}</Text>
        </View>
      </Pressable>
  );
}

const styles = StyleSheet.create({
  card: {
    borderWidth: 1,
    shadowColor: '#8C3C1E',
    shadowOpacity: 0.08,
    shadowRadius: 16,
    shadowOffset: { width: 0, height: 8 },
    elevation: 2,
  },
  cardBig: { flex: 1, flexBasis: 0, alignItems: 'center', paddingVertical: 16, paddingHorizontal: 8, gap: 10 },
  cardRow: { flexDirection: 'row', alignItems: 'center', padding: 14, gap: 14 },
  icon: { alignItems: 'center', justifyContent: 'center' },
  textBig: { alignItems: 'center' },
  textRow: { flex: 1 },
  title: { fontFamily: fontFamily.heading },
  sub: { fontFamily: fontFamily.body, fontSize: 13, marginTop: 2 },
});
