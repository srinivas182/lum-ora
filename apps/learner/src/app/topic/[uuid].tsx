import { router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { SvgXml } from 'react-native-svg';
import { LumSheet } from '@/components/lum-sheet';
import { ReadAlong } from '@/components/read-along';
import { LumiSays } from '@/components/lumi';
import { Notice, WorldScreen } from '@/components/ui';
import { messageOf, request, type ContentReportReason, type TopicLesson } from '@/lib/api';
import { deviceReadAloud } from '@/speech/read-aloud';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';
import { tr } from '@/i18n/tr';

const REASONS = (): { key: ContentReportReason; label: string }[] => [
  { key: 'wrong_answer', label: tr('ui.something-is-wrong') },
  { key: 'confusing', label: tr('ui.its-confusing') },
  { key: 'typo', label: 'A spelling mistake' },
  { key: 'inappropriate', label: tr('ui.its-not-ok-for-children') },
  { key: 'other', label: tr('ui.something-else') },
];

/**
 * A topic's lesson (S3-10, no videos), the same as the website: a short
 * explanation with read-aloud, worked examples step by step, and "Report a
 * problem" on every piece. Practice with the coach arrives in Sprint 4.
 */
export default function TopicScreen() {
  const [lum, setLum] = useState(false);
  const { uuid } = useLocalSearchParams<{ uuid: string }>();
  const { learner, learnerToken, guardianToken } = useSession();
  const { world } = useWorld();
  const token = learnerToken ?? guardianToken;
  const [lesson, setLesson] = useState<TopicLesson | null>(null);
  const [error, setError] = useState<string>();
  const [notice, setNotice] = useState<string>();
  const c = world.colors;
  const little = world.key === 'little';
  const url = learner && uuid ? `/learners/${learner.uuid}/topics/${uuid}/lesson` : '';

  const load = useCallback(() => {
    if (!url) return;
    request<{ data: TopicLesson }>('GET', url, undefined, token).then((r) => setLesson(r.data)).catch((e) => setError(messageOf(e)));
  }, [url, token]);
  useEffect(() => { load(); return () => deviceReadAloud.stop(); }, [load]);

  async function report(item: string, reason: ContentReportReason) {
    try {
      const r = await request<{ data: { message: string } }>('POST', `/learners/${learner!.uuid}/content/${item}/report`, { reason }, token);
      setNotice(r.data.message);
      load();
    } catch (e) {
      setError(messageOf(e));
    }
  }

  const card = [styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }];

  return (
    <WorldScreen>
      <Pressable accessibilityRole="button" onPress={() => router.back()} style={styles.back}><Text style={[styles.backText, { color: c.text }]}>← My plan</Text></Pressable>
      {error && <Notice tone="error">{error}</Notice>}
      {notice && <Notice tone="success">{notice}</Notice>}
      {!lesson ? <Text style={{ color: c.textMuted }}>{tr('ui.loading')}</Text> : (
        <View style={{ gap: 16 }}>
          <Text accessibilityRole="header" style={[styles.title, { color: c.text, fontSize: (little ? 32 : 26) * world.typeScale }]}>{lesson.topic.title}</Text>
          {lesson.coming_soon ? <LumiSays text={tr('ui.this-lesson-is-being-written-check')} mood="thinking" /> : (
            <>
              {lesson.explanation && (
                <View style={card}>
                  <Text style={[styles.h2, { color: c.text }]}>{lesson.explanation.body.title}</Text>
                  {lesson.explanation.body.diagram_svg && (
                    <View style={styles.diagram} accessibilityElementsHidden importantForAccessibility="no-hide-descendants"><SvgXml xml={lesson.explanation.body.diagram_svg} width="100%" height="100%" /></View>
                  )}
                  <ReadAlong item={lesson.explanation.uuid} paragraphs={lesson.explanation.body.paragraphs} language={lesson.language} />
                  {(lesson.explanation.body.key_terms ?? []).map((k) => (
                    <View key={k.term} style={[styles.term, { backgroundColor: c.accentSoft, borderRadius: world.radius.sm }]}>
                      <Text style={[styles.termTitle, { color: c.text }]}>{k.term}</Text>
                      <Text style={[styles.body, { color: c.text }]}>{k.meaning}</Text>
                    </View>
                  ))}
                  <Report onReport={(r) => void report(lesson.explanation!.uuid, r)} />
                </View>
              )}
              {lesson.worked_examples.map((ex, i) => <Example key={ex.uuid} index={i + 1} example={ex} language={lesson.language} onReport={(r) => void report(ex.uuid, r)} />)}
              <Pressable accessibilityRole="button" onPress={() => router.push(`/coach/${uuid}`)} style={[styles.start, { backgroundColor: c.primary, borderRadius: world.radius.lg, minHeight: world.touchTarget }]}>
                <Text style={[styles.startText, { color: c.onPrimary }]}>{little ? tr('ui.lets-go') : tr('ui.start-practising')}</Text>
              </Pressable>
              {!little && (
                <Pressable accessibilityRole="button" onPress={() => router.push(`/test/${uuid}`)} style={[styles.start, { borderWidth: 1, borderColor: c.border, borderRadius: world.radius.lg, minHeight: world.touchTarget }]}>
                  <Text style={[styles.startText, { color: c.text }]}>{tr('ui.check-what-i-know')}</Text>
                </Pressable>
              )}
              <Pressable accessibilityRole="button" onPress={() => setLum(true)} style={[styles.start, { borderWidth: 1, borderColor: c.border, borderRadius: world.radius.lg, minHeight: world.touchTarget }]}>
                <Text style={[styles.startText, { color: c.text }]}>✦ Ask Lumi</Text>
              </Pressable>
              <LumSheet visible={lum} onClose={() => setLum(false)} title={lesson.topic.title} context={{ type: 'topic', topic: uuid }}
                lesson={lesson.explanation ? { title: lesson.topic.title, text: lesson.explanation.body.paragraphs.join(' '), topic: uuid } : null} />
            </>
          )}
        </View>
      )}
    </WorldScreen>
  );
}

function Example({ index, example, language, onReport }: { index: number; example: TopicLesson['worked_examples'][number]; language: string; onReport: (r: ContentReportReason) => void }) {
  const { world } = useWorld();
  const c = world.colors;
  const [shown, setShown] = useState(1);
  const steps = example.body.steps;
  return (
    <View style={[styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
      <Text style={[styles.label, { color: c.textMuted }]}>EXAMPLE {index}</Text>
      <Text style={[styles.h3, { color: c.text }]}>{example.body.problem}</Text>
      {steps.slice(0, shown).map((s, i) => <Text key={i} style={[styles.body, { color: c.text }]}>{i + 1}. {s.text}</Text>)}
      {shown < steps.length ? (
        <Pressable accessibilityRole="button" onPress={() => { setShown(shown + 1); void deviceReadAloud.speak(steps[shown]!.read_aloud ?? steps[shown]!.text, { language }); }} style={[styles.pill, { borderColor: c.border }]}>
          <Text style={[styles.pillText, { color: c.text }]}>{tr('ui.next-step')}</Text>
        </Pressable>
      ) : <Text style={[styles.h3, { color: c.text }]}>Answer: {example.body.answer}</Text>}
      <Report onReport={onReport} />
    </View>
  );
}

function Report({ onReport }: { onReport: (r: ContentReportReason) => void }) {
  const { world } = useWorld();
  const c = world.colors;
  const [open, setOpen] = useState(false);
  if (!open) {
    return <Pressable accessibilityRole="button" onPress={() => setOpen(true)} style={{ minHeight: 40, justifyContent: 'center' }}><Text style={[styles.link, { color: c.textMuted }]}>{tr('ui.report-a-problem')}</Text></Pressable>;
  }
  return (
    <View style={styles.reasons} accessibilityLabel={tr('ui.whats-the-problem')}>
      {REASONS().map((r) => (
        <Pressable key={r.key} accessibilityRole="button" onPress={() => { setOpen(false); onReport(r.key); }} style={[styles.pill, { borderColor: c.border }]}>
          <Text style={[styles.pillText, { color: c.text }]}>{r.label}</Text>
        </Pressable>
      ))}
      <Pressable accessibilityRole="button" onPress={() => setOpen(false)} style={styles.pill}><Text style={[styles.link, { color: c.textMuted }]}>{tr('common.cancel')}</Text></Pressable>
    </View>
  );
}

const styles = StyleSheet.create({
  back: { minHeight: 44, justifyContent: 'center' },
  backText: { fontFamily: fontFamily.bodyBold, fontSize: 16, textDecorationLine: 'underline' },
  title: { fontFamily: fontFamily.heading, letterSpacing: -0.4 },
  card: { borderWidth: 1, padding: 18, gap: 10 },
  h2: { fontFamily: fontFamily.heading, fontSize: 22 },
  h3: { fontFamily: fontFamily.headingBold, fontSize: 18 },
  body: { fontFamily: fontFamily.body, fontSize: 17, lineHeight: 25 },
  label: { fontFamily: fontFamily.bodyBold, fontSize: 12, letterSpacing: 1 },
  term: { padding: 10, gap: 2 },
  termTitle: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  diagram: { width: '100%', height: 200 },
  pill: { alignSelf: 'flex-start', borderWidth: 1, borderRadius: 999, paddingHorizontal: 14, paddingVertical: 8 },
  pillText: { fontFamily: fontFamily.bodyBold, fontSize: 14 },
  link: { fontFamily: fontFamily.bodyBold, fontSize: 14, textDecorationLine: 'underline' },
  reasons: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  start: { alignItems: 'center', justifyContent: 'center', paddingHorizontal: 24 },
  startText: { fontFamily: fontFamily.heading, fontSize: 18 },
});
