import { checkDesign, DESIGN_ICONS, DESIGN_SWATCHES, wrapText, type DesignDoc, type DesignElement, type DesignRole, type DesignScene, type DesignTest } from '@lumora/core';
import { router } from 'expo-router';
import { useEffect, useMemo, useRef, useState } from 'react';
import { PanResponder, Pressable, ScrollView, StyleSheet, Text, TextInput, View, type LayoutChangeEvent } from 'react-native';
import Svg, { Ellipse, G, Line, Rect, Text as SvgText, TSpan } from 'react-native-svg';
import { celebrate } from '@/components/celebration';
import { useT } from '@/i18n/use-t';
import { request, type ChallengeTestReply, type ChallengeView, type WorkbenchResult } from '@/lib/api';
import { fontFamily, useWorld } from '@/theme/world';

const SNAP = 4;
const snap = (v: number) => Math.round(v / SNAP) * SNAP;
let seq = 0;
const newId = () => `e${Date.now().toString(36)}${(seq++).toString(36)}`;

/** Draws a design (also used read-only in the portfolio), the same as the website. */
export function DesignView({ artboard, doc, selected, flagged, guides }: { artboard: { w: number; h: number }; doc: DesignDoc; selected?: string | null; flagged?: Set<string>; guides?: number[] }) {
  return (
    <Svg width="100%" height={undefined} style={{ aspectRatio: artboard.w / artboard.h }} viewBox={`0 0 ${artboard.w} ${artboard.h}`}>
      <Rect x={0} y={0} width={artboard.w} height={artboard.h} fill={doc.background} />
      {doc.elements.map((e) => (
        <G key={e.id}>
          {e.type === 'rect' && <Rect x={e.x} y={e.y} width={e.w} height={e.h} rx={8} fill={e.fill} />}
          {e.type === 'ellipse' && <Ellipse cx={e.x + e.w / 2} cy={e.y + e.h / 2} rx={e.w / 2} ry={e.h / 2} fill={e.fill} />}
          {e.type === 'icon' && <SvgText x={e.x + e.w / 2} y={e.y + e.h * 0.8} fontSize={Math.min(e.w, e.h) * 0.85} textAnchor="middle">{e.icon ?? '⭐'}</SvgText>}
          {e.type === 'text' && (
            <SvgText x={e.align === 'center' ? e.x + e.w / 2 : e.x} y={e.y + (e.size ?? 16)} fontSize={e.size ?? 16} fontWeight={e.bold ? '800' : '500'} fill={e.fill} textAnchor={e.align === 'center' ? 'middle' : 'start'}>
              {wrapText(e.text ?? '', e.size ?? 16, e.w).map((l, i) => <TSpan key={i} x={e.align === 'center' ? e.x + e.w / 2 : e.x} dy={i === 0 ? 0 : (e.size ?? 16) * 1.2}>{l}</TSpan>)}
            </SvgText>
          )}
          {(selected === e.id || flagged?.has(e.id)) && <Rect x={e.x - 3} y={e.y - 3} width={e.w + 6} height={e.h + 6} fill="none" stroke={flagged?.has(e.id) ? '#D92D20' : '#2E86AB'} strokeWidth={3} strokeDasharray={flagged?.has(e.id) ? '8 5' : undefined} />}
        </G>
      ))}
      {(guides ?? []).map((x) => <Line key={x} x1={x} y1={0} x2={x} y2={artboard.h} stroke="#E4572E" strokeWidth={1.5} strokeDasharray="6 4" />)}
    </Svg>
  );
}

/** Design canvas in the app (Sprint 19B): tap to select, drag to move (snapping and guides), live checks, Check on the server. */
export function DesignPlayer({ c, learnerUuid, token }: { c: ChallengeView; learnerUuid: string; token: string | null }) {
  const t = useT();
  const { world } = useWorld();
  const col = world.colors;
  const scene = c.scene as unknown as DesignScene;
  const tests = c.tests as unknown as DesignTest[];
  const { w: W, h: H } = scene.artboard;
  const [doc, setDoc] = useState<DesignDoc>(() => (c.attempt?.design ?? c.start ?? { background: '#ffffff', elements: [] }) as unknown as DesignDoc);
  const [sel, setSel] = useState<string | null>(null);
  const [guides, setGuides] = useState<number[]>([]);
  const [result, setResult] = useState<WorkbenchResult | null>(c.attempt?.result ?? null);
  const [reply, setReply] = useState<ChallengeTestReply | null>(null);
  const [busy, setBusy] = useState(false);
  const [hints, setHints] = useState<Set<number>>(new Set());
  const [attempt, setAttempt] = useState<string | null>(c.attempt?.uuid ?? null);
  const [scale, setScale] = useState(1);
  const starting = useRef<Promise<string | null> | null>(null);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const live = useMemo(() => checkDesign(scene, doc, tests), [scene, doc, tests]);
  const flagged = new Set(live.checks.flatMap((x) => (x.passed ? [] : (x.ids ?? []))));
  const el = doc.elements.find((e) => e.id === sel) ?? null;
  const base = `/learners/${learnerUuid}`;
  const state = useRef({ doc, scale, drag: null as { id: string; ox: number; oy: number } | null });
  state.current.doc = doc;
  state.current.scale = scale;

  const ensure = async (): Promise<string | null> => {
    if (attempt || !c.can_build) return attempt;
    starting.current ??= request<{ data: { uuid: string } }>('POST', `${base}/challenges/${c.uuid}/attempts`, {}, token).then((r) => { setAttempt(r.data.uuid); return r.data.uuid; });
    return starting.current;
  };
  const save = (next: DesignDoc) => {
    if (timer.current) clearTimeout(timer.current);
    timer.current = setTimeout(() => { void ensure().then((id) => (id ? request('PUT', `${base}/challenge-attempts/${id}`, { design: next }, token) : null)).catch(() => undefined); }, 700);
  };
  const update = (next: DesignDoc) => { if (!c.can_build) return; setDoc(next); setResult(null); save(next); };
  useEffect(() => () => { if (timer.current) clearTimeout(timer.current); }, []);
  const patch = (id: string, p: Partial<DesignElement>) => update({ ...doc, elements: doc.elements.map((e) => (e.id === id ? { ...e, ...p } : e)) });
  const add = (e: Omit<DesignElement, 'id'>) => { if (doc.elements.length >= 40) return; const id = newId(); update({ ...doc, elements: [...doc.elements, { ...e, id }] }); setSel(id); };
  const layer = (dir: -1 | 1) => {
    if (!el) return;
    const i = doc.elements.indexOf(el);
    const j = i + dir;
    if (j < 0 || j >= doc.elements.length) return;
    const list = [...doc.elements];
    [list[i], list[j]] = [list[j] as DesignElement, list[i] as DesignElement];
    update({ ...doc, elements: list });
  };

  const pan = useMemo(() => PanResponder.create({
    onStartShouldSetPanResponder: () => c.can_build,
    onMoveShouldSetPanResponder: () => c.can_build,
    onPanResponderGrant: (e) => {
      const s = state.current;
      const x = e.nativeEvent.locationX / s.scale;
      const y = e.nativeEvent.locationY / s.scale;
      const hit = [...s.doc.elements].reverse().find((o) => x >= o.x && x <= o.x + o.w && y >= o.y && y <= o.y + o.h);
      setSel(hit?.id ?? null);
      s.drag = hit ? { id: hit.id, ox: x - hit.x, oy: y - hit.y } : null;
    },
    onPanResponderMove: (e) => {
      const s = state.current;
      const d = s.drag;
      if (!d) return;
      const me = s.doc.elements.find((o) => o.id === d.id);
      if (!me) return;
      let nx = snap(e.nativeEvent.locationX / s.scale - d.ox);
      const ny = snap(e.nativeEvent.locationY / s.scale - d.oy);
      const lines: number[] = [];
      for (const o of s.doc.elements) {
        if (o.id === me.id) continue;
        for (const [mine, theirs] of [[nx, o.x], [nx + me.w / 2, o.x + o.w / 2]] as [number, number][]) {
          if (Math.abs(mine - theirs) <= 6) { nx += theirs - mine; lines.push(theirs); }
        }
      }
      setGuides(lines.slice(0, 2));
      setDoc({ ...s.doc, elements: s.doc.elements.map((o) => (o.id === me.id ? { ...o, x: nx, y: ny } : o)) });
    },
    onPanResponderRelease: () => { if (state.current.drag) { state.current.drag = null; setGuides([]); setResult(null); save(state.current.doc); } },
    onPanResponderTerminate: () => { state.current.drag = null; setGuides([]); },
  }), []); // eslint-disable-line react-hooks/exhaustive-deps

  const check = async () => {
    setBusy(true);
    try {
      const id = await ensure();
      if (!id) return;
      const r = await request<{ data: ChallengeTestReply }>('POST', `${base}/challenge-attempts/${id}/test`, { design: doc }, token);
      celebrate(r.data.celebrate);
      setResult(r.data.result);
      setReply(r.data);
    } finally {
      setBusy(false);
    }
  };
  const box = [styles.card, { backgroundColor: col.surface, borderColor: col.border, borderRadius: world.radius.lg }];
  const pill = (label: string, onPress: () => void, key?: string, on = false) => (
    <Pressable key={key ?? label} accessibilityRole="button" accessibilityState={{ selected: on }} onPress={onPress} style={[styles.pill, { borderColor: on ? col.text : col.border, backgroundColor: on ? col.accentSoft : col.surface }]}>
      <Text style={[styles.small, { color: col.text, fontFamily: fontFamily.bodyBold }]}>{label}</Text>
    </Pressable>
  );
  const swatches = (value: string, on: (v: string) => void) => (
    <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }}>
      {DESIGN_SWATCHES.map((s) => (
        <Pressable key={s} accessibilityRole="button" accessibilityLabel={s} accessibilityState={{ selected: value.toLowerCase() === s }} onPress={() => on(s)}
          style={[styles.swatch, { backgroundColor: s, borderColor: value.toLowerCase() === s ? '#17202D' : '#D0D5DD', borderWidth: value.toLowerCase() === s ? 3 : 1 }]} />
      ))}
    </ScrollView>
  );

  return (
    <View style={{ gap: 12 }}>
      {c.can_build && (
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 8 }}>
          {pill(`T ${t('design.text')}`, () => add({ type: 'text', x: 24, y: 24, w: Math.min(300, W - 48), h: 60, fill: '#17202d', text: t('design.newText'), size: 28, role: null }))}
          {pill(`▭ ${t('design.rect')}`, () => add({ type: 'rect', x: 24, y: 24, w: 160, h: 90, fill: '#f4b740' }))}
          {pill(`◯ ${t('design.circle')}`, () => add({ type: 'ellipse', x: 24, y: 24, w: 140, h: 140, fill: '#2e86ab' }))}
          {DESIGN_ICONS.slice(0, 6).map((i) => pill(i, () => add({ type: 'icon', x: 24, y: 24, w: 72, h: 72, fill: '#17202d', icon: i }), i))}
        </ScrollView>
      )}
      <View style={box}>
        <Text style={[styles.small, { color: col.textMuted }]}>{scene.artboard.label} · {W}×{H}</Text>
        <View onLayout={(e: LayoutChangeEvent) => setScale(e.nativeEvent.layout.width / W)} {...pan.panHandlers} style={{ borderRadius: 12, overflow: 'hidden', borderWidth: 1, borderColor: '#E3E7EE' }}>
          <View pointerEvents="none"><DesignView artboard={scene.artboard} doc={doc} selected={sel} flagged={flagged} guides={guides} /></View>
        </View>
        {c.can_build && (
          <View style={{ gap: 6 }}>
            <Text style={[styles.small, { color: col.text, fontFamily: fontFamily.bodyBold }]}>{t('design.background')}</Text>
            {swatches(doc.background, (v) => update({ ...doc, background: v }))}
          </View>
        )}
      </View>
      {el && c.can_build && (
        <View style={box}>
          {el.type === 'text' && (
            <>
              <TextInput value={el.text ?? ''} maxLength={200} multiline onChangeText={(v) => patch(el.id, { text: v })} accessibilityLabel={t('design.text')} style={[styles.input, { borderColor: col.border, color: col.text }]} />
              <View style={styles.row}>
                {pill('A−', () => patch(el.id, { size: Math.max(8, (el.size ?? 16) - 2) }))}
                <Text style={[styles.bold, { color: col.text }]}>{t('design.size')} {el.size ?? 16}</Text>
                {pill('A+', () => patch(el.id, { size: Math.min(160, (el.size ?? 16) + 2) }))}
                {pill(t('design.bold'), () => patch(el.id, { bold: !el.bold }), 'bold', !!el.bold)}
                {pill('⟷', () => patch(el.id, { align: el.align === 'center' ? 'left' : 'center' }), 'align', el.align === 'center')}
              </View>
            </>
          )}
          <Text style={[styles.small, { color: col.text, fontFamily: fontFamily.bodyBold }]}>{t('design.colour')}</Text>
          {swatches(el.fill, (v) => patch(el.id, { fill: v }))}
          <View style={styles.row}>
            {pill('W−', () => patch(el.id, { w: Math.max(8, el.w - 16) }))}{pill('W+', () => patch(el.id, { w: el.w + 16 }))}
            {pill('H−', () => patch(el.id, { h: Math.max(8, el.h - 16) }))}{pill('H+', () => patch(el.id, { h: el.h + 16 }))}
          </View>
          <Text style={[styles.small, { color: col.text, fontFamily: fontFamily.bodyBold }]}>{t('design.role')}</Text>
          <View style={styles.row}>
            {([null, 'headline', 'body', 'cta', 'logo'] as DesignRole[]).map((r) => pill(t(`design.role.${r ?? 'none'}` as 'design.role.none'), () => patch(el.id, { role: r }), String(r), (el.role ?? null) === r))}
          </View>
          <View style={styles.row}>
            {pill(t('design.front'), () => layer(1))}{pill(t('design.back'), () => layer(-1))}{pill(t('design.copy'), () => add({ ...el, x: el.x + 16, y: el.y + 16 }))}
            {pill(t('design.delete'), () => { update({ ...doc, elements: doc.elements.filter((x) => x.id !== el.id) }); setSel(null); })}
          </View>
        </View>
      )}
      <View style={box} accessibilityLiveRegion="polite">
        <Text style={[styles.h2, { color: col.text }]}>{t('design.live')}</Text>
        {live.checks.map((ch) => <Text key={ch.key} style={[styles.small, { color: col.text }]}>{ch.passed ? '✅' : '⚠️'} {ch.message}</Text>)}
      </View>
      <View style={box}>
        <Text style={[styles.h2, { color: col.text }]}>{t('workbench.steps')}</Text>
        {c.steps.map((s, i) => (
          <View key={i} style={{ gap: 4 }}>
            <Text style={[styles.bold, { color: col.text }]}>{i + 1}. {s.text}</Text>
            {!!s.hint && (hints.has(i) ? <Text style={[styles.small, { backgroundColor: col.accentSoft, color: col.text, padding: 8, borderRadius: 10 }]}>💡 {s.hint}</Text>
              : <Pressable accessibilityRole="button" onPress={() => { setHints(new Set(hints).add(i)); if (attempt) request('POST', `${base}/challenge-attempts/${attempt}/hint`, {}, token).catch(() => undefined); }}><Text style={[styles.link, { color: col.accentText }]}>{t('workbench.hint')}</Text></Pressable>)}
          </View>
        ))}
      </View>
      {c.can_build && (
        <Pressable accessibilityRole="button" disabled={busy || doc.elements.length === 0} onPress={() => void check()} style={[styles.btn, { backgroundColor: col.primary, opacity: busy || doc.elements.length === 0 ? 0.5 : 1, minHeight: world.touchTarget + 8 }]}>
          <Text style={[styles.h2, { color: col.onPrimary }]}>🖌️ {t('design.check')}</Text>
        </Pressable>
      )}
      {result && !busy && (
        <View style={[...box, { borderColor: result.passed ? '#2E9E5B' : col.border }]} accessibilityLiveRegion="polite">
          <Text style={[styles.h2, { color: col.text }]}>{result.passed ? `🎉 ${t('workbench.pass.title')}` : t('workbench.notyet')}</Text>
          {result.passed && !!(reply?.next ?? c.next) && (
            <Pressable accessibilityRole="button" onPress={() => router.replace(`/build/${reply?.next ?? c.next}`)} style={[styles.btn, { backgroundColor: col.primary }]}><Text style={[styles.bold, { color: col.onPrimary }]}>{t('workbench.next')} →</Text></Pressable>
          )}
        </View>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  card: { borderWidth: 1, padding: 14, gap: 8 },
  h2: { fontFamily: fontFamily.heading, fontSize: 19 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  small: { fontFamily: fontFamily.body, fontSize: 13 },
  link: { fontFamily: fontFamily.bodyBold, fontSize: 13, textDecorationLine: 'underline' },
  pill: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 8 },
  swatch: { width: 32, height: 32, borderRadius: 16 },
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, alignItems: 'center' },
  input: { borderWidth: 1, borderRadius: 12, padding: 10, minHeight: 56, fontFamily: fontFamily.body, fontSize: 15, textAlignVertical: 'top' },
  btn: { borderRadius: 999, paddingHorizontal: 18, paddingVertical: 10, alignItems: 'center', justifyContent: 'center' },
});
