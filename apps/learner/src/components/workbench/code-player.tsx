import { runCode, type CodeRun, type CodeScene, type RobotWorld } from '@lumora/core';
import { router } from 'expo-router';
import { useEffect, useRef, useState } from 'react';
import { Platform, Pressable, ScrollView, StyleSheet, Text, TextInput, View } from 'react-native';
import Svg, { Circle, G, Path, Rect, Text as SvgText } from 'react-native-svg';
import { celebrate } from '@/components/celebration';
import { useT } from '@/i18n/use-t';
import { request, type ChallengeTestReply, type ChallengeView, type WorkbenchResult } from '@/lib/api';
import { fontFamily, useWorld } from '@/theme/world';

const ROBOT_SNIPPETS = ['move()', 'turn_left()', 'turn_right()', 'paint()', 'repeat (4) {\n  \n}', 'while (not wall_ahead()) {\n  \n}', 'if (wall_ahead()) {\n  \n} else {\n  \n}'];
const OUTPUT_SNIPPETS = ['say("Hello")', 'let i = 1', 'i += 1', 'while (i <= 5) {\n  \n}', 'if (i % 2 == 0) {\n  \n} else {\n  \n}', 'function name(x) {\n  return x\n}'];
const mono = Platform.select({ ios: 'Menlo', default: 'monospace' });

/** Code lab player in the app (Sprint 19A), the same as the website: editor and tap palette, Run on the phone, Check on the server. */
export function CodePlayer({ c, learnerUuid, token }: { c: ChallengeView; learnerUuid: string; token: string | null }) {
  const t = useT();
  const { world } = useWorld();
  const col = world.colors;
  const scene = c.scene as unknown as CodeScene;
  const robotWorlds = scene.kind === 'robot' ? (scene.worlds ?? []) : [];
  const [code, setCode] = useState<string>(() => String((c.attempt?.design as { code?: string } | undefined)?.code ?? (c.start as { code?: string } | null)?.code ?? ''));
  const [sel, setSel] = useState({ start: code.length, end: code.length });
  const [runs, setRuns] = useState<CodeRun[] | null>(null);
  const [shown, setShown] = useState(0);
  const [frame, setFrame] = useState<number | null>(null);
  const [result, setResult] = useState<WorkbenchResult | null>(c.attempt?.result ?? null);
  const [reply, setReply] = useState<ChallengeTestReply | null>(null);
  const [busy, setBusy] = useState(false);
  const [hints, setHints] = useState<Set<number>>(new Set());
  const [attempt, setAttempt] = useState<string | null>(c.attempt?.uuid ?? null);
  const starting = useRef<Promise<string | null> | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const base = `/learners/${learnerUuid}`;

  const ensure = async (): Promise<string | null> => {
    if (attempt || !c.can_build) return attempt;
    starting.current ??= request<{ data: { uuid: string } }>('POST', `${base}/challenges/${c.uuid}/attempts`, {}, token).then((r) => { setAttempt(r.data.uuid); return r.data.uuid; });
    return starting.current;
  };
  const update = (next: string) => {
    setCode(next);
    setResult(null);
    setRuns(null);
    if (timer.current) clearTimeout(timer.current);
    timer.current = setTimeout(() => { void ensure().then((id) => (id ? request('PUT', `${base}/challenge-attempts/${id}`, { design: { code: next } }, token) : null)).catch(() => undefined); }, 600);
  };
  useEffect(() => () => { if (timer.current) clearTimeout(timer.current); }, []);
  useEffect(() => {
    if (frame === null || !runs) return;
    const path = runs[shown]?.robot?.path ?? [];
    if (frame >= path.length - 1) return;
    const id = setTimeout(() => setFrame(frame + 1), 250);
    return () => clearTimeout(id);
  }, [frame, runs, shown]);

  const run = () => { setRuns(robotWorlds.length > 0 ? robotWorlds.map((rw) => runCode(code, rw)) : [runCode(code)]); setShown(0); setFrame(0); };
  const insert = (snippet: string) => {
    const before = code.slice(0, sel.start);
    const prefix = before === '' || before.endsWith('\n') ? '' : '\n';
    const next = `${before}${prefix}${snippet}\n${code.slice(sel.end)}`;
    const pos = (before + prefix + snippet).length + 1;
    setSel({ start: pos, end: pos });
    update(next);
  };
  const check = async () => {
    setBusy(true);
    try {
      const id = await ensure();
      if (!id) return;
      const r = await request<{ data: ChallengeTestReply }>('POST', `${base}/challenge-attempts/${id}/test`, { design: { code } }, token);
      celebrate(r.data.celebrate);
      setResult(r.data.result);
      setReply(r.data);
      run();
    } finally {
      setBusy(false);
    }
  };
  const current = runs?.[shown];
  const box = [styles.card, { backgroundColor: col.surface, borderColor: col.border, borderRadius: world.radius.lg }];

  return (
    <View style={{ gap: 12 }}>
      <View style={box}>
        <Text style={[styles.h2, { color: col.text }]}>{t('code.editor')}</Text>
        <TextInput value={code} onChangeText={update} onSelectionChange={(e) => setSel(e.nativeEvent.selection)} multiline editable={c.can_build} autoCapitalize="none" autoCorrect={false} spellCheck={false}
          accessibilityLabel={t('code.editor')} style={[styles.editor, { borderColor: col.border, color: '#17202D', fontFamily: mono }]} textAlignVertical="top" />
        {c.can_build && (
          <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 6 }} accessibilityLabel={t('code.palette')}>
            {(scene.kind === 'robot' ? ROBOT_SNIPPETS : OUTPUT_SNIPPETS).map((s) => (
              <Pressable key={s} accessibilityRole="button" onPress={() => insert(s)} style={[styles.chip, { borderColor: col.border, backgroundColor: col.backgroundAlt }]}>
                <Text style={{ fontFamily: mono, fontSize: 13, color: col.text }}>{s.split('\n')[0]}</Text>
              </Pressable>
            ))}
          </ScrollView>
        )}
        <View style={styles.row}>
          <Pressable accessibilityRole="button" onPress={run} style={[styles.btn, { backgroundColor: col.accent }]}><Text style={[styles.bold, { color: '#FFFFFF' }]}>▶ {t('code.run')}</Text></Pressable>
        </View>
        {current?.error && <Text accessibilityRole="alert" style={[styles.bold, styles.error]}>⚠️ {t('code.line', { n: current.error.line, message: current.error.message })}</Text>}
        {runs && !runs.some((r) => r.error) && <Text style={[styles.bold, { color: '#027A48' }]}>✓ {t('code.ranOk')}</Text>}
      </View>
      {robotWorlds.length > 0 ? (
        <View style={box}>
          {robotWorlds.length > 1 && (
            <View style={styles.row}>{robotWorlds.map((_, i) => (
              <Pressable key={i} accessibilityRole="button" accessibilityState={{ selected: shown === i }} onPress={() => { setShown(i); setFrame(0); }} style={[styles.chip, { borderColor: shown === i ? col.primary : col.border, backgroundColor: shown === i ? col.accentSoft : 'transparent' }]}>
                <Text style={[styles.small, { color: col.text }]}>{t('code.world', { n: i + 1 })}</Text>
              </Pressable>
            ))}</View>
          )}
          <RobotGrid world={robotWorlds[shown]} run={current} frame={frame} primary={col.primary} accent={col.accent} painted={(c.tests.find((x) => x.key === 'painted') as { cells: [number, number][] } | undefined)?.cells ?? []} />
        </View>
      ) : (
        <View style={box} accessibilityLiveRegion="polite">
          <Text style={[styles.h2, { color: col.text }]}>{t('code.output')}</Text>
          <Text style={[styles.console, { fontFamily: mono }]}>{current ? (current.output.length ? current.output.join('\n') : t('code.empty')) : '…'}</Text>
        </View>
      )}
      <View style={box}>
        <Text style={[styles.h2, { color: col.text }]}>{t('workbench.steps')}</Text>
        {c.steps.map((s, i) => (
          <View key={i} style={{ gap: 4 }}>
            <Text style={[styles.bold, { color: col.text }]}>{i + 1}. {s.text}</Text>
            {!!s.hint && (hints.has(i) ? <Text style={[styles.small, styles.hint, { backgroundColor: col.accentSoft, color: col.text }]}>💡 {s.hint}</Text>
              : <Pressable accessibilityRole="button" onPress={() => { setHints(new Set(hints).add(i)); if (attempt) request('POST', `${base}/challenge-attempts/${attempt}/hint`, {}, token).catch(() => undefined); }}><Text style={[styles.link, { color: col.accentText }]}>{t('workbench.hint')}</Text></Pressable>)}
          </View>
        ))}
      </View>
      {c.can_build && (
        <Pressable accessibilityRole="button" disabled={busy || code.trim() === ''} onPress={() => void check()} style={[styles.btn, { backgroundColor: col.primary, opacity: busy || code.trim() === '' ? 0.5 : 1, minHeight: world.touchTarget + 8 }]}>
          <Text style={[styles.h2, { color: col.onPrimary }]}>✅ {t('code.test')}</Text>
        </Pressable>
      )}
      {result && !busy && (
        <View style={[...box, { borderColor: result.passed ? '#2E9E5B' : col.border }]} accessibilityLiveRegion="polite">
          <Text style={[styles.h2, { color: col.text }]}>{result.passed ? `🎉 ${t('workbench.pass.title')}` : t('workbench.notyet')}</Text>
          {result.checks.map((ch, i) => <Text key={i} style={[styles.small, { color: col.text }]}>{ch.passed ? '✅' : '⚠️'} {ch.message}</Text>)}
          {result.passed && !!(reply?.next ?? c.next) && (
            <Pressable accessibilityRole="button" onPress={() => router.replace(`/build/${reply?.next ?? c.next}`)} style={[styles.btn, { backgroundColor: col.primary }]}><Text style={[styles.bold, { color: col.onPrimary }]}>{t('workbench.next')} →</Text></Pressable>
          )}
        </View>
      )}
    </View>
  );
}

function RobotGrid({ world, run, frame, primary, accent, painted }: { world: RobotWorld; run?: CodeRun; frame: number | null; primary: string; accent: string; painted: [number, number][] }) {
  const size = 50;
  const path = run?.robot?.path ?? [[world.start.x, world.start.y]];
  const at = path[Math.min(frame ?? path.length - 1, path.length - 1)];
  const dir = frame !== null && frame < path.length - 1 ? world.start.dir : (run?.robot?.dir ?? world.start.dir);
  const walls = new Set((world.walls ?? []).map(([x, y]) => `${x},${y}`));
  const target = new Set(painted.map(([x, y]) => `${x},${y}`));
  const visible = new Set(path.slice(0, (frame ?? path.length - 1) + 1).map(([x, y]) => `${x},${y}`));
  const rot = { N: -90, E: 0, S: 90, W: 180 }[dir];
  const cells = [];
  for (let y = 0; y < world.height; y++) {
    for (let x = 0; x < world.width; x++) {
      const k = `${x},${y}`;
      const p = run?.painted[k] && visible.has(k) ? run.painted[k] : null;
      cells.push(
        <G key={k}>
          <Rect x={x * size + 1} y={y * size + 1} width={size - 2} height={size - 2} rx={6} fill={walls.has(k) ? '#475467' : p ? ({ yellow: '#FDE68A', blue: '#BFDBFE', red: '#FECACA', green: '#BBF7D0' }[p] ?? '#FDE68A') : '#F8FAFC'} stroke={target.has(k) ? accent : '#E3E7EE'} strokeWidth={target.has(k) ? 3 : 1} strokeDasharray={target.has(k) ? '5 4' : undefined} />
          {world.goal && world.goal.x === x && world.goal.y === y && <SvgText x={x * size + size / 2} y={y * size + size / 2 + 8} textAnchor="middle" fontSize={24}>★</SvgText>}
        </G>,
      );
    }
  }
  return (
    <Svg width="100%" height={undefined} style={{ aspectRatio: world.width / world.height }} viewBox={`0 0 ${world.width * size} ${world.height * size}`} accessibilityLabel={`Robot at ${at[0]}, ${at[1]}`}>
      {cells}
      <G transform={`translate(${at[0] * size + size / 2} ${at[1] * size + size / 2}) rotate(${rot})`}>
        <Circle r={size * 0.32} fill={primary} />
        <Path d={`M ${size * 0.1} ${-size * 0.14} L ${size * 0.32} 0 L ${size * 0.1} ${size * 0.14} Z`} fill="#FFFFFF" />
      </G>
    </Svg>
  );
}

const styles = StyleSheet.create({
  card: { borderWidth: 1, padding: 14, gap: 8 },
  h2: { fontFamily: fontFamily.heading, fontSize: 19 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  small: { fontFamily: fontFamily.body, fontSize: 13 },
  link: { fontFamily: fontFamily.bodyBold, fontSize: 13, textDecorationLine: 'underline' },
  editor: { borderWidth: 1, borderRadius: 12, padding: 10, minHeight: 180, fontSize: 14, lineHeight: 20, backgroundColor: '#FFFFFF' },
  chip: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 8 },
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  btn: { borderRadius: 999, paddingHorizontal: 18, paddingVertical: 10, alignItems: 'center', justifyContent: 'center' },
  error: { backgroundColor: '#FEF3F2', color: '#912018', padding: 10, borderRadius: 12 },
  console: { backgroundColor: '#101828', color: '#A6F4C5', padding: 12, borderRadius: 12, minHeight: 80, fontSize: 14 },
  hint: { padding: 8, borderRadius: 10 },
});
