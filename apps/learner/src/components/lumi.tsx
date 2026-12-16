import { useEffect, useMemo, useRef, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import Animated, { Easing, useAnimatedStyle, useReducedMotion, useSharedValue, withRepeat, withSequence, withSpring, withTiming } from 'react-native-reanimated';
import Svg, { Circle, Defs, Ellipse, Path, RadialGradient, Stop } from 'react-native-svg';
import { speaksAutomatically, wordIndexAt, words } from '@/lib/logic';
import { useSession } from '@/session/session';
import { deviceReadAloud } from '@/speech/read-aloud';
import { useLowData } from '@/theme/low-data';
import { fontFamily, useWorld } from '@/theme/world';

export type LumiMood = 'idle' | 'talking' | 'happy' | 'thinking' | 'celebrating' | 'resting';

/** Lumi, the Lumora guide. Same character in every world; size and voice change by age. */
export function Lumi({ size = 96, mood = 'idle' }: { size?: number; mood?: LumiMood }) {
  const reduce = useReducedMotion();
  const { enabled: lowData } = useLowData();
  const still = reduce || lowData;
  const y = useSharedValue(0);
  const scale = useSharedValue(1);

  useEffect(() => {
    if (still) {
      y.value = 0;
      scale.value = 1;
      return;
    }
    if (mood === 'celebrating') {
      y.value = withRepeat(withSequence(withTiming(-14, { duration: 220 }), withSpring(0)), 3);
    } else if (mood === 'talking') {
      scale.value = withRepeat(withSequence(withTiming(1.04, { duration: 180 }), withTiming(1, { duration: 180 })), -1);
    } else {
      scale.value = withTiming(1);
      y.value = withRepeat(withSequence(withTiming(-4, { duration: 1400, easing: Easing.inOut(Easing.quad) }), withTiming(0, { duration: 1400, easing: Easing.inOut(Easing.quad) })), -1);
    }
  }, [mood, still, y, scale]);

  const style = useAnimatedStyle(() => ({ transform: [{ translateY: y.value }, { scale: scale.value }] }));
  const eyesClosed = mood === 'resting';
  const look = mood === 'thinking' ? -2.5 : 0;

  return (
    <Animated.View style={style} accessible accessibilityLabel="Lumi">
      <Svg width={size} height={size * 1.08} viewBox="0 0 100 108">
        <Defs>
          <RadialGradient id="lumiBody" cx="35%" cy="30%" r="75%">
            <Stop offset="0" stopColor="#FFF3B0" />
            <Stop offset="0.45" stopColor="#FFD54A" />
            <Stop offset="1" stopColor="#E6A817" />
          </RadialGradient>
        </Defs>
        <Ellipse cx="50" cy="102" rx="26" ry="5" fill="#17202D" opacity={0.12} />
        <Path d="M50 22 L50 8" stroke="#E0AE2C" strokeWidth={4} strokeLinecap="round" />
        <Circle cx="50" cy="7" r="5" fill="#F5C84B" />
        <Path d="M38 24 L32 12" stroke="#E0AE2C" strokeWidth={3.5} strokeLinecap="round" />
        <Path d="M62 24 L68 12" stroke="#E0AE2C" strokeWidth={3.5} strokeLinecap="round" />
        <Circle cx="50" cy="60" r="38" fill="url(#lumiBody)" />
        {eyesClosed ? (
          <>
            <Path d="M31 57 Q38 62 45 57" stroke="#17202D" strokeWidth={3} fill="none" strokeLinecap="round" />
            <Path d="M55 57 Q62 62 69 57" stroke="#17202D" strokeWidth={3} fill="none" strokeLinecap="round" />
          </>
        ) : (
          <>
            <Circle cx="38" cy="56" r="10" fill="#FFFFFF" />
            <Circle cx="62" cy="56" r="10" fill="#FFFFFF" />
            <Circle cx="40" cy={57 + look} r="5.5" fill="#17202D" />
            <Circle cx="60" cy={57 + look} r="5.5" fill="#17202D" />
            <Circle cx="42" cy={55 + look} r="1.8" fill="#FFFFFF" />
            <Circle cx="62" cy={55 + look} r="1.8" fill="#FFFFFF" />
          </>
        )}
        {mood === 'celebrating' || mood === 'happy' ? (
          <Path d="M39 72 Q50 86 61 72 Z" fill="#17202D" />
        ) : mood === 'talking' ? (
          <Ellipse cx="50" cy="76" rx="6" ry="5" fill="#17202D" />
        ) : mood === 'thinking' ? (
          <Path d="M43 76 L57 74" stroke="#17202D" strokeWidth={3.5} strokeLinecap="round" />
        ) : (
          <Path d="M40 74 Q50 82 60 74" stroke="#17202D" strokeWidth={3.5} fill="none" strokeLinecap="round" />
        )}
        <Ellipse cx="28" cy="70" rx="5" ry="3" fill="#FF9C76" opacity={0.5} />
        <Ellipse cx="72" cy="70" rx="5" ry="3" fill="#FF9C76" opacity={0.5} />
      </Svg>
    </Animated.View>
  );
}

/**
 * Lumi with a speech bubble. Little Builders: Lumi is big and reads every
 * prompt aloud automatically, highlighting each word. Rising and Future:
 * read aloud on tap. Screen readers get the bubble text.
 */
export function LumiSays({ text, mood = 'happy', speak }: { text: string; mood?: LumiMood; speak?: boolean }) {
  const { world } = useWorld();
  const { learner } = useSession();
  const c = world.colors;
  const auto = speak ?? speaksAutomatically(world.key);
  const size = world.key === 'little' ? 116 : world.key === 'rising' ? 76 : 52;
  const list = useMemo(() => words(text), [text]);
  const [speaking, setSpeaking] = useState(false);
  const [index, setIndex] = useState(-1);
  const timer = useRef<ReturnType<typeof setInterval> | null>(null);

  const stop = () => {
    if (timer.current) clearInterval(timer.current);
    setSpeaking(false);
    setIndex(-1);
  };

  const play = () => {
    void deviceReadAloud.speak(text, {
      language: learner?.home_language ?? 'en',
      onStart: () => {
        setSpeaking(true);
        const started = Date.now();
        timer.current = setInterval(() => setIndex(wordIndexAt(Date.now() - started, list.length)), 120);
      },
      onDone: stop,
    });
  };

  useEffect(() => {
    if (auto) play();
    return () => {
      deviceReadAloud.stop();
      stop();
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [text, auto]);

  return (
    <View style={[styles.row, world.key === 'little' && { alignItems: 'flex-end' }]}>
      <Lumi size={size} mood={speaking ? 'talking' : mood} />
      <View style={[styles.bubble, { backgroundColor: c.surface, borderRadius: world.radius.md, borderColor: c.border }]} accessible accessibilityLabel={text}>
        <Text style={[styles.text, { color: c.text, fontSize: 16 * world.typeScale }]}>
          {list.map((w, i) => (
            <Text key={i} style={i === index ? { backgroundColor: c.accentSoft } : undefined}>{w}{i < list.length - 1 ? ' ' : ''}</Text>
          ))}
        </Text>
        <Pressable onPress={speaking ? () => { deviceReadAloud.stop(); stop(); } : play} accessibilityRole="button" accessibilityLabel={speaking ? 'Stop reading' : 'Read aloud'} style={[styles.speaker, { minHeight: Math.min(world.touchTarget, 44) }]}>
          <Text style={[styles.speakerText, { color: c.accentText }]}>{speaking ? '■ Speaking…' : '🔊 Read aloud'}</Text>
        </Pressable>
      </View>
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  bubble: { flex: 1, padding: 14, borderWidth: 1 },
  text: { fontFamily: fontFamily.headingBold, lineHeight: 26 },
  speaker: { justifyContent: 'center', marginTop: 4 },
  speakerText: { fontFamily: fontFamily.bodyBold, fontSize: 13 },
});
