import { partAt, placeAt, removeAt, stepDone, toolsFor, weakSpans, type AllowedPart, type Placement, type Scene, type StepCheck, type Tool } from '@lumora/core';
import { router, useLocalSearchParams } from 'expo-router';
import { Component, lazy, Suspense, useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { AccessibilityInfo, Pressable, StyleSheet, Text, View } from 'react-native';
import { WorldScreen } from '@/components/ui';
import { CodePlayer } from '@/components/workbench/code-player';
import { DesignPlayer } from '@/components/workbench/design-player';
import { VenturePlayer } from '@/components/workbench/venture-player';
import { LabPlayer } from '@/components/workbench/lab-player';
import { MakePlayer } from '@/components/workbench/make-player';
import { View2D } from '@/components/workbench/view-2d';
import { canUse3d, MATERIAL_COLOUR } from '@/components/workbench/shared';
import { useT } from '@/i18n/use-t';
import { request, type ChallengeTestReply, type ChallengeView, type WorkbenchResult } from '@/lib/api';
import { getItem, setItem } from '@/lib/storage';
import { useSession } from '@/session/session';
import { deviceReadAloud } from '@/speech/read-aloud';
import { useLowData } from '@/theme/low-data';
import { celebrate } from '@/components/celebration';
import { fontFamily, useWorld } from '@/theme/world';

const View3D = lazy(() => import('@/components/workbench/view-3d'));
const VIEW_KEY = 'workbench.view';

/** If 3D cannot start on this phone (GL missing or failing), quietly use the simple view. */
class Fallback extends Component<{ children: ReactNode; fallback: ReactNode; onFail: () => void }, { failed: boolean }> {
  state = { failed: false };
  static getDerivedStateFromError() { return { failed: true }; }
  componentDidCatch() { this.props.onFail(); }
  render() { return this.state.failed ? this.props.fallback : this.props.children; }
}

/**
 * A Workbench challenge in the app (Sprint 9C), the same as the website:
 * part families with sizes, tap a spot, steps with live checks and free
 * hints, "Test it" on the server with plain-word results.
 */
export default function ChallengeScreen() {
  const { uuid } = useLocalSearchParams<{ uuid: string }>();
  const { world } = useWorld();
  const t = useT();
  const lowData = useLowData();
  const { learner, learnerToken, guardianToken, account } = useSession();
  const token = learnerToken ?? guardianToken;
  const locale = account?.locale ?? 'en';
  const c = world.colors;
  const [ch, setCh] = useState<ChallengeView | null>(null);
  const [missing, setMissing] = useState(false);
  const [attempt, setAttempt] = useState<string | null>(null);
  const [design, setDesign] = useState<Placement[]>([]);
  const [past, setPast] = useState<Placement[][]>([]);
  const [future, setFuture] = useState<Placement[][]>([]);
  const [tool, setTool] = useState<Tool | null>(null);
  const [removing, setRemoving] = useState(false);
  const [cursor, setCursor] = useState<{ x: number; y: number } | null>(null);
  const [result, setResult] = useState<WorkbenchResult | null>(null);
  const [reply, setReply] = useState<ChallengeTestReply | null>(null);
  const [testing, setTesting] = useState(false);
  const [hints, setHints] = useState<Set<number>>(new Set());
  const [view, setView] = useState<'3d' | '2d'>('2d');
  const saveTimer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const starting = useRef<Promise<string | null> | null>(null);

  useEffect(() => {
    void getItem(VIEW_KEY).then((v) => setView(v === '2d' || v === '3d' ? v : canUse3d(lowData.enabled) ? '3d' : '2d'));
  }, [lowData.enabled]);

  useEffect(() => {
    if (!learner || !uuid) return;
    request<{ data: ChallengeView }>('GET', `/learners/${learner.uuid}/challenges/${uuid}?lang=${locale}`, undefined, token).then((r) => {
      setCh(r.data);
      setDesign(r.data.engine === 'build' ? ((r.data.attempt?.design ?? r.data.start) as Placement[]) : []);
      setResult(r.data.attempt?.result ?? null);
      setAttempt(r.data.attempt?.uuid ?? null);
      const all = toolsFor(r.data.parts as AllowedPart[]);
      const first = all.filter((x) => x.kind === all[0]?.kind && x.material === all[0]?.material);
      setTool(first[Math.min(2, first.length - 1)] ?? null);
    }).catch(() => setMissing(true));
  }, [learner, uuid, token, locale]);

  const scene = ch?.scene as Scene | undefined;
  const tools = useMemo(() => (ch ? toolsFor(ch.parts as AllowedPart[]) : []), [ch]);
  const families = useMemo(() => {
    const seen = new Map<string, { kind: Tool['kind']; material: Tool['material'] }>();
    tools.forEach((x) => seen.set(`${x.kind}-${x.material}`, { kind: x.kind, material: x.material }));
    return [...seen.values()];
  }, [tools]);
  const sizes = useMemo(() => {
    const same = tools.filter((x) => x.kind === tool?.kind && x.material === tool?.material);
    return { lengths: [...new Set(same.map((x) => x.length))], depths: [...new Set(same.map((x) => x.depth))] };
  }, [tools, tool?.kind, tool?.material]);
  const loadTest = (ch?.tests.find((x) => x.key === 'load') as { load?: number } | undefined)?.load ?? null;
  const weak = result ? weakSpans(result.stats.spans, loadTest) : [];

  const name = (p: { kind: string; material: string; length: number; depth: number }) =>
    `${t(`workbench.kind.${p.kind}` as 'workbench.kind.beam')} (${t(`workbench.material.${p.material}` as 'workbench.material.wood')}${p.kind === 'beam' ? `, ${t('workbench.size.long', { n: p.length })}` : p.kind === 'pier' ? `, ${t('workbench.size.high', { n: p.length })}` : ''}${p.depth === 2 ? `, ${t('workbench.size.deep')}` : ''})`;

  const ensureAttempt = useCallback(async (): Promise<string | null> => {
    if (attempt || !ch?.can_build || !learner) return attempt;
    starting.current ??= request<{ data: { uuid: string } }>('POST', `/learners/${learner.uuid}/challenges/${ch.uuid}/attempts`, undefined, token).then((r) => {
      setAttempt(r.data.uuid);
      return r.data.uuid;
    });
    return starting.current;
  }, [attempt, ch, learner, token]);

  const say = (text: string) => AccessibilityInfo.announceForAccessibility(text);
  const commit = (next: Placement[], message: string) => {
    setPast((p) => [...p.slice(-49), design]);
    setFuture([]);
    setDesign(next);
    setResult(null);
    setReply(null);
    say(message);
    if (saveTimer.current) clearTimeout(saveTimer.current);
    saveTimer.current = setTimeout(() => {
      void ensureAttempt().then((id) => (id && learner ? request('PUT', `/learners/${learner.uuid}/challenge-attempts/${id}`, { design: next }, token) : null)).catch(() => undefined);
    }, 800);
  };

  const onCell = (x: number, y: number) => {
    if (!scene || !ch?.can_build) return;
    setCursor({ x, y });
    const at = partAt(design, x, y);
    if (removing) {
      if (at >= 0) commit(removeAt(design, x, y), t('workbench.removed', { part: name(design[at]!) }));
      return;
    }
    if (!tool) return;
    const next = placeAt(scene, design, tool, x, y);
    if (next) commit(next, t('workbench.placed', { part: name(tool) }));
    else say(t('workbench.nofit'));
  };

  const test = async () => {
    if (!learner) return;
    setTesting(true);
    setReply(null);
    try {
      const id = await ensureAttempt();
      if (!id) return;
      const started = Date.now();
      const r = await request<{ data: ChallengeTestReply }>('POST', `/learners/${learner.uuid}/challenge-attempts/${id}/test`, { design }, token);
      celebrate(r.data.celebrate);
      await new Promise((res) => setTimeout(res, Math.max(0, 1200 - (Date.now() - started))));
      setResult(r.data.result);
      setReply(r.data);
      say(r.data.passed ? t('workbench.pass.title') : t('workbench.notyet'));
    } catch {
      say(t('workbench.notyet'));
    } finally {
      setTesting(false);
    }
  };

  const switchView = (v: '3d' | '2d') => { setView(v); void setItem(VIEW_KEY, v); };
  const box = { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg };
  if (missing) return <WorldScreen><Text style={[styles.bold, { color: c.text }]}>{t('workbench.locked')}</Text></WorldScreen>;
  if (!ch || !scene) return <WorldScreen><Text style={{ color: c.text }}>…</Text></WorldScreen>;
  if ((ch.engine === 'lab' || ch.engine === 'make' || ch.engine === 'code' || ch.engine === 'design' || ch.engine === 'venture') && learner) {
    return (
      <WorldScreen>
        <Pressable accessibilityRole="link" onPress={() => (router.canGoBack() ? router.back() : router.replace(ch.skill.key === 'competitions' ? '/competitions' : '/build'))} style={{ minHeight: 40, justifyContent: 'center' }}>
          <Text style={[styles.bold, { color: c.accentText }]}>← {ch.skill.icon} {ch.skill.name}</Text>
        </Pressable>
        <Text style={[styles.h1, { color: c.text }]} accessibilityRole="header">{ch.title}</Text>
        <Text style={[styles.body, { color: c.textMuted }]}>{ch.brief}</Text>
        {!ch.can_build && <Text style={[styles.card, box, styles.bold, { color: c.text }]}>{t('workbench.lookonly', { name: learner.first_name })}</Text>}
        {ch.engine === 'lab' ? <LabPlayer c={ch} learnerUuid={learner.uuid} token={token} /> : ch.engine === 'code' ? <CodePlayer c={ch} learnerUuid={learner.uuid} token={token} /> : ch.engine === 'design' ? <DesignPlayer c={ch} learnerUuid={learner.uuid} token={token} /> : ch.engine === 'venture' ? <VenturePlayer c={ch} learnerUuid={learner.uuid} token={token} /> : <MakePlayer c={ch} learnerUuid={learner.uuid} token={token} locale={locale} />}
      </WorldScreen>
    );
  }
  const viewProps = { scene, design, cursor, tool, weak, testing, onCell, label: ch.title };
  const pill = (on: boolean) => [styles.pill, { borderColor: on ? c.text : c.border, backgroundColor: on ? c.accentSoft : c.surface, borderRadius: world.radius.md, minHeight: world.touchTarget }];

  return (
    <WorldScreen>
      <Pressable accessibilityRole="link" onPress={() => (router.canGoBack() ? router.back() : router.replace('/build'))} style={{ minHeight: 40, justifyContent: 'center' }}>
        <Text style={[styles.bold, { color: c.accentText }]}>← {ch.skill.icon} {ch.skill.name}</Text>
      </Pressable>
      <Text style={[styles.h1, { color: c.text }]} accessibilityRole="header">{ch.title}</Text>
      <Text style={[styles.body, { color: c.textMuted }]}>{ch.brief}</Text>
      <Pressable accessibilityRole="button" onPress={() => void deviceReadAloud.speak(`${ch.title}. ${ch.brief}`, { language: locale })} style={[pill(false), { alignSelf: 'flex-start' }]}>
        <Text style={[styles.bold, { color: c.text }]}>🔊 {t('careers.listen')}</Text>
      </Pressable>
      {!ch.can_build && <Text style={[styles.card, box, styles.bold, { color: c.text }]}>{t('workbench.lookonly', { name: learner?.first_name ?? '' })}</Text>}

      <View style={styles.wrap}>
        {(['3d', '2d'] as const).map((v) => (
          <Pressable key={v} accessibilityRole="radio" accessibilityState={{ checked: view === v }} onPress={() => switchView(v)} style={pill(view === v)}>
            <Text style={[styles.small, styles.boldText, { color: c.text }]}>{v === '3d' ? t('workbench.view3d') : t('workbench.view2d')}</Text>
          </Pressable>
        ))}
        <Pressable accessibilityRole="button" disabled={!past.length} onPress={() => { setFuture((f) => [design, ...f]); setDesign(past[past.length - 1]!); setPast(past.slice(0, -1)); setResult(null); }} style={[pill(false), { opacity: past.length ? 1 : 0.4 }]}>
          <Text style={[styles.small, styles.boldText, { color: c.text }]}>↶ {t('workbench.undo')}</Text>
        </Pressable>
        <Pressable accessibilityRole="button" disabled={!future.length} onPress={() => { setPast((p) => [...p, design]); setDesign(future[0]!); setFuture(future.slice(1)); setResult(null); }} style={[pill(false), { opacity: future.length ? 1 : 0.4 }]}>
          <Text style={[styles.small, styles.boldText, { color: c.text }]}>↷ {t('workbench.redo')}</Text>
        </Pressable>
      </View>

      <View style={[styles.stage, box]}>
        {view === '3d'
          ? <Fallback fallback={<View2D {...viewProps} />} onFail={() => switchView('2d')}><Suspense fallback={<View2D {...viewProps} />}><View3D {...viewProps} /></Suspense></Fallback>
          : <View2D {...viewProps} />}
      </View>

      {ch.can_build && (
        <View style={{ gap: 8 }}>
          <Text style={[styles.h2, { color: c.text }]} accessibilityRole="header">{t('workbench.parts')}</Text>
          <View style={styles.wrap}>
            {families.map((f) => {
              const on = !removing && tool?.kind === f.kind && tool.material === f.material;
              return (
                <Pressable key={`${f.kind}-${f.material}`} accessibilityRole="button" accessibilityState={{ selected: on }} onPress={() => {
                  setRemoving(false);
                  const same = tools.filter((x) => x.kind === f.kind && x.material === f.material);
                  setTool(same.find((x) => tool && x.length === tool.length && x.depth === tool.depth) ?? same[Math.min(2, same.length - 1)] ?? null);
                }} style={pill(on)}>
                  <View style={{ backgroundColor: MATERIAL_COLOUR[f.material], width: f.kind === 'beam' ? 22 : 10, height: f.kind === 'pier' ? 20 : 10, borderRadius: 2 }} />
                  <Text style={[styles.small, styles.boldText, { color: c.text }]}>{t(`workbench.kind.${f.kind}` as 'workbench.kind.beam')} · {t(`workbench.material.${f.material}` as 'workbench.material.wood')}</Text>
                </Pressable>
              );
            })}
            <Pressable accessibilityRole="button" accessibilityState={{ selected: removing }} onPress={() => setRemoving(!removing)} style={pill(removing)}>
              <Text style={[styles.small, styles.boldText, { color: c.text }]}>🧽 {t('workbench.remove')}</Text>
            </Pressable>
          </View>
          {tool && !removing && sizes.lengths.length > 1 && (
            <View style={styles.wrap}>
              {sizes.lengths.map((n) => (
                <Pressable key={n} accessibilityRole="radio" accessibilityState={{ checked: tool.length === n }} onPress={() => setTool({ ...tool, length: n })} style={pill(tool.length === n)}>
                  <Text style={[styles.small, styles.boldText, { color: c.text }]}>{tool.kind === 'pier' ? t('workbench.size.high', { n }) : t('workbench.size.long', { n })}</Text>
                </Pressable>
              ))}
              {sizes.depths.includes(2) && (
                <Pressable accessibilityRole="checkbox" accessibilityState={{ checked: tool.depth === 2 }} onPress={() => setTool({ ...tool, depth: tool.depth === 2 ? 1 : 2 })} style={pill(tool.depth === 2)}>
                  <Text style={[styles.small, styles.boldText, { color: c.text }]}>{t('workbench.size.deep')}</Text>
                </Pressable>
              )}
            </View>
          )}
          {removing && <Text style={[styles.small, { color: c.text }]}>{t('workbench.removing')}</Text>}
        </View>
      )}

      <View style={[styles.card, box]}>
        <Text style={[styles.h2, { color: c.text }]} accessibilityRole="header">{t('workbench.steps')}</Text>
        {ch.steps.map((s, i) => {
          const done = stepDone(scene, design, s.check as StepCheck | null);
          return (
            <View key={i} style={{ gap: 4 }}>
              <Text style={[styles.bold, { color: c.text }]} accessibilityLabel={`${i + 1}. ${s.text}${done ? ' ✓' : ''}`}>{done ? '✅' : `${i + 1}.`} {s.text}</Text>
              {s.hint !== '' && (hints.has(i)
                ? <Text style={[styles.small, styles.hint, { backgroundColor: c.accentSoft, color: c.text }]}>💡 {s.hint}</Text>
                : <Pressable accessibilityRole="button" onPress={() => { setHints(new Set(hints).add(i)); if (attempt && learner) void request('POST', `/learners/${learner.uuid}/challenge-attempts/${attempt}/hint`, undefined, token).catch(() => undefined); }}>
                    <Text style={[styles.small, styles.boldText, { color: c.accentText, textDecorationLine: 'underline' }]}>{t('workbench.hint')}</Text>
                  </Pressable>)}
            </View>
          );
        })}
      </View>

      {ch.can_build && (
        <Pressable accessibilityRole="button" disabled={testing || design.length === 0} onPress={() => void test()}
          style={[styles.test, { backgroundColor: c.primary, borderRadius: world.radius.md, opacity: testing || design.length === 0 ? 0.5 : 1, minHeight: world.touchTarget + 8 }]}>
          <Text style={[styles.h2, { color: c.onPrimary, textAlign: 'center' }]}>{testing ? t('workbench.testing') : `🧪 ${t('workbench.test')}`}</Text>
        </Pressable>
      )}

      {result && !testing && (
        <View style={[styles.card, box, { borderColor: result.passed ? '#2E9E5B' : c.border }]} accessibilityLiveRegion="polite">
          <Text style={[styles.h2, { color: c.text }]}>{result.passed ? `🎉 ${t('workbench.pass.title')}` : t('workbench.notyet')}</Text>
          {result.passed && <Text style={[styles.body, { color: c.text }]}>{t('workbench.pass.body')}</Text>}
          {result.checks.map((x, i) => <Text key={i} style={[styles.small, { color: c.text }]}>{x.passed ? '✅' : '⚠️'} {t(x.message as 'workbench.check.load', x.params)}</Text>)}
          {result.passed && (reply?.next ?? ch.next) && (
            <Pressable accessibilityRole="button" onPress={() => router.replace(`/build/${reply?.next ?? ch.next}`)} style={[styles.test, { backgroundColor: c.primary, borderRadius: world.radius.md }]}>
              <Text style={[styles.bold, { color: c.onPrimary, textAlign: 'center' }]}>{t('workbench.next')} →</Text>
            </Pressable>
          )}
        </View>
      )}

      <View style={[styles.card, box]}>
        <Text style={[styles.bold, { color: c.text }]}>{t('workbench.list')} ({design.length})</Text>
        {design.length === 0 ? <Text style={[styles.small, { color: c.text }]}>{t('workbench.empty')}</Text> : design.map((p, i) => (
          <View key={i} style={styles.listRow}>
            <Text style={[styles.small, { color: c.text, flex: 1 }]}>{name(p)} · {t('workbench.cursor', { x: p.x + 1, y: p.y + 1 })}</Text>
            {ch.can_build && (
              <Pressable accessibilityRole="button" accessibilityLabel={`${t('workbench.remove')} ${name(p)}`} onPress={() => commit(design.filter((_, k) => k !== i), t('workbench.removed', { part: name(p) }))}>
                <Text style={[styles.small, styles.boldText, { color: c.accentText, textDecorationLine: 'underline' }]}>{t('workbench.remove')}</Text>
              </Pressable>
            )}
          </View>
        ))}
      </View>
    </WorldScreen>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading, fontSize: 26 },
  h2: { fontFamily: fontFamily.heading, fontSize: 19 },
  body: { fontFamily: fontFamily.body, fontSize: 15 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  boldText: { fontFamily: fontFamily.bodyBold },
  small: { fontFamily: fontFamily.body, fontSize: 13 },
  card: { gap: 10, padding: 14, borderWidth: 1 },
  wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  pill: { flexDirection: 'row', alignItems: 'center', gap: 8, paddingHorizontal: 12, borderWidth: 1 },
  stage: { overflow: 'hidden', borderWidth: 1 },
  hint: { borderRadius: 12, padding: 8, overflow: 'hidden' },
  test: { justifyContent: 'center', padding: 12 },
  listRow: { flexDirection: 'row', alignItems: 'center', gap: 8 },
});
