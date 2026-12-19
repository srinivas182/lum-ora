import { router } from 'expo-router';
import { useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { Avatar } from '@/components/avatar';
import { Notice, WorldScreen } from '@/components/ui';
import { ApiError, messageOf, request, type OnboardingState, type OnboardingStep, type PlacementAnswerReply, type PlacementQuestion, type PlacementSessionView } from '@/lib/api';
import { deviceReadAloud } from '@/speech/read-aloud';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

type Step = OnboardingStep | 'finish';

const TITLES: Record<Step, { child: string; parent: string; little?: string }> = {
  grade: { child: 'Which grade are you in?', parent: 'Which grade is your child in?', little: 'Which class are you in?' },
  languages: { child: 'Which languages do you speak?', parent: 'Which language do you speak at home?', little: 'What do you speak at home?' },
  subjects: { child: 'Choose your subjects', parent: 'Choose the subjects' },
  avatar: { child: 'Make your avatar', parent: 'Make an avatar together', little: 'Make your builder!' },
  goals: { child: 'What would you like to do?', parent: 'What would you like to work on?', little: 'What do you love?' },
  placement: { child: 'A few quick questions', parent: 'A few quick questions', little: 'Let’s play a little game' },
  finish: { child: 'Great, we know where to start.', parent: 'All set.', little: 'Yay! You’re ready!' },
};

const GOAL_ICON: Record<string, string> = {
  stories: '📚', counting: '🔢', shapes: '🔺', animals: '🦒', drawing: '🖍️', music: '🎵',
  talk_more: '🗣️', count: '🔢', colours_shapes: '🎨', listening: '👂', fine_motor: '🧱',
  maths_better: '➗', reading: '📖', science: '🔬', homework: '✏️', tests: '📝', curious: '💡',
  marks: '📈', exams: '🎓', study_habits: '🗓️', catch_up: '🧩', university: '🏛️', career: '🧭',
};
const LITTLE_GRADE_ICON: Record<string, string> = { R: '🧸', '1': '✏️', '2': '📒', '3': '🎒' };

/**
 * First-time onboarding in the app (Sprint 3C), the same steps and design as
 * the website: one question per screen, a progress bar, back at any step,
 * resumable on any device. Ages 1–3 are answered by a parent; Little
 * Builders get big picture choices read aloud. Placement never says right or wrong.
 */
export default function Onboarding() {
  const { learner, learnerToken, guardianToken, refresh } = useSession();
  const { world } = useWorld();
  const token = learnerToken ?? guardianToken;
  const base = learner ? `/learners/${learner.uuid}/onboarding` : '';
  const [state, setState] = useState<OnboardingState | null>(null);
  const [step, setStep] = useState<Step | null>(null);
  const [error, setError] = useState<string>();
  const [busy, setBusy] = useState(false);
  const c = world.colors;
  const little = world.key === 'little';
  const language = learner?.home_language ?? 'en';

  const load = useCallback(async () => {
    const { data } = await request<{ data: OnboardingState }>('GET', base, undefined, token);
    setState(data);
    return data;
  }, [base, token]);

  useEffect(() => {
    if (!base) return;
    load().then((s) => setStep(s.steps.find((x) => !s.done.includes(x)) ?? 'finish')).catch((e) => setError(messageOf(e)));
  }, [base, load]);

  const parentMode = state?.mode === 'parent';
  const title = step ? (parentMode ? TITLES[step].parent : little && TITLES[step].little ? TITLES[step].little! : TITLES[step].child) : '';
  useEffect(() => {
    if (little && title) void deviceReadAloud.speak(title, { language });
    return () => deviceReadAloud.stop();
  }, [little, title, language]);

  if (!learner || !state || !step) {
    return <WorldScreen>{error ? <Notice tone="error">{error}</Notice> : <Text style={{ color: c.textMuted }}>Loading…</Text>}</WorldScreen>;
  }

  const steps = state.steps;
  const index = step === 'finish' ? steps.length : steps.indexOf(step);

  async function save(which: OnboardingStep, body: Record<string, unknown>): Promise<boolean> {
    setBusy(true);
    setError(undefined);
    try {
      const { data } = await request<{ data: OnboardingState }>('PUT', `${base}/${which}`, body, token);
      setState(data);
      setStep(data.steps[data.steps.indexOf(which) + 1] ?? 'finish');
      return true;
    } catch (e) {
      setError(messageOf(e));
      if (e instanceof ApiError) throw e;
      return false;
    } finally {
      setBusy(false);
    }
  }

  async function finish() {
    setBusy(true);
    try {
      await request('POST', `${base}/finish`, {}, token);
      await refresh();
      router.replace('/');
    } catch (e) {
      setError(messageOf(e));
      setBusy(false);
    }
  }

  const quiet = (p: Promise<unknown>) => void p.catch(() => undefined);

  return (
    <WorldScreen>
      <View style={styles.header}>
        {index > 0 && step !== 'finish' && (
          <Pressable accessibilityRole="button" accessibilityLabel="Back" onPress={() => { setError(undefined); setStep(steps[index - 1]!); }}
            style={[styles.back, { borderColor: c.border, backgroundColor: c.surface, borderRadius: world.radius.md }]}>
            <Text style={{ color: c.text, fontSize: 20 }}>←</Text>
          </Pressable>
        )}
        <View style={styles.progress} accessibilityLabel={`Step ${Math.min(index + 1, steps.length)} of ${steps.length}`}>
          {steps.map((s, i) => <View key={s} style={[styles.bar, { backgroundColor: i <= index ? c.text : c.border }]} />)}
        </View>
      </View>
      {parentMode && <Text style={[styles.forGrownUps, { color: c.accentText }]}>For grown-ups · {learner.first_name} is {state.age}</Text>}
      <Text accessibilityRole="header" style={[styles.title, { color: c.text, fontSize: (little ? 34 : 28) * world.typeScale }]}>{title}</Text>
      {error && <Notice tone="error">{error}</Notice>}

      {step === 'grade' && <GradeStep state={state} little={little} busy={busy} onSave={(code, confirm) => save('grade', { grade_code: code, confirm })} />}
      {step === 'languages' && <LanguagesStep state={state} little={little} busy={busy} onSave={(home, additional) => quiet(save('languages', { home, additional }))} />}
      {step === 'subjects' && <SubjectsStep state={state} busy={busy} onSave={(maths, electives) => quiet(save('subjects', { maths, electives }))} />}
      {step === 'avatar' && (
        <View style={{ gap: 16, alignItems: 'flex-start' }}>
          <Avatar size={little ? 140 : 120} />
          <Primary label={learner.avatar_set ? 'Change my avatar' : 'Make my avatar'} onPress={() => router.push('/avatar')} />
          <Secondary label={learner.avatar_set ? 'Next' : 'Skip for now'} onPress={() => quiet(save('avatar', {}))} />
        </View>
      )}
      {step === 'goals' && <GoalsStep state={state} little={little} busy={busy} onSave={(goals, aim) => quiet(save('goals', { goals, aim }))} />}
      {step === 'placement' && <PlacementStep learnerUuid={learner.uuid} token={token} language={language} state={state} little={little} reload={load} onDone={(deferred) => quiet(save('placement', { deferred }))} />}
      {step === 'finish' && (
        <View style={[styles.card, { borderColor: c.border, backgroundColor: c.surface, borderRadius: world.radius.lg, alignItems: 'center' }]}>
          <Text style={{ fontSize: 56 }} accessibilityElementsHidden>🎉</Text>
          <Text style={[styles.body, { color: c.textMuted, textAlign: 'center' }]}>{parentMode ? 'Hand the device to your child when you’re ready.' : 'Your plan is ready on your home page.'}</Text>
          <Primary label={little ? 'Let’s go!' : 'Go to my home'} busy={busy} onPress={finish} />
        </View>
      )}
    </WorldScreen>
  );
}

function Primary({ label, onPress, busy, disabled }: { label: string; onPress: () => void; busy?: boolean; disabled?: boolean }) {
  const { world } = useWorld();
  const c = world.colors;
  return (
    <Pressable accessibilityRole="button" accessibilityState={{ disabled: !!(busy || disabled), busy }} disabled={busy || disabled} onPress={onPress}
      style={({ pressed }) => [styles.primary, { backgroundColor: c.primary, borderRadius: world.radius.lg, minHeight: world.touchTarget, opacity: disabled ? 0.5 : 1, transform: [{ translateY: pressed ? 2 : 0 }] }]}>
      <Text style={[styles.primaryText, { color: c.onPrimary }]}>{busy ? 'Saving…' : label}</Text>
    </Pressable>
  );
}

function Secondary({ label, onPress }: { label: string; onPress: () => void }) {
  const { world } = useWorld();
  return (
    <Pressable accessibilityRole="button" onPress={onPress} style={styles.secondary}>
      <Text style={[styles.secondaryText, { color: world.colors.textMuted }]}>{label}</Text>
    </Pressable>
  );
}

function Choice({ selected, onPress, children, big, label, columns = 2 }: { selected: boolean; onPress: () => void; children: ReactNode; big?: boolean; label?: string; columns?: number }) {
  const { world } = useWorld();
  const c = world.colors;
  return (
    <Pressable accessibilityRole="radio" accessibilityState={{ checked: selected }} accessibilityLabel={label} onPress={onPress}
      style={[styles.choice, { width: `${100 / columns - 3}%`, minHeight: big ? 112 : world.touchTarget, borderColor: selected ? c.text : c.border, backgroundColor: selected ? c.accentSoft : c.surface, borderRadius: world.radius.md }]}>
      {children}
    </Pressable>
  );
}

function ChoiceText({ children, big }: { children: ReactNode; big?: boolean }) {
  const { world } = useWorld();
  return <Text style={[styles.choiceText, { color: world.colors.text, fontSize: big ? 20 : 16 }]}>{children}</Text>;
}

function GradeStep({ state, little, busy, onSave }: { state: OnboardingState; little: boolean; busy: boolean; onSave: (code: string, confirm?: boolean) => Promise<boolean> }) {
  const early = state.mode === 'parent';
  const [showAll, setShowAll] = useState(false);
  const options = state.grades.filter((g) => (early ? g.code.startsWith('EY') : !g.code.startsWith('EY')));
  const shown = little && !early && !showAll ? options.filter((g) => ['R', '1', '2', '3'].includes(g.code)) : options;
  const [code, setCode] = useState(state.grade?.code ?? (early ? state.typical_grade?.code : undefined) ?? '');
  const [confirm, setConfirm] = useState<string | null>(null);
  const big = little && !early && !showAll;

  async function submit(yes = false) {
    try {
      await onSave(code, yes);
    } catch (e) {
      if (e instanceof ApiError && state.by_parent && e.status === 422) setConfirm(e.errors.grade_code?.[0] ?? null);
    }
  }

  return (
    <View style={{ gap: 14 }}>
      {early && <Text style={styles.body}>Children under Grade R play and explore in Lumora: stories, sounds, counting and shapes, with you nearby.</Text>}
      <View style={styles.grid} accessibilityRole="radiogroup">
        {shown.map((g) => (
          <Choice key={g.code} big={big} columns={big ? 2 : 3} label={g.name} selected={code === g.code} onPress={() => { setCode(g.code); setConfirm(null); if (little) void deviceReadAloud.speak(g.name, { language: 'en' }); }}>
            {big && <Text style={{ fontSize: 36 }}>{LITTLE_GRADE_ICON[g.code]}</Text>}
            <ChoiceText big={big}>{g.name}</ChoiceText>
          </Choice>
        ))}
      </View>
      {little && !early && !showAll && <Secondary label="See every grade" onPress={() => setShowAll(true)} />}
      {confirm ? (
        <>
          <Notice tone="info">{confirm}</Notice>
          <Primary label="Yes, that’s right" busy={busy} onPress={() => void submit(true)} />
        </>
      ) : (
        <Primary label={early ? 'Not at school yet · Continue' : 'Next'} busy={busy} disabled={!code} onPress={() => void submit()} />
      )}
    </View>
  );
}

function LanguagesStep({ state, little, busy, onSave }: { state: OnboardingState; little: boolean; busy: boolean; onSave: (home: string, additional: string | null) => void }) {
  const [home, setHome] = useState(state.languages.home ?? '');
  const [additional, setAdditional] = useState(state.languages.additional ?? '');
  const { world } = useWorld();
  const fal = state.languages.all.filter((l) => l.code !== 'sasl' && l.code !== home);
  return (
    <View style={{ gap: 18 }}>
      <Text style={[styles.legend, { color: world.colors.text }]}>{state.languages.school_subjects ? 'Home Language' : 'Home language'}</Text>
      <View style={styles.grid} accessibilityRole="radiogroup">
        {state.languages.all.map((l) => (
          <Choice key={l.code} selected={home === l.code} onPress={() => { setHome(l.code); if (little) void deviceReadAloud.speak(l.name, { language: l.code }); }}>
            <ChoiceText>{l.name}</ChoiceText>
          </Choice>
        ))}
      </View>
      {state.languages.needs_additional && (
        <>
          <Text style={[styles.legend, { color: world.colors.text }]}>First Additional Language</Text>
          <Text style={[styles.hint, { color: world.colors.textMuted }]}>The second language you learn at school.</Text>
          <View style={styles.grid} accessibilityRole="radiogroup">
            {fal.map((l) => <Choice key={l.code} selected={additional === l.code} onPress={() => setAdditional(l.code)}><ChoiceText>{l.name}</ChoiceText></Choice>)}
          </View>
        </>
      )}
      <Primary label="Next" busy={busy} disabled={!home || (state.languages.needs_additional && !additional)} onPress={() => onSave(home, state.languages.needs_additional ? additional : null)} />
    </View>
  );
}

function SubjectsStep({ state, busy, onSave }: { state: OnboardingState; busy: boolean; onSave: (maths: string, electives: string[]) => void }) {
  const chosen = state.subjects.chosen;
  const [maths, setMaths] = useState(state.subjects.maths.find((m) => chosen.includes(m.code))?.code ?? '');
  const [electives, setElectives] = useState<string[]>(state.subjects.electives.filter((e) => chosen.includes(e.code)).map((e) => e.code));
  const [open, setOpen] = useState<string | null>(null);
  const need = state.subjects.electives_count;
  const { world } = useWorld();
  const c = world.colors;
  const toggle = (code: string) => setElectives((l) => (l.includes(code) ? l.filter((x) => x !== code) : l.length < need ? [...l, code] : l));

  return (
    <View style={{ gap: 16 }}>
      <Text style={[styles.body, { color: c.text }]}>With your two languages and Life Orientation, that makes seven subjects.{state.by_parent ? '' : ' After this, a parent needs to approve any change.'}</Text>
      <Text style={[styles.legend, { color: c.text }]}>Mathematics</Text>
      {state.subjects.maths.map((m) => (
        <Choice key={m.code} columns={1} selected={maths === m.code} onPress={() => setMaths(m.code)}>
          <View style={{ alignSelf: 'stretch' }}>
            <ChoiceText>{m.name}</ChoiceText>
            {m.about && <Text style={[styles.hint, { color: c.textMuted }]}>{m.about}</Text>}
          </View>
        </Choice>
      ))}
      <Text style={[styles.legend, { color: c.text }]}>Electives · {electives.length} of {need}</Text>
      {state.subjects.electives.map((e) => {
        const on = electives.includes(e.code);
        return (
          <View key={e.code} style={[styles.elective, { borderColor: on ? c.text : c.border, backgroundColor: on ? c.accentSoft : c.surface, borderRadius: world.radius.md }]}>
            <Pressable accessibilityRole="checkbox" accessibilityState={{ checked: on, disabled: !on && electives.length >= need }} onPress={() => toggle(e.code)} style={styles.electiveRow}>
              <View style={[styles.box, { borderColor: c.text, backgroundColor: on ? c.text : 'transparent' }]}>{on && <Text style={{ color: c.surface, fontSize: 14 }}>✓</Text>}</View>
              <Text style={[styles.choiceText, { color: c.text, flex: 1, textAlign: 'left' }]}>{e.name}</Text>
              {e.about && (
                <Pressable accessibilityRole="button" accessibilityState={{ expanded: open === e.code }} onPress={() => setOpen(open === e.code ? null : e.code)} hitSlop={8}>
                  <Text style={[styles.what, { color: c.textMuted }]}>What is this?</Text>
                </Pressable>
              )}
            </Pressable>
            {open === e.code && <Text style={[styles.hint, { color: c.text, marginTop: 6 }]}>{e.about}</Text>}
          </View>
        );
      })}
      <Primary label="Next" busy={busy} disabled={!maths || electives.length !== need} onPress={() => onSave(maths, electives)} />
    </View>
  );
}

function GoalsStep({ state, little, busy, onSave }: { state: OnboardingState; little: boolean; busy: boolean; onSave: (goals: string[], aim: string | null) => void }) {
  const [goals, setGoals] = useState<string[]>(state.goals.chosen);
  const [aim, setAim] = useState(state.goals.aim ?? '');
  const { world } = useWorld();
  const c = world.colors;
  const toggle = (k: string) => setGoals((g) => (g.includes(k) ? g.filter((x) => x !== k) : g.length < state.goals.max ? [...g, k] : g));
  return (
    <View style={{ gap: 14 }}>
      <Text style={[styles.hint, { color: c.textMuted }]}>Pick up to {state.goals.max}.</Text>
      <View style={styles.grid}>
        {state.goals.options.map((o) => {
          const on = goals.includes(o.key);
          return (
            <Pressable key={o.key} accessibilityRole="button" accessibilityState={{ selected: on }} onPress={() => { toggle(o.key); if (little) void deviceReadAloud.speak(o.label, { language: 'en' }); }}
              style={[styles.choice, { width: '47%', minHeight: little ? 112 : world.touchTarget, borderColor: on ? c.text : c.border, backgroundColor: on ? c.accentSoft : c.surface, borderRadius: world.radius.md }]}>
              <Text style={{ fontSize: little ? 36 : 24 }}>{GOAL_ICON[o.key] ?? '⭐'}</Text>
              <ChoiceText big={little}>{o.label}</ChoiceText>
            </Pressable>
          );
        })}
      </View>
      {state.goals.set === 'future' && (
        <View style={{ gap: 6 }}>
          <Text style={[styles.legend, { color: c.text }]}>What I’m aiming for after school (optional)</Text>
          <TextInput value={aim} onChangeText={setAim} maxLength={200} placeholder="e.g. Study engineering at UCT" placeholderTextColor={c.textMuted}
            style={[styles.input, { borderColor: c.border, backgroundColor: c.surface, color: c.text, borderRadius: world.radius.md }]} />
        </View>
      )}
      <Primary label="Next" busy={busy} onPress={() => onSave(goals, aim || null)} />
    </View>
  );
}

function PlacementStep({ learnerUuid, token, language, state, little, reload, onDone }: { learnerUuid: string; token: string | null; language: string; state: OnboardingState; little: boolean; reload: () => Promise<OnboardingState>; onDone: (deferred: boolean) => void }) {
  const [running, setRunning] = useState<PlacementSessionView | null>(null);
  const [error, setError] = useState<string>();
  const { world } = useWorld();
  const c = world.colors;
  const ready = state.placement.filter((p) => p.status !== 'unavailable');
  const left = ready.filter((p) => p.status !== 'done');

  async function start(code: string) {
    setError(undefined);
    try {
      const { data } = await request<{ data: PlacementSessionView }>('POST', `/learners/${learnerUuid}/placements`, { subject: code }, token);
      setRunning(data);
    } catch (e) {
      setError(messageOf(e));
    }
  }

  if (running) {
    return <PlacementRunner learnerUuid={learnerUuid} token={token} language={language} session={running} little={little} onFinished={async () => { setRunning(null); await reload(); }} />;
  }

  return (
    <View style={{ gap: 14 }}>
      <Text style={[styles.body, { color: c.text }]}>{little ? 'Show us what you know. There are no wrong answers!' : 'Short questions so we know where to start. No marks, no score: just where to begin. About 5 minutes each.'}</Text>
      {error && <Notice tone="error">{error}</Notice>}
      {ready.length === 0 ? (
        <Notice tone="info">The questions for your subjects are still being written. We’ll ask you later.</Notice>
      ) : ready.map((p) => (
        <View key={p.code} style={[styles.subjectRow, { borderColor: c.border, backgroundColor: c.surface, borderRadius: world.radius.md }]}>
          <Text style={[styles.choiceText, { color: c.text, flex: 1, textAlign: 'left' }]}>{p.name}</Text>
          {p.status === 'done' ? <Text style={[styles.legend, { color: c.accentText }]}>✓ Done</Text> : (
            <Pressable accessibilityRole="button" accessibilityLabel={`${p.status === 'in_progress' ? 'Carry on' : 'Start'} ${p.name}`} onPress={() => void start(p.code)} style={[styles.small, { backgroundColor: c.primary, borderRadius: world.radius.sm }]}>
              <Text style={[styles.primaryText, { color: c.onPrimary, fontSize: 15 }]}>{p.status === 'in_progress' ? 'Carry on' : 'Start'}</Text>
            </Pressable>
          )}
        </View>
      ))}
      <Primary label={left.length === 0 ? 'Next' : 'Do the rest later'} onPress={() => onDone(left.length > 0)} />
    </View>
  );
}

function PlacementRunner({ learnerUuid, token, language, session, little, onFinished }: { learnerUuid: string; token: string | null; language: string; session: PlacementSessionView; little: boolean; onFinished: () => Promise<void> }) {
  const [q, setQ] = useState<PlacementQuestion | null>(session.question);
  const [value, setValue] = useState('');
  const [thanks, setThanks] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  const shownAt = useRef(Date.now());
  const { world } = useWorld();
  const c = world.colors;
  const url = `/learners/${learnerUuid}/placements/${session.uuid}`;

  useEffect(() => {
    shownAt.current = Date.now();
    setValue('');
    if (q && little) void deviceReadAloud.speak(q.read_aloud, { language });
  }, [q, little, language]);

  const dots = useMemo(() => (q ? Array.from({ length: q.progress.max }, (_, i) => i < q.progress.answered) : []), [q]);

  async function answer(given: string) {
    if (!q || busy) return;
    setBusy(true);
    setError(undefined);
    try {
      const { data } = await request<{ data: PlacementAnswerReply }>('POST', `${url}/answers`, { item: q.uuid, answer: given, ms: Date.now() - shownAt.current }, token);
      setThanks(true);
      if (little) void deviceReadAloud.speak(data.message, { language });
      setTimeout(() => {
        setThanks(false);
        if (data.done) void onFinished();
        else setQ(data.question);
      }, 700);
    } catch (e) {
      setError(messageOf(e));
    } finally {
      setBusy(false);
    }
  }

  async function stop() {
    await request('POST', `${url}/finish`, {}, token).catch(() => undefined);
    await onFinished();
  }

  if (!q) return <Primary label="Next" onPress={() => void onFinished()} />;

  return (
    <View style={[styles.card, { borderColor: c.border, backgroundColor: c.surface, borderRadius: world.radius.lg }]} accessibilityLiveRegion="polite">
      <View style={styles.runnerTop}>
        <Text style={[styles.hint, { color: c.textMuted, fontFamily: fontFamily.bodyBold }]}>{session.subject.name}</Text>
        <View style={styles.dots} accessibilityLabel={`Question ${q.progress.answered + 1}`}>
          {dots.map((done, i) => <View key={i} style={[styles.dot, { backgroundColor: done ? c.primary : c.border }]} />)}
        </View>
      </View>
      {thanks ? (
        <Text style={[styles.thanks, { color: c.text }]}>Thanks!</Text>
      ) : (
        <>
          <Text style={[styles.stem, { color: c.text, fontSize: (little ? 28 : 22) * world.typeScale }]}>{q.stem}</Text>
          {little && <Secondary label="🔊 Hear it again" onPress={() => void deviceReadAloud.speak(q.read_aloud, { language })} />}
          {error && <Notice tone="error">{error}</Notice>}
          {q.interaction === 'multiple_choice' ? (
            <View style={styles.grid}>
              {q.options.map((o) => (
                <Pressable key={o.id} accessibilityRole="button" disabled={busy} onPress={() => void answer(o.id)}
                  style={[styles.choice, { width: little ? '47%' : '100%', minHeight: little ? 96 : world.touchTarget, borderColor: c.border, backgroundColor: c.background, borderRadius: world.radius.md }]}>
                  <ChoiceText big={little}>{o.text}</ChoiceText>
                </Pressable>
              ))}
            </View>
          ) : (
            <View style={styles.answerRow}>
              <TextInput accessibilityLabel="Your answer" value={value} onChangeText={setValue} keyboardType="numbers-and-punctuation" autoFocus returnKeyType="done"
                onSubmitEditing={() => value.trim() && void answer(value.trim())}
                style={[styles.input, styles.answerInput, { borderColor: c.border, backgroundColor: c.background, color: c.text, borderRadius: world.radius.md }]} />
              <Pressable accessibilityRole="button" disabled={busy || !value.trim()} onPress={() => void answer(value.trim())}
                style={[styles.small, { backgroundColor: c.primary, borderRadius: world.radius.md, opacity: value.trim() ? 1 : 0.5, minHeight: world.touchTarget }]}>
                <Text style={[styles.primaryText, { color: c.onPrimary }]}>Done</Text>
              </Pressable>
            </View>
          )}
          <Secondary label="I’m not sure" onPress={() => void answer('')} />
        </>
      )}
      <Secondary label="That’s enough for now" onPress={() => void stop()} />
    </View>
  );
}

const styles = StyleSheet.create({
  header: { flexDirection: 'row', alignItems: 'center', gap: 12, marginBottom: 16 },
  back: { width: 48, height: 48, borderWidth: 1, alignItems: 'center', justifyContent: 'center' },
  progress: { flex: 1, flexDirection: 'row', gap: 6 },
  bar: { flex: 1, height: 6, borderRadius: 3 },
  forGrownUps: { fontFamily: fontFamily.bodyBold, fontSize: 14, marginBottom: 4 },
  title: { fontFamily: fontFamily.heading, letterSpacing: -0.4, marginBottom: 16 },
  body: { fontFamily: fontFamily.body, fontSize: 17, lineHeight: 24 },
  hint: { fontFamily: fontFamily.body, fontSize: 14, lineHeight: 19 },
  legend: { fontFamily: fontFamily.bodyBold, fontSize: 16 },
  grid: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  choice: { borderWidth: 2, alignItems: 'center', justifyContent: 'center', padding: 12, gap: 6 },
  choiceText: { fontFamily: fontFamily.headingBold, textAlign: 'center' },
  elective: { borderWidth: 2, padding: 12 },
  electiveRow: { flexDirection: 'row', alignItems: 'center', gap: 12, minHeight: 32 },
  box: { width: 22, height: 22, borderRadius: 6, borderWidth: 2, alignItems: 'center', justifyContent: 'center' },
  what: { fontFamily: fontFamily.bodyBold, fontSize: 13, textDecorationLine: 'underline' },
  primary: { marginTop: 8, paddingHorizontal: 24, alignItems: 'center', justifyContent: 'center', alignSelf: 'stretch' },
  primaryText: { fontFamily: fontFamily.heading, fontSize: 18 },
  secondary: { minHeight: 44, justifyContent: 'center' },
  secondaryText: { fontFamily: fontFamily.bodyBold, fontSize: 15, textDecorationLine: 'underline' },
  card: { borderWidth: 2, padding: 20, gap: 14 },
  input: { borderWidth: 2, minHeight: 52, paddingHorizontal: 16, fontFamily: fontFamily.body, fontSize: 17 },
  subjectRow: { flexDirection: 'row', alignItems: 'center', gap: 12, borderWidth: 2, padding: 14 },
  small: { paddingHorizontal: 18, minHeight: 44, alignItems: 'center', justifyContent: 'center' },
  runnerTop: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' },
  dots: { flexDirection: 'row', gap: 5 },
  dot: { width: 10, height: 10, borderRadius: 5 },
  thanks: { fontFamily: fontFamily.heading, fontSize: 30, textAlign: 'center', paddingVertical: 36 },
  stem: { fontFamily: fontFamily.heading },
  answerRow: { flexDirection: 'row', gap: 10, alignItems: 'center' },
  answerInput: { flex: 1, fontSize: 24, fontFamily: fontFamily.headingBold },
});
