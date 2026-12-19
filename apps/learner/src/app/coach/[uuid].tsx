import { climb, forLearner, mark, type LearnerQuestion, type QuestionBody, type Response } from '@lumora/core';
import { router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useRef, useState } from 'react';
import { Modal, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { Lumi } from '@/components/lumi';
import { LumSheet } from '@/components/lum-sheet';
import { ReadAlong } from '@/components/read-along';
import { QuestionView } from '@/components/questions';
import { Notice, WorldScreen } from '@/components/ui';
import { messageOf, request, type CoachAnswerReply, type CoachQuestion, type CoachSessionView, type CoachSummary, type OfflineCoachPack, type TopicLesson } from '@/lib/api';
import { isOnline, loadPack, queueSession, type QueuedSession } from '@/lib/offline-coach';
import { deviceReadAloud } from '@/speech/read-aloud';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';
import { tr } from '@/i18n/tr';

type Phase = 'explain' | 'question' | 'feedback' | 'summary';
type OfflineTopic = OfflineCoachPack['topics'][number];

/** A local coaching session from the offline pack; the server re-marks it on sync. */
interface LocalRun { topic: OfflineTopic; ladder: { difficulty: number; right: number; wrong: number }; asked: string[]; results: { skills: string[]; correct: boolean; tip?: string }[]; queued: QueuedSession; length: number }

/**
 * The coach player in the app (Sprint 4A, S4-5), the same flow and design as
 * the website. Online it uses the server; offline it uses the saved pack
 * with the same marking and difficulty ladder (@lumora/core) and queues the
 * answers for the server to re-mark.
 */
export default function CoachScreen() {
  const { uuid, focus } = useLocalSearchParams<{ uuid: string; focus?: string }>();
  const { learner, learnerToken, guardianToken } = useSession();
  const { world } = useWorld();
  const token = learnerToken ?? guardianToken;
  const c = world.colors;
  const little = world.key === 'little';
  const lang = learner?.home_language ?? 'en';
  const base = learner ? `/learners/${learner.uuid}` : '';

  const [session, setSession] = useState<CoachSessionView | null>(null);
  const [lesson, setLesson] = useState<Pick<TopicLesson, 'explanation' | 'worked_examples'> & { title: string } | null>(null);
  const [question, setQuestion] = useState<(LearnerQuestion & { read_aloud?: string; progress: { answered: number; length: number } }) | null>(null);
  const [reply, setReply] = useState<Omit<CoachAnswerReply, 'question'> & { question: CoachQuestion | LocalQuestion | null } | null>(null);
  const [summary, setSummary] = useState<CoachSummary | null>(null);
  const [phase, setPhase] = useState<Phase>('question');
  const [example, setExample] = useState<number | null>(null);
  const [lum, setLum] = useState(false);
  const [explain, setExplain] = useState<{ item: string; response: unknown | null } | null>(null);
  const [lastResponse, setLastResponse] = useState<unknown>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  const [offline, setOffline] = useState(false);
  const local = useRef<LocalRun | null>(null);
  const shownAt = useRef(Date.now());

  useEffect(() => {
    if (!base || !uuid) return;
    (async () => {
      if (await isOnline()) {
        const [s, l] = await Promise.all([
          request<{ data: CoachSessionView }>('POST', `${base}/topics/${uuid}/coach`, focus ? { focus } : {}, token),
          request<{ data: TopicLesson }>('GET', `${base}/topics/${uuid}/lesson`, undefined, token),
        ]);
        setSession(s.data);
        setLesson({ title: l.data.topic.title, explanation: l.data.explanation, worked_examples: l.data.worked_examples });
        setQuestion(s.data.question);
        setSummary(s.data.summary);
        setPhase(s.data.done ? 'summary' : !s.data.explanation_seen && l.data.explanation ? 'explain' : 'question');
        return;
      }
      const pack = await loadPack(learner!.uuid);
      const topic = pack?.topics.find((t) => t.uuid === uuid);
      if (!pack || !topic) throw new Error(tr('ui.youre-offline-and-this-topic-isnt'));
      setOffline(true);
      local.current = {
        topic, ladder: { difficulty: topic.level, right: 0, wrong: 0 }, asked: [], results: [], length: pack.length,
        queued: { client_id: `${Date.now()}-${Math.random().toString(36).slice(2, 10)}`, topic: topic.uuid, explanation_seen: false, answers: [] },
      };
      setLesson({ title: topic.title, explanation: topic.explanation ? { uuid: topic.explanation.uuid, type: 'explanation', body: topic.explanation.body } : null, worked_examples: topic.worked_examples.map((e) => ({ ...e, type: 'worked_example' as const })) });
      setQuestion(nextLocal(local.current));
      setPhase(topic.explanation ? 'explain' : 'question');
    })().catch((e) => setError(messageOf(e)));
    return () => deviceReadAloud.stop();
  }, [base, uuid, token, learner]);

  useEffect(() => {
    shownAt.current = Date.now();
    if (phase === 'question' && question && little) void deviceReadAloud.speak(question.read_aloud ?? question.stem, { language: lang });
  }, [phase, question, little, lang]);

  const startQuiz = useCallback(async () => {
    if (session) await request('POST', `${base}/coach/${session.uuid}/explanation-seen`, {}, token).catch(() => undefined);
    if (local.current) local.current.queued.explanation_seen = true;
    setPhase('question');
  }, [base, session, token]);

  async function answer(response: Response) {
    if (!question || busy) return;
    setBusy(true);
    setError(undefined);
    try {
      const ms = Date.now() - shownAt.current;
      const data = local.current ? await answerLocal(local.current, learner!.uuid, question as LocalQuestion, response, ms) : (await request<{ data: CoachAnswerReply }>('POST', `${base}/coach/${session!.uuid}/answers`, { item: question.uuid, response, ms }, token)).data;
      setReply(data);
      setLastResponse(response);
      setPhase('feedback');
      if (little) void deviceReadAloud.speak(data.correct ? tr('ui.well-done') : (data.feedback?.message ?? tr('ui.lets-look-at-it-together')), { language: lang });
    } catch (e) {
      setError(messageOf(e));
    } finally {
      setBusy(false);
    }
  }

  function next() {
    if (!reply) return;
    if (reply.done) {
      setSummary(reply.summary);
      setPhase('summary');
    } else {
      setQuestion(reply.question);
      setPhase('question');
    }
    setReply(null);
  }

  async function stop() {
    if (local.current) {
      setSummary(localSummary(local.current));
      setPhase('summary');
      return;
    }
    if (!session) return;
    const { data } = await request<{ data: { summary: CoachSummary } }>('POST', `${base}/coach/${session.uuid}/finish`, {}, token);
    setSummary(data.summary);
    setPhase('summary');
  }

  const card = [styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }];
  const progress = reply?.progress ?? question?.progress;
  const examples = lesson?.worked_examples ?? [];

  return (
    <WorldScreen>
      <View style={styles.top}>
        <Pressable accessibilityRole="button" onPress={() => router.back()} style={styles.back}><Text style={[styles.backText, { color: c.text }]}>← {lesson?.title ?? 'Back'}</Text></Pressable>
        {progress && phase !== 'summary' && phase !== 'explain' && (
          <View style={styles.dots} accessibilityLabel={`Question ${Math.min(progress.answered + 1, progress.length)} of ${progress.length}`}>
            {Array.from({ length: progress.length }, (_, i) => <View key={i} style={[little ? styles.dotBig : styles.dot, { backgroundColor: i < progress.answered ? c.primary : c.border }]} />)}
          </View>
        )}
      </View>
      {offline && <Notice tone="info">{tr('ui.youre-offline-your-answers-are-saved')}</Notice>}
      {error && (error.includes(tr('ui.more-on-monday')) ? (
        <View style={[card, styles.row]}><Lumi size={64} mood="celebrating" /><Text style={[styles.bold, { color: c.text, flex: 1, fontSize: 18 }]}>{error}</Text></View>
      ) : <Notice tone="error">{error}</Notice>)}

      {phase === 'explain' && lesson?.explanation && (
        <View style={card}>
          <Text style={[styles.h1, { color: c.text }]}>{lesson.explanation.body.title}</Text>
          <ReadAlong item={lesson.explanation.uuid} paragraphs={lesson.explanation.body.paragraphs} language={lang} />
          <Primary label={little ? tr('ui.lets-play') : tr('ui.lets-practise')} onPress={() => void startQuiz()} />
        </View>
      )}

      {(phase === 'question' || phase === 'feedback') && question && (
        <View style={card} accessibilityLiveRegion="polite">
          <Text style={[styles.stem, { color: c.text, fontSize: (little ? 28 : 22) * world.typeScale }]}>{question.stem}</Text>
          <View style={styles.row}>
            <Pressable accessibilityRole="button" accessibilityLabel={tr('ui.read-the-question-to-me')} onPress={() => void deviceReadAloud.speak(question.read_aloud ?? question.stem, { language: lang })} style={[styles.pill, { borderColor: c.border }]}><Text style={[styles.pillText, { color: c.text }]}>🔊</Text></Pressable>
            {examples.length > 0 && <Pressable accessibilityRole="button" onPress={() => setExample(0)} style={[styles.pill, { borderColor: c.border }]}><Text style={[styles.pillText, { color: c.text }]}>{tr('ui.show-me-an-example')}</Text></Pressable>}
            {!local.current && <Pressable accessibilityRole="button" onPress={() => { setExplain(null); setLum(true); }} style={[styles.pill, { borderColor: c.border }]}><Text style={[styles.pillText, { color: c.text }]}>✦ Ask Lumi</Text></Pressable>}
            {!local.current && phase === 'question' && <Pressable accessibilityRole="button" onPress={() => { setExplain({ item: question.uuid, response: null }); setLum(true); }} style={[styles.pill, { borderColor: c.border }]}><Text style={[styles.pillText, { color: c.text }]}>{tr('ui.explain-this')}</Text></Pressable>}
          </View>
          <LumSheet visible={lum} onClose={() => { setLum(false); setExplain(null); }} title={lesson?.title} explain={explain}
            lesson={lesson?.explanation ? { title: lesson.title, text: lesson.explanation.body.paragraphs.join(' '), topic: uuid } : null}
            context={{ type: 'item', item: question.uuid, attempts: phase === 'feedback' ? 1 : 0, finished: phase === 'feedback' }} />
          <QuestionView key={question.uuid} question={question} disabled={busy || phase === 'feedback'} onAnswer={(r) => void answer(r)} />

          {phase === 'feedback' && reply && (
            <View style={{ gap: 10, borderTopWidth: 1, borderTopColor: c.border, paddingTop: 12 }}>
              {reply.correct ? <Text style={[styles.h1, { color: c.text }]}>{little ? '🌟 Well done!' : tr('ui.thats-right')}</Text> : (
                <View style={[styles.feedback, { backgroundColor: c.accentSoft, borderRadius: world.radius.md }]}>
                  <Text style={[styles.h2, { color: c.text }]}>{reply.partial > 0 ? tr('ui.nearly-there') : little ? tr('ui.lets-look-at-it-together') : tr('ui.not-quite')}</Text>
                  {reply.feedback?.message && <Text style={[styles.bold, { color: c.text }]}>{reply.feedback.message}</Text>}
                  {reply.feedback?.solution.map((s, i) => <Text key={i} style={[styles.body, { color: c.text }]}>{i + 1}. {s}</Text>)}
                  {!local.current && (
                    <Pressable accessibilityRole="button" onPress={() => { setExplain({ item: question.uuid, response: lastResponse }); setLum(true); }} style={[styles.pill, { borderColor: c.border, alignSelf: 'flex-start', backgroundColor: c.surface }]}>
                      <Text style={[styles.pillText, { color: c.text }]}>✦ Explain my answer</Text>
                    </Pressable>
                  )}
                </View>
              )}
              {reply.offer_help && (
                <View style={styles.row}>
                  {lesson?.explanation && <Pressable accessibilityRole="button" onPress={() => setPhase('explain')} style={[styles.pill, { borderColor: c.border }]}><Text style={[styles.pillText, { color: c.text }]}>{tr('ui.explain-it-again')}</Text></Pressable>}
                  {examples.length > 0 && <Pressable accessibilityRole="button" onPress={() => setExample(0)} style={[styles.pill, { borderColor: c.border }]}><Text style={[styles.pillText, { color: c.text }]}>{tr('ui.show-me-an-example')}</Text></Pressable>}
                </View>
              )}
              <Primary label={reply.done ? tr('ui.see-how-i-did') : 'Next'} onPress={next} />
            </View>
          )}
          {phase === 'question' && <Pressable accessibilityRole="button" onPress={() => void stop()} style={{ minHeight: 44, justifyContent: 'center' }}><Text style={[styles.link, { color: c.textMuted }]}>{tr('ui.thats-enough-for-now')}</Text></Pressable>}
        </View>
      )}

      {phase === 'summary' && summary && (
        <View style={card}>
          <View style={styles.row}><Lumi size={64} mood="celebrating" /><Text style={[styles.h1, { color: c.text, flex: 1 }]}>{little ? tr('ui.great-practising') : tr('ui.nice-work')}</Text></View>
          {summary.strong.length > 0 && <><Text style={[styles.bold, { color: c.text }]}>{tr('ui.youre-strong-at')}</Text>{summary.strong.map((s) => <Text key={s} style={[styles.body, { color: c.text }]}>• {s}</Text>)}</>}
          {summary.work_on.length > 0 && <><Text style={[styles.bold, { color: c.text }]}>{tr('ui.lets-work-on')}</Text>{summary.work_on.map((s) => <Text key={s} style={[styles.body, { color: c.text }]}>• {s}</Text>)}</>}
          {summary.tips.length > 0 && <View style={[styles.feedback, { backgroundColor: c.accentSoft, borderRadius: world.radius.md }]}><Text style={[styles.bold, { color: c.text }]}>{tr('ui.remember')}</Text>{summary.tips.map((t) => <Text key={t} style={[styles.body, { color: c.text }]}>{t}</Text>)}</View>}
          <Primary label={tr('ui.back-to-my-plan')} onPress={() => router.replace('/learn')} />
        </View>
      )}

      <Modal visible={example !== null} transparent animationType="slide" onRequestClose={() => setExample(null)}>
        <View style={styles.scrim}>
          <ScrollView style={[styles.sheet, { backgroundColor: c.surface, borderRadius: world.radius.lg }]} contentContainerStyle={{ gap: 10, padding: 20 }}>
            {example !== null && examples[example] && (
              <>
                <Text style={[styles.label, { color: c.textMuted }]}>EXAMPLE {example + 1} OF {examples.length}</Text>
                <Text style={[styles.h2, { color: c.text }]}>{examples[example]!.body.problem}</Text>
                {examples[example]!.body.steps.map((s, i) => <Text key={i} style={[styles.body, { color: c.text }]}>{i + 1}. {s.text}</Text>)}
                <Text style={[styles.bold, { color: c.text }]}>Answer: {examples[example]!.body.answer}</Text>
                {example + 1 < examples.length && <Pressable accessibilityRole="button" onPress={() => setExample(example + 1)} style={[styles.pill, { borderColor: c.border }]}><Text style={[styles.pillText, { color: c.text }]}>{tr('ui.another-example')}</Text></Pressable>}
                <Primary label={tr('ui.back-to-my-question')} onPress={() => setExample(null)} />
              </>
            )}
          </ScrollView>
        </View>
      </Modal>
    </WorldScreen>
  );
}

function Primary({ label, onPress }: { label: string; onPress: () => void }) {
  const { world } = useWorld();
  return (
    <Pressable accessibilityRole="button" onPress={onPress} style={[styles.primary, { backgroundColor: world.colors.primary, borderRadius: world.radius.lg, minHeight: world.touchTarget }]}>
      <Text style={[styles.primaryText, { color: world.colors.onPrimary }]}>{label}</Text>
    </Pressable>
  );
}

type LocalQuestion = LearnerQuestion & { read_aloud?: string; progress: { answered: number; length: number }; version: number };

/** The next unasked pack question closest to the current difficulty. */
function nextLocal(run: LocalRun): LocalQuestion | null {
  const pool = run.topic.questions.filter((q) => !run.asked.includes(q.uuid));
  if (pool.length === 0 || run.asked.length >= run.length) return null;
  const q = [...pool].sort((a, b) => Math.abs(a.difficulty - run.ladder.difficulty) - Math.abs(b.difficulty - run.ladder.difficulty))[0]!;
  const body = q.body as QuestionBody & { read_aloud?: string };
  return { ...(forLearner(body) as Omit<LearnerQuestion, 'uuid'>), uuid: q.uuid, version: q.version, read_aloud: body.read_aloud ?? body.stem, multiple: Array.isArray((body as { correct?: unknown }).correct), progress: { answered: run.asked.length, length: run.length } };
}

async function answerLocal(run: LocalRun, learner: string, q: LocalQuestion, response: Response, ms: number) {
  const item = run.topic.questions.find((x) => x.uuid === q.uuid)!;
  const m = mark(item.body, response);
  const ladder = climb(run.ladder, m.correct);
  run.ladder = { difficulty: ladder.difficulty, right: ladder.right, wrong: ladder.wrong };
  run.asked.push(q.uuid);
  run.results.push({ skills: item.body.skills ?? [], correct: m.correct, tip: m.misconception });
  run.queued.answers.push({ item: q.uuid, version: q.version, response, ms, answered_at: new Date().toISOString() });
  // Saved after every answer, so closing the app loses nothing.
  await queueSession(learner, run.queued);
  const next = nextLocal(run);
  const done = next === null;
  return {
    correct: m.correct, partial: m.partial,
    feedback: m.correct ? null : { message: m.misconception ?? null, solution: item.body.solution },
    offer_help: ladder.offerHelp, done, question: next, summary: done ? localSummary(run) : null,
    progress: { answered: run.asked.length, length: run.length },
  };
}

/** Same rules as the server's summary: strong ≥ 75% over at least 2, work on < 60%. */
function localSummary(run: LocalRun): CoachSummary {
  const by: Record<string, [number, number]> = {};
  for (const r of run.results) for (const s of r.skills.length ? r.skills : ['this topic']) { by[s] ??= [0, 0]; by[s][0]++; if (r.correct) by[s][1]++; }
  const strong = Object.entries(by).filter(([, [n, ok]]) => n >= 2 && ok / n >= 0.75).map(([s]) => s).slice(0, 3);
  const work_on = Object.entries(by).filter(([, [n, ok]]) => ok / n < 0.6).map(([s]) => s).slice(0, 3);
  const tips = [...new Set(run.results.map((r) => r.tip).filter((t): t is string => !!t))].slice(0, 2);
  return { answered: run.results.length, strong, work_on, tips };
}

const styles = StyleSheet.create({
  top: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: 8, marginBottom: 8 },
  back: { minHeight: 44, justifyContent: 'center', flexShrink: 1 },
  backText: { fontFamily: fontFamily.bodyBold, fontSize: 15, textDecorationLine: 'underline' },
  dots: { flexDirection: 'row', gap: 4, flexWrap: 'wrap', justifyContent: 'flex-end', maxWidth: '55%' },
  dot: { width: 14, height: 7, borderRadius: 4 },
  dotBig: { width: 14, height: 14, borderRadius: 7 },
  card: { borderWidth: 1, padding: 18, gap: 12, marginTop: 8 },
  h1: { fontFamily: fontFamily.heading, fontSize: 24 },
  h2: { fontFamily: fontFamily.heading, fontSize: 19 },
  stem: { fontFamily: fontFamily.heading },
  body: { fontFamily: fontFamily.body, fontSize: 16, lineHeight: 23 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 16 },
  label: { fontFamily: fontFamily.bodyBold, fontSize: 12, letterSpacing: 1 },
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 8, alignItems: 'center' },
  pill: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 14, paddingVertical: 8 },
  pillText: { fontFamily: fontFamily.bodyBold, fontSize: 14 },
  link: { fontFamily: fontFamily.bodyBold, fontSize: 14, textDecorationLine: 'underline' },
  feedback: { padding: 14, gap: 6 },
  primary: { alignItems: 'center', justifyContent: 'center', paddingHorizontal: 24 },
  primaryText: { fontFamily: fontFamily.heading, fontSize: 18 },
  scrim: { flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(0,0,0,0.4)' },
  sheet: { maxHeight: '85%', margin: 12 },
});
