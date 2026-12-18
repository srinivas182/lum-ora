import { worlds } from '@lumora/tokens';
import { router } from 'expo-router';
import { useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { AvatarBadge } from '@/components/avatar';
import { Lumi } from '@/components/lumi';
import { PinGate } from '@/components/pin-gate';
import { Notice } from '@/components/ui';
import { useT } from '@/i18n/use-t';
import { messageOf, type Learner } from '@/lib/api';
import { markGatePassed } from '@/session/gate-pass';
import { useSession } from '@/session/session';
import { fontFamily } from '@/theme/world';

/** "Who's learning?": each child tinted by their world, plus Grown-ups behind the parent PIN. */
export default function Who() {
  const t = useT();
  const { account, openLearner } = useSession();
  const [gate, setGate] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [opening, setOpening] = useState<string | null>(null);

  async function open(child: Learner) {
    setOpening(child.uuid);
    setError(null);
    try {
      await openLearner(child);
      router.replace('/');
    } catch (e) {
      setError(messageOf(e));
    } finally {
      setOpening(null);
    }
  }

  return (
    <SafeAreaView style={styles.safe}>
      <ScrollView contentContainerStyle={styles.wrap}>
        <Lumi size={84} mood="happy" />
        <Text style={styles.title} accessibilityRole="header">{t('who.title')}</Text>
        {error && <Notice tone="error">{error}</Notice>}
        <View style={styles.grid}>
          {account?.learners.map((child) => {
            const w = worlds[child.world.key];
            return (
              <Pressable key={child.uuid} accessibilityRole="button" accessibilityLabel={`${child.display_name}, ${w.band}`} onPress={() => open(child)} disabled={!!opening}
                style={({ pressed }) => [styles.child, { transform: [{ scale: pressed ? 0.96 : 1 }], opacity: opening && opening !== child.uuid ? 0.5 : 1 }]}>
                {child.avatar_set ? (
                  <AvatarBadge choice={child.avatar} world={child.world.key} size={96} />
                ) : (
                  <View style={[styles.avatar, { backgroundColor: w.colors.accentSoft, borderColor: w.colors.accent }]}>
                    <Text style={[styles.initial, { color: w.colors.text }]}>{child.first_name.charAt(0).toUpperCase()}</Text>
                  </View>
                )}
                <Text style={styles.name}>{child.display_name}</Text>
                <Text style={[styles.world, { color: w.colors.accentText }]}>{w.name}</Text>
              </Pressable>
            );
          })}
        </View>
        <Pressable accessibilityRole="button" onPress={() => setGate(true)} style={styles.grownUps}>
          <Text style={styles.grownUpsText}>🔒 {t('who.grownUps')}</Text>
        </Pressable>
      </ScrollView>
      <PinGate visible={gate} onCancel={() => setGate(false)} onPass={() => { setGate(false); markGatePassed(); router.push('/grown-ups'); }} />
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: '#F5F7FA' },
  wrap: { alignItems: 'center', padding: 24, gap: 20, maxWidth: 720, width: '100%', alignSelf: 'center' },
  title: { fontFamily: fontFamily.heading, fontSize: 32, color: '#17202D' },
  grid: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'center', gap: 16 },
  child: { width: 150, alignItems: 'center', gap: 8, padding: 16, borderRadius: 28, backgroundColor: '#FFFFFF', borderWidth: 1, borderColor: '#E3E7EE', minHeight: 64 },
  avatar: { width: 92, height: 92, borderRadius: 46, borderWidth: 4, alignItems: 'center', justifyContent: 'center' },
  initial: { fontFamily: fontFamily.heading, fontSize: 40 },
  name: { fontFamily: fontFamily.heading, fontSize: 18, color: '#17202D' },
  world: { fontFamily: fontFamily.bodyBold, fontSize: 13 },
  grownUps: { minHeight: 52, paddingHorizontal: 22, borderRadius: 999, backgroundColor: '#17202D', justifyContent: 'center' },
  grownUpsText: { fontFamily: fontFamily.heading, fontSize: 16, color: '#FFFFFF' },
});
