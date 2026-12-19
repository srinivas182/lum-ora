import type { Response } from '@lumora/core';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Lumi } from '@/components/lumi';
import { QuestionView } from '@/components/questions';
import { Notice, WorldScreen } from '@/components/ui';
import { messageOf, request, type AssessmentOptions, type AssessmentQuestion, type AssessmentResult, type AssessmentView } from '@/lib/api';
import { deviceReadAloud } from '@/speech/read-aloud';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';
import { tr } from '@/i18n/tr';

/**
 * A topic check or test in the app (Sprint 4C), the same as the website: no
 * feedback or hints until the end, then the result per skill, every
 * solution and what to practise next. Needs a connection (marked on the server).
 */
export default function TestScreen() {
  const { uuid } = useLocalSearchParams<{ uuid: string }>();
  const { learner, learnerToken, guardianToken } = useSession();
  const { world } = useWorld();
  const token = learnerToken ?? guardianToken;
  const c = world.colors;
  const base = learner ? `/learners/${learner.uuid}` : '';
  const [options, setOptions] = useState<AssessmentOptions | null>(null);
  const [attempt, setAttempt] = useState<AssessmentView | null>(null);
  const [question, setQuestion] = useState<AssessmentQuestion | null>(null);
  const [result, setResult] = useState<AssessmentResult | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  const shownAt = useRef(Date.now());

  useEffect(() => {
    if (!base || !uuid) return;
    request<{ data: AssessmentOptions }>('GET', `${base}/topics/${uuid}/assessment`, undefined, token).then((r) => setOptions(r.data)).catch((e) => setError(messageOf(e)));
  }, [base, uuid, token]);

  useEffect(() => {
    shownAt.current = Date.now();
    if (question && world.key === 'little') void deviceReadAloud.speak(question.read_aloud, { language: learner?.home_language ?? 'en' });
  }, [question, world.key, learner?.home_language]);

  async function start() {
    setBusy(true);
    setError(undefined);
    try {
      const { data } = await request<{ data: AssessmentView }>('POST', `${base}/topics/${uuid}/assessments`, { kind: options?.kind }, token);
      setAttempt(data);
      setQuestion(data.question);
      if (data.done) setResult(data.result);
    } catch (e) {
      setError(messageOf(e));
    } finally {
      setBusy(false);
    }
  }

  async function answer(response: Response) {
    if (!attempt || !question || busy) return;
    setBusy(true);
    try {
      const { data } = await request<{ data: { question: AssessmentQuestion | null } }>('POST', `${base}/assessments/${attempt.uuid}/responses`, { item: question.uuid, response, ms: Date.now() - shownAt.current }, token);
      if (data.question) setQuestion(data.question);
      else {
        const done = await request<{ data: AssessmentResult }>('POST', `${base}/assessments/${attempt.uuid}/finish`, {}, token);
        setResult(done.data);
        setQuestion(null);
      }
    } catch (e) {
      setError(messageOf(e));
    } finally {
      setBusy(false);
    }
  }

  const name = options?.kind === 'test' ? tr('ui.topic-test') : tr('ui.topic-check');
  const card = [styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }];
  const primary = [styles.primary, { backgroundColor: c.primary, borderRadius: world.radius.lg, minHeight: world.touchTarget }];

  return (
    <WorldScreen>
      <Pressable accessibilityRole="button" onPress={() => router.back()} style={styles.back}><Text style={[styles.link, { color: c.text }]}>← {tr('ui.back-to-the-topic')}</Text></Pressable>
      {error && <Notice tone="error">{error}</Notice>}

      {!attempt && options && (
        <View style={card}>
          <View style={styles.row}><Lumi size={56} mood="thinking" /><Text style={[styles.h1, { color: c.text }]}>{name}</Text></View>
          <Text style={[styles.body, { color: c.text }]}>{options.questions} questions · about {options.minutes} minutes{options.calculator ? ' · calculator allowed' : ''}.</Text>
          <Text style={[styles.body, { color: c.text }]}>Take your time. You’ll see how you did and the answers at the end. Hints and Lum AI are off during the {options.kind}.</Text>
          {options.last && <Text style={[styles.bold, { color: c.textMuted }]}>Last time: {Math.round(options.last.score)}%</Text>}
          <Pressable accessibilityRole="button" disabled={busy} onPress={() => void start()} style={primary}><Text style={[styles.primaryText, { color: c.onPrimary }]}>{options.in_progress ? tr('ui.carry-on') : 'Start'}</Text></Pressable>
        </View>
      )}

      {attempt && question && !result && (
        <View style={card}>
          <Text accessibilityLiveRegion="polite" style={[styles.bold, { color: c.textMuted }]}>{name} · Question {question.progress.answered + 1} of {question.progress.total}</Text>
          <Text style={[styles.stem, { color: c.text, fontSize: 22 * world.typeScale }]}>{question.stem}</Text>
          <QuestionView key={question.uuid} question={question} disabled={busy} onAnswer={(r) => void answer(r)} />
          <Pressable accessibilityRole="button" onPress={() => void answer({ value: '' })} style={styles.back}><Text style={[styles.link, { color: c.textMuted }]}>{tr('ui.skip-this-one')}</Text></Pressable>
        </View>
      )}

      {result && (
        <View style={{ gap: 12 }}>
          <View style={card}>
            <View style={styles.row}><Lumi size={64} mood={result.passed ? 'celebrating' : 'happy'} /><View style={{ flex: 1 }}><Text style={[styles.h1, { color: c.text }]}>{result.right} of {result.total} right</Text><Text style={[styles.bold, { color: c.textMuted }]}>{result.passed ? tr('ui.brilliant-work') : tr('ui.good-effort-lets-practise-the-tricky')}</Text></View></View>
            {result.skills.map((s) => (
              <View key={s.skill} style={{ gap: 4 }}>
                <View style={styles.between}><Text style={[styles.bold, { color: c.text }]}>{s.skill}</Text><Text style={[styles.bold, { color: c.text }]}>{s.percent}%</Text></View>
                <View style={[styles.track, { backgroundColor: c.border }]}><View style={[styles.fill, { width: `${s.percent}%`, backgroundColor: s.percent >= 70 ? c.primary : c.accent }]} /></View>
              </View>
            ))}
            {result.next.map((n) => (
              <Pressable key={n.skill} accessibilityRole="button" onPress={() => router.replace(`/coach/${n.topic}`)} style={primary}><Text style={[styles.primaryText, { color: c.onPrimary, fontSize: 15 }]}>{n.label}</Text></Pressable>
            ))}
          </View>
          <Text style={[styles.h2, { color: c.text }]}>{tr('ui.the-answers')}</Text>
          {result.review.map((r, i) => (
            <View key={i} style={card}>
              <Text style={[styles.bold, { color: c.text }]}>{r.correct ? '✓' : r.partial > 0 ? '◐' : '○'} {i + 1}. {r.stem}</Text>
              {!r.correct && r.tip && <Text style={[styles.bold, { color: c.accentText }]}>{r.tip}</Text>}
              {r.solution.map((s, j) => <Text key={j} style={[styles.body, { color: c.text }]}>{j + 1}. {s}</Text>)}
            </View>
          ))}
        </View>
      )}
    </WorldScreen>
  );
}

const styles = StyleSheet.create({
  back: { minHeight: 44, justifyContent: 'center' },
  link: { fontFamily: fontFamily.bodyBold, fontSize: 15, textDecorationLine: 'underline' },
  card: { borderWidth: 1, padding: 18, gap: 12, marginTop: 8 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12 },
  between: { flexDirection: 'row', justifyContent: 'space-between' },
  h1: { fontFamily: fontFamily.heading, fontSize: 24 },
  h2: { fontFamily: fontFamily.heading, fontSize: 20, marginTop: 8 },
  stem: { fontFamily: fontFamily.heading },
  body: { fontFamily: fontFamily.body, fontSize: 16, lineHeight: 23 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  track: { height: 10, borderRadius: 5 },
  fill: { height: 10, borderRadius: 5 },
  primary: { alignItems: 'center', justifyContent: 'center', paddingHorizontal: 20 },
  primaryText: { fontFamily: fontFamily.heading, fontSize: 18 },
});
