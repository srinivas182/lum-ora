import { sparkStyle } from '@lumora/core';
import { Image } from 'expo-image';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Lumi } from '@/components/lumi';
import { Notice } from '@/components/ui';
import { QuestionView } from '@/components/questions';
import type { Response } from '@lumora/core';
import { useT } from '@/i18n/use-t';
import { messageOf, request, type DiscoveryFinish, type DiscoveryPlay } from '@/lib/api';
import { useSession } from '@/session/session';
import { deviceReadAloud } from '@/speech/read-aloud';
import { fontFamily, useWorld } from '@/theme/world';

/**
 * Playing a discovery activity (Sprint 7C; play tasks in 8A), one question at a
 * time, the same as the website. Used by Explore and by the onboarding step.
 */
export function DiscoveryPlay({ uuid, onFinished, embedded = false }: { uuid: string; onFinished?: (done: DiscoveryFinish) => void; embedded?: boolean }) {
  const { world } = useWorld();
  const t = useT();
  const { learner, learnerToken, guardianToken, account } = useSession();
  const token = learnerToken ?? guardianToken;
  const locale = account?.locale ?? 'en';
  const c = world.colors;
  const little = world.key === 'little';
  const base = `/learners/${learner?.uuid}/discovery`;
  const [play, setPlay] = useState<DiscoveryPlay | null>(null);
  const [index, setIndex] = useState(0);
  const [feedback, setFeedback] = useState<boolean | null>(null);
  const [done, setDone] = useState<DiscoveryFinish | null>(null);
  const [error, setError] = useState<string>();
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (!learner || !uuid) return;
    request<{ data: DiscoveryPlay }>('POST', `${base}/${uuid}/attempts?lang=${locale}`, undefined, token).then((r) => {
      setPlay(r.data);
      const next = r.data.items.findIndex((i) => !r.data.answered.includes(i.id));
      setIndex(next === -1 ? r.data.items.length - 1 : next);
    }).catch((e) => setError(messageOf(e)));
    return () => deviceReadAloud.stop();
  }, [learner, uuid, base, token, locale]);

  const item = play?.items[index];
  useEffect(() => { if (item && little) void deviceReadAloud.speak(item.prompt, { language: locale }); }, [item, little, locale]);

  async function choose(option: number | null, response?: Response) {
    if (!play || !item || busy) return;
    setBusy(true);
    try {
      const r = await request<{ data: { correct: boolean | null } }>('POST', `${base}/attempts/${play.attempt}/responses?lang=${locale}`, option !== null ? { item: item.id, option } : { item: item.id, response }, token);
      if (r.data.correct !== null) {
        setFeedback(r.data.correct);
        if (little) void deviceReadAloud.speak(t(r.data.correct ? 'discovery.right' : 'discovery.tryagain'), { language: locale });
        await new Promise((res) => setTimeout(res, 1400));
        setFeedback(null);
      }
      if (index + 1 < play.items.length) setIndex(index + 1);
      else {
        const f = await request<{ data: DiscoveryFinish }>('POST', `${base}/attempts/${play.attempt}/finish?lang=${locale}`, undefined, token);
        setDone(f.data);
        onFinished?.(f.data);
        if (little) void deviceReadAloud.speak(f.data.areas[0]?.says ?? t('discovery.finish.none'), { language: locale });
      }
    } catch (e) {
      setError(messageOf(e));
    } finally {
      setBusy(false);
    }
  }

  if (done) {
    return (
      <View style={styles.center} accessibilityLiveRegion="polite">
          <Lumi size={120} mood="celebrating" />
          <Text style={[styles.h1, { color: c.text }]} accessibilityRole="header">{done.areas.length ? t('discovery.finish.title') : t('discovery.finish.none')}</Text>
          <View style={styles.lit}>
            {done.areas.map((a) => (
              <View key={a.key} style={[styles.litCard, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
                <View style={[styles.litIcon, { backgroundColor: `${a.colour}44`, shadowColor: a.colour, shadowOpacity: 0.8, shadowRadius: sparkStyle(a.glow).rays * 2 }]}><Text style={{ fontSize: 30 }}>{a.icon}</Text></View>
                <Text style={[styles.option, { color: c.text, textAlign: 'center' }]}>{a.name}</Text>
                {!little && <Text style={[styles.small, { color: c.textMuted, textAlign: 'center' }]}>{a.says}</Text>}
              </View>
            ))}
          </View>
          {!embedded && <>
          <Pressable accessibilityRole="button" onPress={() => router.replace('/explore')} style={[styles.primary, { backgroundColor: c.primary, minHeight: world.touchTarget }]}>
            <Text style={[styles.option, { color: c.onPrimary }]}>{t('discovery.finish.map')}</Text>
          </Pressable>
          <Pressable accessibilityRole="button" accessibilityLabel={t('door.home')} onPress={() => router.replace('/')} style={[styles.ghost, { borderColor: c.border, minHeight: world.touchTarget }]}>
            <Text style={[styles.option, { color: c.text }]}>🏠</Text>
          </Pressable>
          </>}
      </View>
    );
  }

  return (
    <View>
      {error && <Notice tone="error">{error}</Notice>}
      {play && item && (
        <View style={{ gap: 16 }}>
          <View style={styles.progressRow}>
            <View style={[styles.track, { backgroundColor: c.border }]} accessibilityRole="progressbar" accessibilityValue={{ min: 0, max: play.items.length, now: index + 1 }}>
              <View style={[styles.fill, { width: `${((index + 1) / play.items.length) * 100}%`, backgroundColor: c.primary }]} />
            </View>
            <Text style={[styles.small, { color: c.textMuted }]}>{t('discovery.step', { n: index + 1, total: play.items.length })}</Text>
          </View>
          {index === 0 && !little && <Text style={[styles.body, { color: c.textMuted }]}>{play.intro}</Text>}
          {item.image && <Image source={{ uri: item.image }} style={styles.itemImage} contentFit="cover" accessibilityIgnoresInvertColors />}
          <View style={styles.promptRow}>
            <Text style={[styles.prompt, { color: c.text, fontSize: (little ? 28 : 22) * world.typeScale }]} accessibilityRole="header">{item.prompt}</Text>
            <Pressable accessibilityRole="button" accessibilityLabel={t('discovery.listen')} onPress={() => void deviceReadAloud.speak(item.prompt, { language: locale })} style={[styles.listen, { borderColor: c.border }]}>
              <Text style={{ fontSize: 20 }}>🔊</Text>
            </Pressable>
          </View>
          {feedback !== null && <Text accessibilityLiveRegion="polite" style={[styles.feedback, { backgroundColor: c.accentSoft, color: c.text }]}>{t(feedback ? 'discovery.right' : 'discovery.tryagain')}</Text>}
          {item.question ? (
            <QuestionView key={item.id} question={item.question} disabled={busy || feedback !== null} onAnswer={(r) => void choose(null, r)} />
          ) : (
          <View style={little ? styles.gridLittle : styles.grid}>
            {item.options.map((o) => (
              <Pressable key={o.id} accessibilityRole="button" disabled={busy || feedback !== null} onPress={() => void choose(o.id)}
                style={[little ? styles.optionLittle : styles.optionRow, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg, minHeight: little ? 150 : world.touchTarget + 16, opacity: busy ? 0.6 : 1 }]}>
                {o.image ? <Image source={{ uri: o.image }} style={little ? styles.optionImageLittle : styles.optionImage} contentFit="cover" />
                  : o.icon && <Text style={{ fontSize: little ? 56 : 28 }}>{o.icon}</Text>}
                <Text style={[styles.option, { color: c.text, fontSize: little ? 20 : 17, textAlign: little ? 'center' : 'left', flexShrink: 1 }]}>{o.label}</Text>
              </Pressable>
            ))}
          </View>
          )}
        </View>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  center: { alignItems: 'center', gap: 16, paddingTop: 16 },
  h1: { fontFamily: fontFamily.heading, fontSize: 26, textAlign: 'center' },
  lit: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'center', gap: 12 },
  litCard: { width: 150, alignItems: 'center', gap: 6, padding: 14, borderWidth: 1 },
  litIcon: { width: 64, height: 64, borderRadius: 32, alignItems: 'center', justifyContent: 'center' },
  primary: { borderRadius: 999, paddingHorizontal: 28, justifyContent: 'center', alignSelf: 'stretch', alignItems: 'center' },
  ghost: { borderRadius: 999, borderWidth: 1, paddingHorizontal: 28, justifyContent: 'center', alignSelf: 'stretch', alignItems: 'center' },
  progressRow: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  track: { flex: 1, height: 10, borderRadius: 5 },
  fill: { height: 10, borderRadius: 5 },
  itemImage: { width: '100%', height: 200, borderRadius: 24 },
  promptRow: { flexDirection: 'row', alignItems: 'flex-start', gap: 10 },
  prompt: { flex: 1, fontFamily: fontFamily.heading },
  listen: { borderWidth: 1, borderRadius: 999, width: 48, height: 48, alignItems: 'center', justifyContent: 'center' },
  feedback: { fontFamily: fontFamily.bodyBold, fontSize: 16, borderRadius: 16, padding: 12 },
  grid: { gap: 10 },
  gridLittle: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
  optionRow: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, borderWidth: 1 },
  optionLittle: { flexBasis: '47%', flexGrow: 1, alignItems: 'center', justifyContent: 'center', gap: 8, padding: 12, borderWidth: 1 },
  optionImage: { width: 48, height: 48, borderRadius: 12 },
  optionImageLittle: { width: 96, height: 96, borderRadius: 20 },
  option: { fontFamily: fontFamily.heading },
  small: { fontFamily: fontFamily.bodyBold, fontSize: 13 },
  body: { fontFamily: fontFamily.body, fontSize: 15 },
});
