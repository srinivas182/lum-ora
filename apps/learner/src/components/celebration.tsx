import { router, useSegments } from 'expo-router';
import { useCallback, useEffect, useRef, useState } from 'react';
import { AccessibilityInfo, Animated, Easing, Modal, Pressable, StyleSheet, Text, View, useWindowDimensions } from 'react-native';
import { useT } from '@/i18n/use-t';
import { request, type Celebration } from '@/lib/api';
import { useSession } from '@/session/session';
import { useLowData } from '@/theme/low-data';
import { fontFamily, useWorld } from '@/theme/world';

type Listener = (badges: Celebration[]) => void;
const listeners = new Set<Listener>();

/** Celebrate badges from a reply (Workbench test replies carry `celebrate`). */
export function celebrate(badges: Celebration[] | undefined): void {
  if (badges && badges.length > 0) listeners.forEach((l) => l(badges));
}

/**
 * Badge celebration (Sprint 10C, S10-5), the same as the website: the badge,
 * what it is for and any avatar item it unlocked. Confetti lasts under two
 * seconds and is skipped for reduced motion and low data. Badges earned
 * elsewhere are picked up when the learner moves to another screen.
 */
export function CelebrationHost() {
  const { status, learner, learnerToken, account } = useSession();
  const { world } = useWorld();
  const lowData = useLowData();
  const t = useT();
  const segments = useSegments();
  const locale = account?.locale === 'zu' ? 'zu' : 'en';
  const [queue, setQueue] = useState<Celebration[]>([]);
  const [still, setStill] = useState(false);
  const shown = useRef(new Set<string>());
  const fall = useRef(new Animated.Value(0)).current;
  const { width, height } = useWindowDimensions();
  const c = world.colors;
  const active = status === 'learner' && !!learner && !!learnerToken && learner.onboarded;

  const add = useCallback((badges: Celebration[]) => {
    const fresh = badges.filter((b) => !shown.current.has(b.key));
    fresh.forEach((b) => shown.current.add(b.key));
    if (fresh.length > 0) setQueue((q) => [...q, ...fresh]);
  }, []);

  useEffect(() => { void AccessibilityInfo.isReduceMotionEnabled().then(setStill).catch(() => undefined); }, []);
  useEffect(() => { listeners.add(add); return () => { listeners.delete(add); }; }, [add]);
  useEffect(() => {
    if (!active) return;
    request<{ data: Celebration[] }>('GET', `/learners/${learner!.uuid}/celebrations`, undefined, learnerToken).then((r) => add(r.data)).catch(() => undefined);
  }, [active, learner, learnerToken, segments[0], add]);

  const current = queue[0];
  const calm = still || lowData.enabled;
  useEffect(() => {
    if (!current || calm) return;
    fall.setValue(0);
    Animated.timing(fall, { toValue: 1, duration: 1600, easing: Easing.in(Easing.quad), useNativeDriver: true }).start();
  }, [current, calm, fall]);

  if (!current || !active) return null;
  const close = () => {
    if (queue.length === 1) void request('POST', `/learners/${learner!.uuid}/badges/seen`, {}, learnerToken).catch(() => undefined);
    setQueue((q) => q.slice(1));
  };
  const colours = [c.primary, c.accent, '#F6C445', '#5BC0A8'];

  return (
    <Modal transparent animationType={calm ? 'none' : 'fade'} onRequestClose={close} accessibilityViewIsModal>
      <View style={styles.backdrop}>
        {!calm && (
          <View pointerEvents="none" style={StyleSheet.absoluteFill} importantForAccessibility="no-hide-descendants">
            {Array.from({ length: 20 }, (_, i) => (
              <Animated.View key={`${current.key}-${i}`} style={[styles.piece, { left: ((i * 37) % 100) / 100 * width, backgroundColor: colours[i % 4],
                transform: [{ translateY: fall.interpolate({ inputRange: [0, 1], outputRange: [-40 - (i % 5) * 30, height + 40] }) }, { rotate: fall.interpolate({ inputRange: [0, 1], outputRange: ['0deg', `${360 + i * 20}deg`] }) }] }]} />
            ))}
          </View>
        )}
        <View style={[styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]} accessibilityRole="alert">
          <Text style={[styles.kicker, { color: c.textMuted }]}>{t('celebrate.title')}</Text>
          <View style={[styles.medal, { backgroundColor: c.accentSoft }]}><Text style={styles.icon} accessibilityElementsHidden>{current.icon}</Text></View>
          <Text style={[styles.title, { color: c.text }]} accessibilityRole="header">{current.title[locale]}</Text>
          <Text style={[styles.body, { color: c.textMuted }]}>{current.about[locale]}</Text>
          {current.item && <Text style={[styles.item, { backgroundColor: c.accentSoft, color: c.text }]}>{t('celebrate.item', { name: current.item.name })}</Text>}
          <View style={styles.row}>
            {current.item && (
              <Pressable accessibilityRole="button" onPress={() => { close(); router.push('/avatar'); }} style={[styles.button, { borderWidth: 1, borderColor: c.border, minHeight: world.touchTarget }]}>
                <Text style={[styles.buttonText, { color: c.text }]}>{t('celebrate.wear')}</Text>
              </Pressable>
            )}
            <Pressable accessibilityRole="button" onPress={close} style={[styles.button, { backgroundColor: c.primary, minHeight: world.touchTarget }]}>
              <Text style={[styles.buttonText, { color: c.onPrimary }]}>{t('celebrate.close')}</Text>
            </Pressable>
          </View>
        </View>
      </View>
    </Modal>
  );
}

const styles = StyleSheet.create({
  backdrop: { flex: 1, backgroundColor: 'rgba(0,0,0,0.4)', alignItems: 'center', justifyContent: 'center', padding: 20 },
  piece: { position: 'absolute', top: 0, width: 8, height: 12, borderRadius: 2 },
  card: { width: '100%', maxWidth: 380, borderWidth: 1, padding: 24, alignItems: 'center', gap: 10 },
  kicker: { fontFamily: fontFamily.bodyBold, fontSize: 13, letterSpacing: 1, textTransform: 'uppercase' },
  medal: { width: 96, height: 96, borderRadius: 48, alignItems: 'center', justifyContent: 'center' },
  icon: { fontSize: 48 },
  title: { fontFamily: fontFamily.heading, fontSize: 24, textAlign: 'center' },
  body: { fontFamily: fontFamily.body, fontSize: 16, textAlign: 'center' },
  item: { fontFamily: fontFamily.bodyBold, fontSize: 15, paddingHorizontal: 12, paddingVertical: 8, borderRadius: 14, overflow: 'hidden' },
  row: { flexDirection: 'row', gap: 10, marginTop: 6 },
  button: { borderRadius: 16, paddingHorizontal: 18, justifyContent: 'center' },
  buttonText: { fontFamily: fontFamily.heading, fontSize: 16 },
});
