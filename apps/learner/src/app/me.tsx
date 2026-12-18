import { router } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Avatar } from '@/components/avatar';
import { PinGate } from '@/components/pin-gate';
import { Button, WorldBadge, WorldScreen } from '@/components/ui';
import { WorldNav } from '@/components/world-nav';
import { useT } from '@/i18n/use-t';
import { markGatePassed } from '@/session/gate-pass';
import { useSession } from '@/session/session';
import { useLowData } from '@/theme/low-data';
import { fontFamily, useWorld } from '@/theme/world';

/** Me: profile, world, low-data mode; switch learner or sign out (behind the parent gate for child sessions). */
export default function Me() {
  const { world } = useWorld();
  const { learner, ownLogin, leaveLearner, signOut } = useSession();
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

      <Button variant="dark" label={learner?.avatar_set ? 'Change my avatar' : 'Make my avatar'} onPress={() => router.push('/avatar')} />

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

const styles = StyleSheet.create({
  card: { flexDirection: 'row', alignItems: 'center', gap: 16, padding: 18, borderWidth: 1 },
  name: { fontFamily: fontFamily.heading, fontSize: 24 },
  meta: { fontFamily: fontFamily.body, fontSize: 14 },
  section: { fontFamily: fontFamily.heading, fontSize: 17 },
  segment: { flexDirection: 'row', gap: 6, backgroundColor: '#F5F7FA', borderRadius: 16, padding: 4, marginTop: 10 },
  option: { flex: 1, borderRadius: 12, alignItems: 'center', justifyContent: 'center' },
  optionOn: { backgroundColor: '#17202D' },
  optionText: { fontFamily: fontFamily.headingBold, fontSize: 14, color: '#647084' },
});
