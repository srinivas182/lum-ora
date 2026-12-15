import { Pressable, StyleSheet, Text, View } from 'react-native';
import { worldKeys, worlds } from '@lumora/tokens';
import { fontFamily, useWorld } from '@/theme/world';

/**
 * Preview switcher between the three age worlds. Families see this on the
 * website; in the signed-in app the world follows the learner's birthday.
 */
export function WorldSwitcher() {
  const { world, setWorld } = useWorld();
  return (
    <View style={[styles.wrap, { borderColor: world.colors.border, backgroundColor: world.colors.surface }]} accessibilityRole="tablist">
      {worldKeys.map((key) => {
        const on = key === world.key;
        return (
          <Pressable
            key={key}
            accessibilityRole="tab"
            accessibilityState={{ selected: on }}
            onPress={() => setWorld(key)}
            style={[styles.item, { minHeight: 40, backgroundColor: on ? '#F5C84B' : 'transparent' }]}
          >
            <Text style={[styles.label, { color: on ? '#17202D' : world.colors.textMuted }]}>{worlds[key].band.split(' ')[0]}</Text>
            <Text style={[styles.ages, { color: on ? '#17202D' : world.colors.textMuted }]}>
              {worlds[key].ages.from}–{worlds[key].ages.to}
            </Text>
          </Pressable>
        );
      })}
    </View>
  );
}

const styles = StyleSheet.create({
  wrap: { flexDirection: 'row', borderRadius: 999, borderWidth: 1, padding: 4, gap: 4, alignSelf: 'center' },
  item: { flexDirection: 'row', alignItems: 'center', gap: 6, paddingHorizontal: 14, borderRadius: 999 },
  label: { fontFamily: fontFamily.headingBold, fontSize: 14 },
  ages: { fontFamily: fontFamily.body, fontSize: 12 },
});
