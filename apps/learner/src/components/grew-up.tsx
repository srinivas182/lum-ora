import { worlds } from '@lumora/tokens';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { request, type AvatarState } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';
import { AvatarFigure } from './avatar';

/**
 * "Your avatar grew up too": after the 8th or 14th birthday, shows the same
 * look before and after, once. Tapping it marks it seen.
 */
export function GrewUp() {
  const { learner, learnerToken, guardianToken } = useSession();
  const { world } = useWorld();
  const [state, setState] = useState<AvatarState | null>(null);
  const token = learnerToken ?? guardianToken;

  useEffect(() => {
    if (!learner?.avatar_set) return;
    request<{ data: AvatarState }>('GET', `/learners/${learner.uuid}/avatar`, undefined, token).then((r) => setState(r.data)).catch(() => undefined);
  }, [learner?.uuid, learner?.avatar_set, token]);

  if (!learner || !state?.grew_up) return null;
  const { from, to } = state.grew_up;
  const c = world.colors;

  return (
    <Pressable accessibilityRole="button" accessibilityLabel={`Your avatar grew up too. Now in ${worlds[to].name}. Tap to close.`}
      onPress={() => { setState(null); void request('POST', `/learners/${learner.uuid}/avatar/seen`, undefined, token).catch(() => undefined); }}
      style={[styles.card, { backgroundColor: c.surface, borderColor: c.accent, borderRadius: world.radius.lg }]}>
      <Text style={[styles.title, { color: c.text }]}>Your avatar grew up too!</Text>
      <View style={styles.row}>
        <View style={styles.col}>
          <AvatarFigure choice={state.choice} world={from} size={96} />
          <Text style={[styles.caption, { color: c.textMuted }]}>{worlds[from].name}</Text>
        </View>
        <Text style={[styles.arrow, { color: c.accent }]}>→</Text>
        <View style={styles.col}>
          <AvatarFigure choice={state.choice} world={to} size={96} />
          <Text style={[styles.caption, { color: c.textMuted }]}>{worlds[to].name}</Text>
        </View>
      </View>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  card: { borderWidth: 2, padding: 16, gap: 10, alignItems: 'center' },
  title: { fontFamily: fontFamily.heading, fontSize: 20 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  col: { alignItems: 'center', gap: 4 },
  arrow: { fontFamily: fontFamily.heading, fontSize: 28 },
  caption: { fontFamily: fontFamily.bodyBold, fontSize: 12 },
});
