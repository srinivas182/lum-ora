import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import { MASTERY_LABEL, request, type LearnerHomeView } from '@/lib/api';
import { deviceReadAloud } from '@/speech/read-aloud';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';
import { GAMES, GAME_ICON } from '@lumora/core';
import { tr } from '@/i18n/tr';

const coach = (topic: string, focus?: string) => router.push(focus ? `/coach/${topic}?focus=${encodeURIComponent(focus)}` : `/coach/${topic}`);
const ICONS = ['🔢', '🔤', '🌱', '🎨', '🧩', '⭐'];

/** Loads the Learn home (Sprint 5A); the same call and blocks as the website. */
export function useLearnerHome(): LearnerHomeView | null {
  const { learner, learnerToken, guardianToken } = useSession();
  const [home, setHome] = useState<LearnerHomeView | null>(null);
  useEffect(() => {
    if (!learner) return;
    request<{ data: LearnerHomeView }>('GET', `/learners/${learner.uuid}/home`, undefined, learnerToken ?? guardianToken).then((r) => setHome(r.data)).catch(() => setHome(null));
  }, [learner, learnerToken, guardianToken]);
  return home;
}

/** Today, continue, review, weak skills and the term path, per world. */
export function LearnBlocks({ home }: { home: LearnerHomeView }) {
  const { world } = useWorld();
  const { learner } = useSession();
  const c = world.colors;
  const [query, setQuery] = useState('');
  const card = { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg };
  if (!home.available) return null;

  const open = (t: { topic: string; ready: boolean }) => (t.ready ? coach(t.topic) : router.push(`/topic/${t.topic}`));

  if (world.key === 'little') {
    return (
      <>
      {/* Sprint 11A: early learning games, the same as the website. */}
      <View style={styles.gameRow} accessibilityLabel={tr('games.title')}>
        {GAMES.map((g) => (
          <Pressable key={g} accessibilityRole="button" accessibilityLabel={tr(`games.${g}`)}
            onPress={() => { void deviceReadAloud.speak(tr(`games.${g}`), { language: learner?.home_language ?? 'en' }); router.push(`/play/${g}`); }}
            style={[styles.gameTile, card]}>
            <Text style={{ fontSize: 40 }}>{GAME_ICON[g]}</Text>
          </Pressable>
        ))}
      </View>
      <View style={styles.bigGrid} accessibilityLabel={tr('ui.today')}>
        {home.today.map((t, i) => (
          <Pressable key={t.topic} accessibilityRole="button" accessibilityLabel={t.title}
            onPress={() => { void deviceReadAloud.speak(t.title, { language: learner?.home_language ?? 'en' }); open(t); }}
            style={[styles.big, card, { backgroundColor: i === 0 ? c.accentSoft : c.surface, minHeight: 150 }]}>
            <Text style={{ fontSize: 54 }}>{ICONS[i % ICONS.length]}</Text>
            <Text style={[styles.bigTitle, { color: c.text }]}>{t.title}</Text>
            {t.mastery === 'mastered' && <Text style={[styles.small, { color: c.text }]}>★ {MASTERY_LABEL.mastered}</Text>}
          </Pressable>
        ))}
      </View>
      </>
    );
  }

  const cont = home.continue;
  const resume = cont && (
    <Pressable accessibilityRole="button" onPress={() => (cont.kind === 'coach' ? coach(cont.topic) : router.push(`/test/${cont.topic}`))}
      style={[styles.resume, card, { borderColor: c.primary }]}>
      <View style={{ flex: 1 }}>
        <Text style={[styles.small, { color: c.textMuted }]}>{cont.kind === 'coach' ? tr('ui.continue-coaching') : tr('ui.finish-your-test')}</Text>
        <Text style={[styles.h3, { color: c.text }]}>{cont.title}</Text>
      </View>
      <Text style={[styles.pill, { backgroundColor: c.primary, color: c.onPrimary }]}>Continue{cont.length ? ` · ${Math.min(cont.answered ?? 0, cont.length)}/${cont.length}` : ''}</Text>
    </Pressable>
  );

  const today = (
    <View style={[styles.block, card]} accessibilityLabel={tr('ui.today')}>
      <Text style={[styles.h2, { color: c.text }]}>{tr('ui.today')}</Text>
      {home.today.length === 0 && <Text style={[styles.body, { color: c.textMuted }]}>{tr('ui.all-done-for-this-terms-plan')}</Text>}
      {home.today.map((t) => (
        <Pressable key={t.topic} accessibilityRole="button" onPress={() => open(t)} style={[styles.row, { borderColor: c.border, minHeight: world.touchTarget }]}>
          <View style={{ flex: 1 }}>
            <Text style={[styles.small, { color: c.textMuted }]}>{t.kind === 'catch_up' && t.ready_for ? `Getting ready for ${t.ready_for}` : t.subject}</Text>
            <Text style={[styles.h3, { color: c.text }]}>{t.title}</Text>
          </View>
          <Text style={[styles.small, { color: c.textMuted }]}>{t.ready ? (t.mastery === 'not_started' ? 'Start' : MASTERY_LABEL[t.mastery]) : tr('ui.coming-soon')}</Text>
        </Pressable>
      ))}
    </View>
  );

  const extras = (
    <>
      {home.review.length > 0 && (
        <View style={[styles.block, card]}>
          <Text style={[styles.h2, { color: c.text }]}>{tr('ui.time-for-a-quick-review')}</Text>
          <View style={styles.chips}>{home.review.map((t) => <Pressable key={t.topic} accessibilityRole="button" onPress={() => coach(t.topic)} style={[styles.chip, { borderColor: c.border }]}><Text style={[styles.chipText, { color: c.text }]}>↻ {t.title}</Text></Pressable>)}</View>
        </View>
      )}
      {home.weak.length > 0 && (
        <View style={[styles.block, card]}>
          <Text style={[styles.h2, { color: c.text }]}>{tr('ui.lets-strengthen')}</Text>
          {home.weak.map((t) => (
            <Pressable key={t.topic} accessibilityRole="button" onPress={() => coach(t.topic, t.skill)} style={[styles.weak, { backgroundColor: c.accentSoft, borderRadius: world.radius.md }]}>
              <Text style={[styles.chipText, { color: c.text }]}>{t.title} · <Text style={styles.body}>practise {t.skill}</Text></Text>
            </Pressable>
          ))}
        </View>
      )}
    </>
  );

  if (world.key === 'rising') {
    return (
      <>
        {resume}
        {today}
        {home.trail.length > 0 && (
          <View style={[styles.block, card]}>
            <Text style={[styles.h2, { color: c.text }]}>{tr('ui.term-trail', { term: home.term ?? '' })}</Text>
            <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 12, paddingVertical: 8 }}>
              {home.trail.map((t) => {
                const now = home.today.some((d) => d.topic === t.topic);
                return (
                  <Pressable key={t.topic} accessibilityRole="button" accessibilityLabel={`${t.title}${t.done ? ', done' : ''}`} onPress={() => router.push(`/topic/${t.topic}`)} style={styles.stop}>
                    <View style={[styles.dot, { borderColor: c.accent, backgroundColor: t.done ? c.accent : now ? c.accentSoft : c.surface }]}>
                      <Text style={[styles.chipText, { color: t.done ? '#FFFFFF' : c.text }]}>{t.done ? '✓' : t.mastery === 'mastered' ? '★' : ''}</Text>
                    </View>
                    <Text style={[styles.small, { color: c.text, textAlign: 'center' }]} numberOfLines={2}>{t.title}</Text>
                  </Pressable>
                );
              })}
            </ScrollView>
          </View>
        )}
        {extras}
      </>
    );
  }

  const found = query.trim().length > 1 ? home.trail.filter((t) => t.title.toLowerCase().includes(query.trim().toLowerCase())).slice(0, 6) : [];
  return (
    <>
      <TextInput value={query} onChangeText={setQuery} placeholder={tr('ui.search-my-topics')} accessibilityLabel={tr('ui.search-my-topics')} placeholderTextColor={c.textMuted}
        style={[styles.search, { borderColor: c.border, backgroundColor: c.surface, color: c.text }]} />
      {found.map((t) => (
        <Pressable key={t.topic} accessibilityRole="button" onPress={() => router.push(`/topic/${t.topic}`)} style={[styles.row, { borderColor: c.border }]}>
          <Text style={[styles.body, { color: c.text }]}>{t.title} <Text style={{ color: c.textMuted }}>· {t.subject}</Text></Text>
        </Pressable>
      ))}
      {resume}
      {today}
      <View style={[styles.block, card]}>
        <Text style={[styles.h2, { color: c.text }]}>{tr('ui.term-by-subject', { term: home.term ?? '' })}</Text>
        {home.week.map((s, i) => (
          <View key={i} style={{ gap: 4 }}>
            <View style={styles.between}><Text style={[styles.chipText, { color: c.text }]}>{s.subject}</Text><Text style={[styles.small, { color: c.textMuted }]}>{s.done} of {s.total}</Text></View>
            <View style={[styles.bar, { backgroundColor: c.accentSoft }]}><View style={[styles.fill, { width: `${s.total ? (s.done / s.total) * 100 : 0}%`, backgroundColor: c.primary }]} /></View>
            {s.next && <Text style={[styles.small, { color: c.textMuted }]}>Next: {s.next}</Text>}
          </View>
        ))}
      </View>
      {extras}
    </>
  );
}

const styles = StyleSheet.create({
  gameRow: { flexDirection: 'row', gap: 10, marginBottom: 12 },
  gameTile: { flex: 1, minHeight: 84, borderWidth: 2, alignItems: 'center', justifyContent: 'center' },
  bigGrid: { flexDirection: 'row', flexWrap: 'wrap', gap: 12 },
  big: { flexGrow: 1, flexBasis: '45%', alignItems: 'center', justifyContent: 'center', gap: 6, padding: 16, borderWidth: 2 },
  bigTitle: { fontFamily: fontFamily.heading, fontSize: 22, textAlign: 'center' },
  block: { padding: 16, borderWidth: 1, gap: 8 },
  resume: { flexDirection: 'row', alignItems: 'center', gap: 10, padding: 14, borderWidth: 2 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 10, borderWidth: 1, borderRadius: 16, paddingHorizontal: 14, paddingVertical: 10 },
  h2: { fontFamily: fontFamily.heading, fontSize: 19 },
  h3: { fontFamily: fontFamily.headingBold, fontSize: 17 },
  body: { fontFamily: fontFamily.body, fontSize: 15 },
  small: { fontFamily: fontFamily.bodyBold, fontSize: 12 },
  pill: { fontFamily: fontFamily.headingBold, fontSize: 14, paddingHorizontal: 14, paddingVertical: 8, borderRadius: 999, overflow: 'hidden' },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  chip: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 8 },
  chipText: { fontFamily: fontFamily.headingBold, fontSize: 14 },
  weak: { paddingHorizontal: 14, paddingVertical: 12 },
  stop: { width: 92, alignItems: 'center', gap: 4 },
  dot: { width: 48, height: 48, borderRadius: 24, borderWidth: 4, alignItems: 'center', justifyContent: 'center' },
  search: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 18, minHeight: 48, fontFamily: fontFamily.body, fontSize: 15 },
  between: { flexDirection: 'row', justifyContent: 'space-between' },
  bar: { height: 8, borderRadius: 4, overflow: 'hidden' },
  fill: { height: '100%', borderRadius: 4 },
});
