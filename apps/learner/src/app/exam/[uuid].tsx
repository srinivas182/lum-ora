import type { Response } from '@lumora/core';
import { router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Alert, Pressable, StyleSheet, Text, View } from 'react-native';
import { QuestionView } from '@/components/questions';
import { Button, WorldScreen } from '@/components/ui';
import { useT } from '@/i18n/use-t';
import { messageOf, request, type ExamResult, type ExamView } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

const clock = (s: number) => `${Math.floor(s / 3600) > 0 ? `${Math.floor(s / 3600)}:` : ''}${String(Math.floor((s % 3600) / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;

/** Sprint 18B: one exam sitting in the app (timer, one pause, hand in, marks and memo), the same as the website. */
export default function ExamScreen() {
  const t = useT();
  const { uuid } = useLocalSearchParams<{ uuid: string }>();
  const { world } = useWorld();
  const c = world.colors;
  const { learner, learnerToken, guardianToken } = useSession();
  const token = learnerToken ?? guardianToken;
  const base = learner ? `/learners/${learner.uuid}/exams/${uuid}` : null;
  const [exam, setExam] = useState<ExamView | null>(null);
  const [left, setLeft] = useState(0);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const shownAt = useRef(Date.now());
  const take = useCallback((v: ExamView) => { setExam(v); setLeft(v.seconds_left); shownAt.current = Date.now(); }, []);
  const refresh = useCallback(() => { if (base) request<{ data: ExamView }>('GET', base, undefined, token).then((r) => take(r.data)).catch((e) => setError(messageOf(e))); }, [base, token, take]);
  useEffect(refresh, [refresh]);
  useEffect(() => {
    if (exam?.status !== 'in_progress') return;
    const tick = setInterval(() => setLeft((s) => { if (s <= 1) { refresh(); return 0; } return s - 1; }), 1000);
    return () => clearInterval(tick);
  }, [exam?.status, refresh]);

  const call = (path: string, body?: Record<string, unknown>) => {
    if (!base) return;
    setBusy(true);
    setError(null);
    request<{ data: ExamView }>('POST', `${base}${path}`, body ?? {}, token).then((r) => take(r.data)).catch((e) => setError(messageOf(e))).finally(() => setBusy(false));
  };
  const answer = (response: Response) => { if (exam?.question) call('/responses', { item: exam.question.uuid, response, ms: Date.now() - shownAt.current }); };

  return (
    <WorldScreen>
      <Pressable accessibilityRole="link" onPress={() => (router.canGoBack() ? router.back() : router.replace('/exams'))} style={{ minHeight: 40, justifyContent: 'center' }}>
        <Text style={[styles.bold, { color: c.accentText }]}>← {t('exam.back')}</Text>
      </Pressable>
      {error && <Text accessibilityRole="alert" style={[styles.bold, { color: c.accentText }]}>{error}</Text>}
      {exam && exam.status !== 'done' && (
        <View style={[styles.bar, { backgroundColor: c.surface, borderColor: c.border }]}>
          <Text style={[styles.bold, { color: c.text, flex: 1 }]}>{exam.title}</Text>
          <Text accessibilityLiveRegion={left < 60 ? 'assertive' : 'none'} style={[styles.timer, { backgroundColor: left < 300 ? '#FEE4E2' : c.accentSoft, color: left < 300 ? '#912018' : c.text }]}>⏱ {clock(left)}</Text>
        </View>
      )}
      {exam?.status === 'paused' && (
        <View style={{ gap: 8 }}>
          <Text style={[styles.bold, { color: c.text }]}>{t('exam.paused')}</Text>
          <Button label={t('exam.resume')} disabled={busy} onPress={() => call('/resume')} />
        </View>
      )}
      {exam?.status === 'in_progress' && exam.question && (
        <View style={[styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
          <Text style={[styles.small, { color: c.textMuted }]}>{exam.question.section} · {t('exam.question', { n: exam.question.progress.answered + 1, total: exam.question.progress.total })} · ({t('exam.marks', { n: exam.question.marks })})</Text>
          <Text style={[styles.stem, { color: c.text }]}>{exam.question.stem}</Text>
          <QuestionView key={exam.question.uuid} question={exam.question} disabled={busy} onAnswer={answer} />
          <Pressable accessibilityRole="button" onPress={() => answer({ value: '' })}><Text style={[styles.link, { color: c.textMuted }]}>{t('exam.skip')}</Text></Pressable>
        </View>
      )}
      {exam && exam.status === 'in_progress' && (
        <View style={styles.wrap}>
          {exam.can_pause && <Button label={t('exam.pause')} variant="ghost" disabled={busy} onPress={() => call('/pause')} />}
          <Button label={t('exam.handIn')} variant="dark" disabled={busy} onPress={() => Alert.alert(t('exam.handIn'), t('exam.handInSure'), [{ text: t('exam.resume'), style: 'cancel' }, { text: t('exam.handIn'), onPress: () => call('/finish') }])} />
        </View>
      )}
      {exam?.status === 'done' && exam.result && <Result result={exam.result} />}
    </WorldScreen>
  );
}

function Result({ result }: { result: ExamResult }) {
  const t = useT();
  const { world } = useWorld();
  const c = world.colors;
  const bar = (p: number) => <View style={[styles.track, { backgroundColor: c.border }]}><View style={[styles.fill, { width: `${p}%`, backgroundColor: p >= 50 ? c.primary : c.accent }]} /></View>;
  const card = [styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }];
  return (
    <View style={{ gap: 12 }}>
      <View style={card}>
        <Text style={[styles.h1, { color: c.text }]}>{t('exam.resultTitle', { marks: result.marks, total: result.total })}</Text>
        <Text style={[styles.bold, { color: c.text }]}>{t('exam.percentLevel', { p: result.percent, level: result.level })}</Text>
        {result.out_of_time && <Text style={[styles.small, { color: c.accentText }]}>{t('exam.outOfTime')}</Text>}
      </View>
      <View style={card}>
        <Text style={[styles.h2, { color: c.text }]}>{t('exam.bySection')}</Text>
        {result.sections.map((s) => <View key={s.section} style={{ gap: 3 }}><Text style={[styles.small, { color: c.text }]}>{s.section} · {s.got}/{s.marks}</Text>{bar(s.percent)}</View>)}
      </View>
      <View style={card}>
        <Text style={[styles.h2, { color: c.text }]}>{t('exam.byTopic')}</Text>
        {result.topics.map((s) => (
          <View key={s.title} style={{ gap: 3 }}>
            <Text style={[styles.small, { color: c.text }]}>{s.title} · {s.percent}%</Text>{bar(s.percent)}
            {s.percent < 50 && !!s.topic && <Pressable accessibilityRole="link" onPress={() => router.push(`/topic/${s.topic}`)}><Text style={[styles.link, { color: c.accentText }]}>{t('exam.practise')}</Text></Pressable>}
          </View>
        ))}
      </View>
      <Text style={[styles.h2, { color: c.text }]}>{t('exam.memo')}</Text>
      {result.review.map((r, i) => (
        <View key={i} style={card}>
          <Text style={[styles.small, { color: c.textMuted }]}>{r.section} · {r.got}/{r.marks}</Text>
          <Text style={[styles.bold, { color: c.text }]}>{i + 1}. {r.stem}</Text>
          {r.got < r.marks && !!r.tip && <Text style={[styles.small, { color: c.accentText }]}>{r.tip}</Text>}
          {r.memo.map((m, j) => <Text key={j} style={[styles.small, { color: c.text }]}>{j + 1}. {m}</Text>)}
        </View>
      ))}
    </View>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading, fontSize: 26 },
  h2: { fontFamily: fontFamily.heading, fontSize: 19 },
  stem: { fontFamily: fontFamily.heading, fontSize: 21 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  small: { fontFamily: fontFamily.body, fontSize: 13 },
  link: { fontFamily: fontFamily.bodyBold, fontSize: 13, textDecorationLine: 'underline' },
  bar: { flexDirection: 'row', alignItems: 'center', gap: 8, borderWidth: 1, borderRadius: 16, padding: 10 },
  timer: { fontFamily: fontFamily.heading, fontSize: 17, paddingHorizontal: 12, paddingVertical: 4, borderRadius: 999, overflow: 'hidden' },
  card: { borderWidth: 1, padding: 14, gap: 8 },
  wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  track: { height: 8, borderRadius: 4 },
  fill: { height: 8, borderRadius: 4 },
});
