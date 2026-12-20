import { addTrial, LAB_MODELS, labStepDone, runLab, type LabDesign, type LabScene } from '@lumora/core';
import { router } from 'expo-router';
import { useRef, useState } from 'react';
import { AccessibilityInfo, Pressable, StyleSheet, Text, View } from 'react-native';
import Svg, { Line, Rect } from 'react-native-svg';
import { useT } from '@/i18n/use-t';
import { request, type ChallengeTestReply, type ChallengeView, type WorkbenchResult } from '@/lib/api';
import { celebrate } from '@/components/celebration';
import { fontFamily, useWorld } from '@/theme/world';

/**
 * Virtual lab player in the app (Sprint 10A), the same as the website:
 * − / + steppers for each variable (big targets, screen-reader friendly), Run
 * adds a trial (outputs from the shared model), a results table and chart,
 * the question, and "Check my experiment" on the server.
 */
export function LabPlayer({ c, learnerUuid, token }: { c: ChallengeView; learnerUuid: string; token: string | null }) {
  const { world } = useWorld();
  const t = useT();
  const col = world.colors;
  const scene = c.scene as unknown as LabScene;
  const [design, setDesign] = useState<LabDesign>(() => (c.attempt?.design ?? c.start) as LabDesign);
  const [inputs, setInputs] = useState<Record<string, number>>(() => Object.fromEntries(scene.variables.map((v) => [v.key, v.start])));
  const [result, setResult] = useState<WorkbenchResult | null>(c.attempt?.result ?? null);
  const [reply, setReply] = useState<ChallengeTestReply | null>(null);
  const [busy, setBusy] = useState(false);
  const [hints, setHints] = useState<Set<number>>(new Set());
  const [attempt, setAttempt] = useState<string | null>(c.attempt?.uuid ?? null);
  const starting = useRef<Promise<string | null> | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const outputs = LAB_MODELS[scene.model].outputs;
  const main = outputs[0]!;
  const question = c.tests.find((x) => x.key === 'answer') as { question: string; options: string[] } | undefined;
  const box = { backgroundColor: col.surface, borderColor: col.border, borderRadius: world.radius.lg };
  const label = (k: string) => t(`workbench.lab.var.${k}` as 'workbench.lab.var.length');
  const outLabel = (k: string) => t(`workbench.lab.out.${k}` as 'workbench.lab.out.period');
  const show = (k: string, v: number | undefined) => (k === 'floats' ? (v === 1 ? t('workbench.lab.yes') : t('workbench.lab.no')) : String(v ?? '—'));

  const ensure = async (): Promise<string | null> => {
    if (attempt || !c.can_build) return attempt;
    starting.current ??= request<{ data: { uuid: string } }>('POST', `/learners/${learnerUuid}/challenges/${c.uuid}/attempts`, undefined, token).then((r) => { setAttempt(r.data.uuid); return r.data.uuid; });
    return starting.current;
  };
  const update = (next: LabDesign) => {
    setDesign(next);
    setResult(null);
    if (timer.current) clearTimeout(timer.current);
    timer.current = setTimeout(() => { void ensure().then((id) => (id ? request('PUT', `/learners/${learnerUuid}/challenge-attempts/${id}`, { design: next }, token) : null)).catch(() => undefined); }, 600);
  };
  const check = async () => {
    setBusy(true);
    try {
      const id = await ensure();
      if (!id) return;
      const r = await request<{ data: ChallengeTestReply }>('POST', `/learners/${learnerUuid}/challenge-attempts/${id}/test`, { design }, token);
      celebrate(r.data.celebrate);
      setResult(r.data.result);
      setReply(r.data);
      AccessibilityInfo.announceForAccessibility(r.data.passed ? t('workbench.pass.title') : t('workbench.notyet'));
    } finally {
      setBusy(false);
    }
  };
  const current = runLab(scene.model, inputs);
  const max = Math.max(1, ...design.trials.map((tr) => runLab(scene.model, tr.inputs)[main.key] ?? 0));
  const btn = (on = false) => [styles.btn, { borderColor: col.border, backgroundColor: on ? col.accentSoft : col.surface, borderRadius: world.radius.md, minHeight: world.touchTarget }];

  return (
    <View style={{ gap: 12 }}>
      <View style={[styles.card, box]}>
        <Text style={[styles.big, { color: col.text }]} accessibilityLiveRegion="polite">{outLabel(main.key)}: {show(main.key, current[main.key])} {main.key === 'floats' ? '' : main.unit}</Text>
        {scene.variables.map((v) => (
          <View key={v.key} style={styles.row}>
            <Text style={[styles.bold, { color: col.text, flex: 1 }]}>{label(v.key)}: {inputs[v.key]} {v.unit}</Text>
            <Pressable accessibilityRole="button" accessibilityLabel={`${label(v.key)} −`} disabled={!c.can_build} onPress={() => setInputs({ ...inputs, [v.key]: Math.max(v.min, Number(((inputs[v.key] ?? v.start) - v.step).toFixed(6))) })} style={btn()}><Text style={[styles.h2, { color: col.text }]}>−</Text></Pressable>
            <Pressable accessibilityRole="button" accessibilityLabel={`${label(v.key)} +`} disabled={!c.can_build} onPress={() => setInputs({ ...inputs, [v.key]: Math.min(v.max, Number(((inputs[v.key] ?? v.start) + v.step).toFixed(6))) })} style={btn()}><Text style={[styles.h2, { color: col.text }]}>+</Text></Pressable>
          </View>
        ))}
        {c.can_build && (
          <Pressable accessibilityRole="button" onPress={() => update(addTrial(scene, design, inputs))} style={[styles.primary, { backgroundColor: col.primary, borderRadius: world.radius.md, minHeight: world.touchTarget }]}>
            <Text style={[styles.h2, { color: col.onPrimary, textAlign: 'center' }]}>▶ {t('workbench.lab.run')}</Text>
          </Pressable>
        )}
      </View>

      <View style={[styles.card, box]}>
        <Text style={[styles.h2, { color: col.text }]} accessibilityRole="header">{t('workbench.lab.results')}</Text>
        {design.trials.length === 0 ? <Text style={[styles.small, { color: col.text }]}>{t('workbench.lab.noresults')}</Text> : design.trials.map((tr, i) => {
          const out = runLab(scene.model, tr.inputs);
          return (
            <View key={i} style={[styles.row, { borderTopWidth: i ? 1 : 0, borderColor: col.border, paddingTop: 6 }]}>
              <Text style={[styles.small, { color: col.text, flex: 1 }]}>{scene.variables.map((v) => `${label(v.key)} ${tr.inputs[v.key]} ${v.unit}`).join(' · ')}</Text>
              <Text style={[styles.bold, { color: col.text }]}>{outputs.map((o) => `${show(o.key, out[o.key])}${o.key === 'floats' ? '' : ` ${o.unit}`}`).join(' · ')}</Text>
              {c.can_build && <Pressable accessibilityRole="button" accessibilityLabel={`${t('workbench.remove')} ${i + 1}`} onPress={() => update({ ...design, trials: design.trials.filter((_, k) => k !== i) })}><Text style={{ color: col.accentText }}>✕</Text></Pressable>}
            </View>
          );
        })}
        {design.trials.length > 0 && (
          <Svg width="100%" height={90} viewBox={`0 0 ${design.trials.length * 40} 100`} accessibilityLabel={outLabel(main.key)}>
            {design.trials.map((tr, i) => {
              const h = ((runLab(scene.model, tr.inputs)[main.key] ?? 0) / max) * 90;
              return <Rect key={i} x={i * 40 + 8} y={100 - h} width={24} height={h} rx={4} fill={col.accent} />;
            })}
            <Line x1={0} y1={100} x2={design.trials.length * 40} y2={100} stroke={col.border} />
          </Svg>
        )}
      </View>

      <View style={[styles.card, box]}>
        <Text style={[styles.h2, { color: col.text }]} accessibilityRole="header">{t('workbench.steps')}</Text>
        {c.steps.map((s, i) => {
          const done = labStepDone(scene, design, s.check as { key: string; min?: number } | null);
          return (
            <View key={i} style={{ gap: 4 }}>
              <Text style={[styles.bold, { color: col.text }]}>{done ? '✅' : `${i + 1}.`} {s.text}</Text>
              {s.hint !== '' && (hints.has(i) ? <Text style={[styles.small, styles.hint, { backgroundColor: col.accentSoft, color: col.text }]}>💡 {s.hint}</Text>
                : <Pressable accessibilityRole="button" onPress={() => { setHints(new Set(hints).add(i)); if (attempt) void request('POST', `/learners/${learnerUuid}/challenge-attempts/${attempt}/hint`, undefined, token).catch(() => undefined); }}>
                    <Text style={[styles.small, { color: col.accentText, textDecorationLine: 'underline', fontFamily: fontFamily.bodyBold }]}>{t('workbench.hint')}</Text>
                  </Pressable>)}
            </View>
          );
        })}
      </View>

      {question && (
        <View style={[styles.card, box]} accessibilityRole="radiogroup">
          <Text style={[styles.h2, { color: col.text }]}>{t('workbench.lab.question')}</Text>
          <Text style={[styles.bold, { color: col.text }]}>{question.question}</Text>
          {question.options.map((o, i) => (
            <Pressable key={i} accessibilityRole="radio" accessibilityState={{ checked: design.answer === i }} disabled={!c.can_build} onPress={() => update({ ...design, answer: i })} style={btn(design.answer === i)}>
              <Text style={[styles.body, { color: col.text }]}>{o}</Text>
            </Pressable>
          ))}
        </View>
      )}

      {c.can_build && (
        <Pressable accessibilityRole="button" disabled={busy || design.trials.length === 0} onPress={() => void check()} style={[styles.primary, { backgroundColor: col.primary, borderRadius: world.radius.md, opacity: busy || !design.trials.length ? 0.5 : 1, minHeight: world.touchTarget + 8 }]}>
          <Text style={[styles.h2, { color: col.onPrimary, textAlign: 'center' }]}>🔬 {t('workbench.lab.check')}</Text>
        </Pressable>
      )}
      {result && !busy && (
        <View style={[styles.card, box, { borderColor: result.passed ? '#2E9E5B' : col.border }]} accessibilityLiveRegion="polite">
          <Text style={[styles.h2, { color: col.text }]}>{result.passed ? `🎉 ${t('workbench.pass.title')}` : t('workbench.notyet')}</Text>
          {result.checks.map((x, i) => <Text key={i} style={[styles.small, { color: col.text }]}>{x.passed ? '✅' : '⚠️'} {t(x.message as 'workbench.lab.trials', x.params)}</Text>)}
          {result.passed && (reply?.next ?? c.next) && (
            <Pressable accessibilityRole="button" onPress={() => router.replace(`/build/${reply?.next ?? c.next}`)} style={[styles.primary, { backgroundColor: col.primary, borderRadius: world.radius.md }]}>
              <Text style={[styles.bold, { color: col.onPrimary, textAlign: 'center' }]}>{t('workbench.next')} →</Text>
            </Pressable>
          )}
        </View>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { gap: 10, padding: 14, borderWidth: 1 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 8 },
  btn: { borderWidth: 1, minWidth: 52, paddingHorizontal: 14, justifyContent: 'center', alignItems: 'center' },
  primary: { justifyContent: 'center', padding: 12 },
  big: { fontFamily: fontFamily.heading, fontSize: 22, textAlign: 'center' },
  h2: { fontFamily: fontFamily.heading, fontSize: 19 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  body: { fontFamily: fontFamily.body, fontSize: 15 },
  small: { fontFamily: fontFamily.body, fontSize: 13 },
  hint: { borderRadius: 12, padding: 8, overflow: 'hidden' },
});
