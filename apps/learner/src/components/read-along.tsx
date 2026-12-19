import { useEffect, useRef, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { loadSpeechRate, readContent, saveSpeechRate, sentences, SPEEDS, stopReading } from '@/speech/read-aloud';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';
import { tr } from '@/i18n/tr';

/**
 * Read-along (Sprint 4D), same behaviour as the website's ReadAlong: reads a
 * published explanation with the HQ-chosen voice, highlights the sentence
 * being read (device voice), and offers a speed choice outside Little Builders.
 */
export function ReadAlong({ item, paragraphs, language }: { item: string; paragraphs: string[]; language: string }) {
  const { world } = useWorld();
  const { learner, learnerToken, guardianToken } = useSession();
  const token = learnerToken ?? guardianToken;
  const c = world.colors;
  const little = world.key === 'little';
  const [reading, setReadingState] = useState(false);
  const readingRef = useRef(false);
  const setReading = (v: boolean) => { readingRef.current = v; setReadingState(v); };
  const [active, setActive] = useState<{ p: number; s: number } | null>(null);
  const [rate, setRate] = useState(1);
  const flat = paragraphs.map((p) => sentences(p));

  useEffect(() => {
    void loadSpeechRate().then(setRate);
    return () => stopReading();
  }, []);

  async function play() {
    if (!learner) return;
    if (reading) {
      stopReading();
      setReading(false);
      setActive(null);
      return;
    }
    setReading(true);
    let stopped = false;
    const off = () => { stopped = true; };
    for (let p = 0; p < paragraphs.length && !stopped; p++) {
      setActive({ p, s: -1 });
      await readContent({ learnerUuid: learner.uuid, token, item, part: `paragraph:${p}`, text: paragraphs[p]!, language, onSentence: (i) => setActive({ p, s: i }) });
      stopped = stopped || !readingRef.current;
    }
    off();
    setReading(false);
    setActive(null);
  }

  return (
    <View style={{ gap: 10 }}>
      <View style={styles.row}>
        <Pressable accessibilityRole="button" accessibilityLabel={reading ? tr('ui.stop-reading') : tr('ui.read-to-me')} onPress={() => void play()} style={[styles.pill, { borderColor: c.border, minHeight: Math.min(world.touchTarget, 48) }]}>
          <Text style={[styles.pillText, { color: c.text }]}>{reading ? '■ Stop' : '🔊 Read to me'}</Text>
        </Pressable>
        {!little && SPEEDS.map((s) => (
          <Pressable key={s} accessibilityRole="radio" accessibilityState={{ checked: rate === s }} accessibilityLabel={`Speed ${s}`} onPress={() => { setRate(s); void saveSpeechRate(s); }}
            style={[styles.speed, { borderColor: c.border, backgroundColor: rate === s ? c.primary : 'transparent' }]}>
            <Text style={[styles.speedText, { color: rate === s ? c.onPrimary : c.textMuted }]}>{s}×</Text>
          </Pressable>
        ))}
      </View>
      {flat.map((ss, pi) => (
        <Text key={pi} style={[styles.body, { color: c.text, fontSize: (little ? 20 : 17) * world.typeScale }]}>
          {ss.map((sentence, si) => (
            <Text key={si} style={active?.p === pi && (active.s === -1 || active.s === si) ? { backgroundColor: c.accentSoft } : undefined}>{sentence}{si < ss.length - 1 ? ' ' : ''}</Text>
          ))}
        </Text>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  row: { flexDirection: 'row', flexWrap: 'wrap', alignItems: 'center', gap: 8 },
  pill: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 16, justifyContent: 'center' },
  pillText: { fontFamily: fontFamily.headingBold, fontSize: 15 },
  speed: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 8 },
  speedText: { fontFamily: fontFamily.bodyBold, fontSize: 13 },
  body: { fontFamily: fontFamily.body, lineHeight: 28 },
});
