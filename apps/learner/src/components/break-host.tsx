import { BREAK_ACTIVITIES, BREAK_SECONDS, breakDue, freshBreakState, interacted, tick, type BreakActivity, type BreakState } from '@lumora/core';
import { useEffect, useRef, useState } from 'react';
import { AccessibilityInfo, Animated, AppState, Easing, Modal, Pressable, StyleSheet, Text, View } from 'react-native';
import { Lumi } from '@/components/lumi';
import { useT } from '@/i18n/use-t';
import { useSession } from '@/session/session';
import { deviceReadAloud } from '@/speech/read-aloud';
import { fontFamily, useWorld } from '@/theme/world';

let state: BreakState = freshBreakState(Date.now());

/** Called for every touch in the app (root view), so only active time counts. */
export function noteInteraction(): void {
  state = interacted(state, Date.now());
}

/**
 * Gentle breaks (Sprint 11B, S11-4), the same as the website. When active
 * learning reaches the child's break time, Lumi offers a one-minute break.
 * Little Builders need a grown-up to hold the button to skip it.
 */
export function BreakHost() {
  const { status, learner, learnerToken } = useSession();
  const [due, setDue] = useState(false);
  const every = status === 'learner' && learnerToken && learner?.onboarded ? learner.break_every ?? 0 : 0;
  const visible = useRef(AppState.currentState === 'active');

  useEffect(() => {
    const sub = AppState.addEventListener('change', (s) => { visible.current = s === 'active'; });
    return () => sub.remove();
  }, []);
  useEffect(() => {
    if (every <= 0) return;
    const id = setInterval(() => {
      state = tick(state, Date.now(), visible.current);
      if (breakDue(state, every)) setDue(true);
    }, 15_000);
    return () => clearInterval(id);
  }, [every]);

  if (!due || every <= 0) return null;
  return <BreakCard onDone={() => { state = freshBreakState(Date.now()); deviceReadAloud.stop(); setDue(false); }} language={learner?.home_language ?? 'en'} />;
}

function BreakCard({ onDone, language }: { onDone: () => void; language: string }) {
  const t = useT();
  const { world } = useWorld();
  const { account } = useSession();
  const ui = account?.locale === 'zu' ? 'zu' : 'en';
  const lang = language === 'zu' ? 'zu' : 'en';
  const c = world.colors;
  const [activity, setActivity] = useState<BreakActivity | null>(null);
  const [step, setStep] = useState(0);
  const [finished, setFinished] = useState(false);
  const [still, setStill] = useState(false);
  const hold = useRef(new Animated.Value(0)).current;
  const breathe = useRef(new Animated.Value(0.7)).current;
  const say = (text: string) => void deviceReadAloud.speak(text, { language: lang });

  useEffect(() => { void AccessibilityInfo.isReduceMotionEnabled().then(setStill).catch(() => undefined); say(t('break.title')); }, []);
  useEffect(() => {
    if (!activity) return;
    const line = activity.steps[step];
    if (line) say(line[lang]);
    const id = setTimeout(() => {
      if (step + 1 < activity.steps.length) setStep(step + 1);
      else { setFinished(true); say(t('break.done')); }
    }, (BREAK_SECONDS * 1000) / activity.steps.length);
    return () => clearTimeout(id);
  }, [activity, step]);
  useEffect(() => {
    if (activity?.key !== 'breathe' || still) return;
    const loop = Animated.loop(Animated.sequence([
      Animated.timing(breathe, { toValue: 1.15, duration: 4000, easing: Easing.inOut(Easing.quad), useNativeDriver: true }),
      Animated.timing(breathe, { toValue: 0.7, duration: 4000, easing: Easing.inOut(Easing.quad), useNativeDriver: true }),
    ]));
    loop.start();
    return () => loop.stop();
  }, [activity, still, breathe]);

  const startHold = () => Animated.timing(hold, { toValue: 1, duration: 2000, useNativeDriver: false }).start(({ finished: ok }) => { if (ok) onDone(); });
  const stopHold = () => { hold.stopAnimation(); hold.setValue(0); };

  return (
    <Modal transparent animationType="fade" onRequestClose={() => undefined} accessibilityViewIsModal>
      <View style={styles.backdrop}>
        <View style={[styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
          <Lumi size={100} mood={finished ? 'celebrating' : 'happy'} />
          {finished ? (
            <>
              <Text style={[styles.title, { color: c.text }]} accessibilityRole="header">{t('break.done')}</Text>
              <Pressable accessibilityRole="button" onPress={onDone} style={[styles.primary, { backgroundColor: c.primary }]}><Text style={[styles.primaryText, { color: c.onPrimary }]}>{t('break.back')}</Text></Pressable>
            </>
          ) : activity ? (
            <>
              <Text style={[styles.title, { color: c.text }]} accessibilityRole="header">{activity.icon} {activity.title[ui]}</Text>
              {activity.key === 'breathe' && <Animated.View style={[styles.bubble, { backgroundColor: c.accentSoft, transform: [{ scale: breathe }] }]} />}
              <Text style={[styles.step, { color: c.text }]} accessibilityLiveRegion="polite">{activity.steps[step]?.[ui]}</Text>
            </>
          ) : (
            <>
              <Text style={[styles.title, { color: c.text }]} accessibilityRole="header">{t('break.title')}</Text>
              <Text style={[styles.body, { color: c.textMuted }]}>{t('break.body')}</Text>
              <View style={styles.row}>
                {BREAK_ACTIVITIES.map((a) => (
                  <Pressable key={a.key} accessibilityRole="button" accessibilityLabel={a.title[ui]} onPress={() => setActivity(a)} style={[styles.tile, { borderColor: c.border }]}>
                    <Text style={{ fontSize: 34 }}>{a.icon}</Text>
                    <Text style={[styles.small, { color: c.text }]}>{a.title[ui]}</Text>
                  </Pressable>
                ))}
              </View>
            </>
          )}
          {!finished && (world.key === 'little' ? (
            <Pressable accessibilityRole="button" accessibilityLabel={t('break.grownUp')} onPressIn={startHold} onPressOut={stopHold} style={[styles.hold, { borderColor: c.border }]}>
              <Animated.View style={[StyleSheet.absoluteFill, { backgroundColor: c.accentSoft, width: hold.interpolate({ inputRange: [0, 1], outputRange: ['0%', '100%'] }) }]} />
              <Text style={[styles.small, { color: c.text }]}>{t('break.grownUp')}</Text>
            </Pressable>
          ) : (
            <Pressable accessibilityRole="button" onPress={onDone}><Text style={[styles.link, { color: c.text }]}>{t('break.carryOn')}</Text></Pressable>
          ))}
        </View>
      </View>
    </Modal>
  );
}

const styles = StyleSheet.create({
  backdrop: { flex: 1, backgroundColor: 'rgba(0,0,0,0.4)', alignItems: 'center', justifyContent: 'center', padding: 20 },
  card: { width: '100%', maxWidth: 400, borderWidth: 1, padding: 22, alignItems: 'center', gap: 12 },
  title: { fontFamily: fontFamily.heading, fontSize: 24, textAlign: 'center' },
  body: { fontFamily: fontFamily.body, fontSize: 15, textAlign: 'center' },
  step: { fontFamily: fontFamily.heading, fontSize: 20, textAlign: 'center' },
  small: { fontFamily: fontFamily.bodyBold, fontSize: 13, textAlign: 'center' },
  row: { flexDirection: 'row', gap: 10 },
  tile: { flex: 1, borderWidth: 2, borderRadius: 16, minHeight: 104, alignItems: 'center', justifyContent: 'center', padding: 6, gap: 4 },
  bubble: { width: 96, height: 96, borderRadius: 48 },
  primary: { borderRadius: 18, paddingHorizontal: 24, paddingVertical: 14 },
  primaryText: { fontFamily: fontFamily.heading, fontSize: 18 },
  hold: { alignSelf: 'stretch', borderWidth: 1, borderRadius: 16, minHeight: 48, alignItems: 'center', justifyContent: 'center', overflow: 'hidden' },
  link: { fontFamily: fontFamily.bodyBold, fontSize: 14, textDecorationLine: 'underline' },
});
