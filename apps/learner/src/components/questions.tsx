import { markLabel, numberLineMarks, type LearnerQuestion, type Response } from '@lumora/core';
import { useEffect, useState, type ReactNode } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View, type StyleProp, type ViewStyle } from 'react-native';
import { SvgXml } from 'react-native-svg';
import { fontFamily, useWorld } from '@/theme/world';
import { tr } from '@/i18n/tr';

/**
 * Question formats in the app (Sprint 4B), the same props and design as the
 * website's renderers. Tap-based (no dragging needed), with screen-reader
 * labels and 48 px targets (64 px for Little Builders). Marking is shared
 * (@lumora/core) and the server always re-marks.
 */
export function QuestionView({ question, disabled, onAnswer }: { question: LearnerQuestion; disabled?: boolean; onAnswer: (r: Response) => void }) {
  const p = { q: question, disabled: !!disabled, onAnswer };
  switch (question.interaction) {
    case 'multiple_choice':
    case 'picture_choice':
      return <Choice {...p} />;
    case 'numeric':
      return <Numeric {...p} />;
    case 'drag_drop':
      return question.mode === 'sort' ? <Sort {...p} /> : <Order {...p} />;
    case 'match':
      return <Match {...p} />;
    case 'build':
      return <Build {...p} />;
    case 'number_line':
      return <NumberLine {...p} />;
    case 'fraction_bars':
      return <FractionBars {...p} />;
    default:
      return null;
  }
}

interface P { q: LearnerQuestion; disabled: boolean; onAnswer: (r: Response) => void }

function useLook() {
  const { world } = useWorld();
  const little = world.key === 'little';
  return { c: world.colors, radius: world.radius.md, little, target: little ? 64 : 48, size: little ? 22 : 17 };
}

function Tile({ children, selected, onPress, disabled, label, style }: { children: ReactNode; selected?: boolean; onPress?: () => void; disabled?: boolean; label?: string; style?: StyleProp<ViewStyle> }) {
  const { c, radius, target } = useLook();
  return (
    <Pressable accessibilityRole="button" accessibilityState={{ selected: !!selected, disabled: !!disabled }} accessibilityLabel={label} disabled={disabled} onPress={onPress}
      style={({ pressed }) => [styles.tile, { minHeight: target, minWidth: target, borderRadius: radius, borderColor: selected ? c.text : c.border, backgroundColor: selected ? c.accentSoft : c.surface, opacity: pressed ? 0.85 : 1 }, style]}>
      {children}
    </Pressable>
  );
}

function TileText({ children }: { children: ReactNode }) {
  const { c, size } = useLook();
  return <Text style={[styles.tileText, { color: c.text, fontSize: size }]}>{children}</Text>;
}

function Check({ ready, onPress, disabled, label = 'Check' }: { ready: boolean; onPress: () => void; disabled: boolean; label?: string }) {
  const { c, radius, target } = useLook();
  return (
    <Pressable accessibilityRole="button" accessibilityState={{ disabled: disabled || !ready }} disabled={disabled || !ready} onPress={onPress}
      style={[styles.check, { minHeight: target, borderRadius: radius, backgroundColor: c.primary, opacity: disabled || !ready ? 0.5 : 1 }]}>
      <Text style={[styles.checkText, { color: c.onPrimary }]}>{label}</Text>
    </Pressable>
  );
}

function Choice({ q, disabled, onAnswer }: P) {
  const multiple = q.interaction === 'picture_choice' && !!q.multiple;
  const [chosen, setChosen] = useState<string[]>([]);
  const { little, c } = useLook();
  useEffect(() => setChosen([]), [q.uuid]);
  const pictures = (q.options ?? []).some((o) => o.image_svg);
  const half = pictures || little;
  return (
    <View style={{ gap: 10 }}>
      {multiple && <Text style={[styles.hint, { color: c.textMuted }]}>{tr('ui.choose-all-that-are-right')}</Text>}
      <View style={styles.wrap}>
        {(q.options ?? []).map((o) => (
          <Tile key={o.id} disabled={disabled} selected={chosen.includes(o.id)} label={o.alt ?? o.text} style={{ width: half ? '48%' : '100%', minHeight: pictures ? 140 : undefined }}
            onPress={() => (multiple ? setChosen((x) => (x.includes(o.id) ? x.filter((y) => y !== o.id) : [...x, o.id])) : onAnswer({ choice: o.id }))}>
            {o.image_svg && <View style={{ width: 96, height: 72 }} importantForAccessibility="no-hide-descendants"><SvgXml xml={o.image_svg} width="100%" height="100%" /></View>}
            <TileText>{o.text}</TileText>
          </Tile>
        ))}
      </View>
      {multiple && <Check disabled={disabled} ready={chosen.length > 0} onPress={() => onAnswer({ choices: chosen })} />}
    </View>
  );
}

function Numeric({ q, disabled, onAnswer }: P) {
  const [value, setValue] = useState('');
  const { c, radius, target } = useLook();
  useEffect(() => setValue(''), [q.uuid]);
  const submit = () => value.trim() && onAnswer({ value: value.trim() });
  return (
    <View style={styles.row}>
      <TextInput accessibilityLabel={tr('ui.your-answer')} value={value} onChangeText={setValue} editable={!disabled} keyboardType="numbers-and-punctuation" autoFocus returnKeyType="done" onSubmitEditing={submit}
        style={[styles.input, { minHeight: target, borderRadius: radius, borderColor: c.border, backgroundColor: c.surface, color: c.text }]} />
      <Check disabled={disabled} ready={!!value.trim()} onPress={submit} label={tr('discovery.done')} />
    </View>
  );
}

function Order({ q, disabled, onAnswer }: P) {
  const [order, setOrder] = useState<string[]>([]);
  const { c, radius, target } = useLook();
  useEffect(() => setOrder((q.items ?? []).map((i) => i.id)), [q.uuid, q.items]);
  const text = (id: string) => q.items?.find((i) => i.id === id)?.text ?? '';
  const move = (from: number, to: number) => setOrder((o) => {
    if (to < 0 || to >= o.length) return o;
    const next = [...o];
    const [x] = next.splice(from, 1);
    next.splice(to, 0, x!);
    return next;
  });
  return (
    <View style={{ gap: 8 }}>
      {order.map((id, i) => (
        <View key={id} style={[styles.orderRow, { minHeight: target, borderRadius: radius, borderColor: c.border, backgroundColor: c.surface }]}>
          <Text style={[styles.hint, { color: c.textMuted, width: 24 }]}>{i + 1}.</Text>
          <View style={{ flex: 1 }}><TileText>{text(id)}</TileText></View>
          <Pressable accessibilityRole="button" accessibilityLabel={`Move ${text(id)} up`} disabled={disabled || i === 0} onPress={() => move(i, i - 1)} style={[styles.arrow, { borderColor: c.border, opacity: i === 0 ? 0.3 : 1 }]}><Text style={{ color: c.text }}>▲</Text></Pressable>
          <Pressable accessibilityRole="button" accessibilityLabel={`Move ${text(id)} down`} disabled={disabled || i === order.length - 1} onPress={() => move(i, i + 1)} style={[styles.arrow, { borderColor: c.border, opacity: i === order.length - 1 ? 0.3 : 1 }]}><Text style={{ color: c.text }}>▼</Text></Pressable>
        </View>
      ))}
      <Check disabled={disabled} ready={order.length > 0} onPress={() => onAnswer({ order })} />
    </View>
  );
}

function Sort({ q, disabled, onAnswer }: P) {
  const [placement, setPlacement] = useState<Record<string, string>>({});
  const [picked, setPicked] = useState<string | null>(null);
  const { c, radius } = useLook();
  useEffect(() => { setPlacement({}); setPicked(null); }, [q.uuid]);
  const items = q.items ?? [];
  const loose = items.filter((i) => !placement[i.id]);
  return (
    <View style={{ gap: 12 }}>
      <View style={styles.wrap}>
        {loose.map((i) => <Tile key={i.id} disabled={disabled} selected={picked === i.id} onPress={() => setPicked(picked === i.id ? null : i.id)}><TileText>{i.text}</TileText></Tile>)}
        {loose.length === 0 && <Text style={[styles.hint, { color: c.textMuted }]}>{tr('ui.all-sorted-tap-an-item-in')}</Text>}
      </View>
      {(q.buckets ?? []).map((b) => (
        <Pressable key={b.id} accessibilityRole="button" accessibilityLabel={`Put in ${b.label}`} disabled={disabled || !picked}
          onPress={() => { if (picked) { setPlacement((x) => ({ ...x, [picked]: b.id })); setPicked(null); } }}
          style={[styles.bucket, { borderRadius: radius, borderColor: picked ? c.text : c.border, backgroundColor: c.surface }]}>
          <Text style={[styles.bucketTitle, { color: c.text }]}>{b.label}</Text>
          <View style={styles.wrap}>
            {items.filter((i) => placement[i.id] === b.id).map((i) => (
              <Tile key={i.id} disabled={disabled} label={`${i.text}, in ${b.label}. Tap to take out`} onPress={() => setPlacement((x) => { const n = { ...x }; delete n[i.id]; return n; })}><TileText>{i.text}</TileText></Tile>
            ))}
          </View>
        </Pressable>
      ))}
      <Check disabled={disabled} ready={loose.length === 0} onPress={() => onAnswer({ placement })} />
    </View>
  );
}

const TINT = ['#FDE68A', '#BFDBFE', '#BBF7D0', '#FBCFE8', '#DDD6FE', '#FED7AA'];

function Match({ q, disabled, onAnswer }: P) {
  const [pairs, setPairs] = useState<Record<string, string>>({});
  const [left, setLeft] = useState<string | null>(null);
  useEffect(() => { setPairs({}); setLeft(null); }, [q.uuid]);
  const leftIds = (q.left ?? []).map((l) => l.id);
  const colourOf = (id: string) => TINT[leftIds.indexOf(id) % TINT.length];
  const owner = (rightId: string) => Object.keys(pairs).find((l) => pairs[l] === rightId);
  return (
    <View style={{ gap: 12 }}>
      <View style={styles.columns}>
        <View style={styles.column}>
          {(q.left ?? []).map((l) => (
            <Tile key={l.id} disabled={disabled} selected={left === l.id} onPress={() => setLeft(left === l.id ? null : l.id)} style={pairs[l.id] ? { backgroundColor: colourOf(l.id) } : undefined}><TileText>{l.text}</TileText></Tile>
          ))}
        </View>
        <View style={styles.column}>
          {(q.right ?? []).map((r) => {
            const o = owner(r.id);
            return (
              <Tile key={r.id} disabled={disabled} label={o ? `${r.text}, matched` : r.text} style={o ? { backgroundColor: colourOf(o) } : undefined}
                onPress={() => { if (!left) return; setPairs((x) => { const n = Object.fromEntries(Object.entries(x).filter(([, v]) => v !== r.id)); n[left] = r.id; return n; }); setLeft(null); }}>
                <TileText>{r.text}</TileText>
              </Tile>
            );
          })}
        </View>
      </View>
      <Check disabled={disabled} ready={Object.keys(pairs).length === leftIds.length} onPress={() => onAnswer({ pairs })} />
    </View>
  );
}

function Build({ q, disabled, onAnswer }: P) {
  const [parts, setParts] = useState<string[]>([]);
  const { c, radius } = useLook();
  useEffect(() => setParts([]), [q.uuid]);
  const text = (id: string) => q.parts?.find((x) => x.id === id)?.text ?? '';
  return (
    <View style={{ gap: 12 }}>
      <View accessibilityLabel={`Your answer: ${parts.map(text).join(' ') || 'empty'}`} style={[styles.answerBox, { borderRadius: radius, borderColor: c.text }]}>
        {parts.map((id, i) => <Tile key={`${id}-${i}`} disabled={disabled} label={`${text(id)}, tap to remove`} onPress={() => setParts((x) => x.filter((_, j) => j !== i))}><TileText>{text(id)}</TileText></Tile>)}
        {parts.length === 0 && <Text style={[styles.hint, { color: c.textMuted }]}>{tr('ui.tap-the-pieces-below')}</Text>}
      </View>
      <View style={styles.wrap}>
        {(q.parts ?? []).filter((x) => !parts.includes(x.id)).map((x) => <Tile key={x.id} disabled={disabled} onPress={() => setParts((y) => [...y, x.id])}><TileText>{x.text}</TileText></Tile>)}
      </View>
      <Check disabled={disabled} ready={parts.length > 0} onPress={() => onAnswer({ parts })} />
    </View>
  );
}

function NumberLine({ q, disabled, onAnswer }: P) {
  const min = q.min ?? 0;
  const max = q.max ?? 10;
  const marks = numberLineMarks(min, max, q.step ?? 1);
  const [index, setIndex] = useState<number | null>(null);
  const [width, setWidth] = useState(0);
  const { c, little } = useLook();
  useEffect(() => setIndex(null), [q.uuid]);
  const x = (v: number) => ((v - min) / (max - min)) * width;
  const labelEvery = Math.ceil(marks.length / 9);
  const hit = Math.max(28, Math.min(little ? 64 : 48, width / marks.length));
  return (
    <View style={{ gap: 12 }}>
      <View accessible accessibilityRole="adjustable" accessibilityLabel={tr('ui.number-line')} accessibilityValue={{ text: index !== null ? markLabel(marks[index]!) : 'not placed' }}
        accessibilityActions={[{ name: 'increment' }, { name: 'decrement' }]}
        onAccessibilityAction={(e) => setIndex((i) => (e.nativeEvent.actionName === 'increment' ? Math.min(marks.length - 1, (i ?? -1) + 1) : Math.max(0, (i ?? 1) - 1)))}
        onLayout={(e) => setWidth(e.nativeEvent.layout.width)} style={styles.line}>
        <View style={[styles.lineBar, { backgroundColor: c.text }]} />
        {width > 0 && marks.map((v, i) => (
          <Pressable key={v} accessibilityLabel={`Place at ${markLabel(v)}`} disabled={disabled} onPress={() => setIndex(i)} style={[styles.mark, { left: x(v) - hit / 2, width: hit }]}>
            <View style={[styles.tick, { backgroundColor: c.text }]} />
            {(i % labelEvery === 0 || i === marks.length - 1) && <Text style={[styles.markText, { color: c.text }]}>{markLabel(v)}</Text>}
          </Pressable>
        ))}
        {width > 0 && index !== null && <View pointerEvents="none" style={[styles.point, { left: x(marks[index]!) - 16, backgroundColor: c.primary, borderColor: c.text }]} />}
      </View>
      <Check disabled={disabled} ready={index !== null} onPress={() => index !== null && onAnswer({ position: marks[index]! })} />
    </View>
  );
}

function FractionBars({ q, disabled, onAnswer }: P) {
  const n = q.denominator ?? 4;
  const [shaded, setShaded] = useState<boolean[]>([]);
  const { c, radius, little } = useLook();
  useEffect(() => setShaded(Array.from({ length: n }, () => false)), [q.uuid, n]);
  const count = shaded.filter(Boolean).length;
  return (
    <View style={{ gap: 10 }}>
      <View accessibilityLabel={`Bar in ${n} equal parts, ${count} shaded`} style={[styles.bar, { borderRadius: radius, borderColor: c.text }]}>
        {shaded.map((on, i) => (
          <Pressable key={i} accessibilityRole="button" accessibilityState={{ selected: on }} accessibilityLabel={`Part ${i + 1} of ${n}`} disabled={disabled}
            onPress={() => setShaded((s) => s.map((v, j) => (j === i ? !v : v)))}
            style={[styles.segment, { height: little ? 96 : 72, borderColor: c.text, backgroundColor: on ? c.primary : c.surface, borderRightWidth: i === n - 1 ? 0 : 2 }]} />
        ))}
      </View>
      <Text accessibilityLiveRegion="polite" style={[styles.hint, { color: c.text }]}>{count} of {n} shaded</Text>
      <Check disabled={disabled} ready onPress={() => onAnswer({ shaded: count })} />
    </View>
  );
}

const styles = StyleSheet.create({
  tile: { borderWidth: 2, paddingHorizontal: 12, paddingVertical: 8, alignItems: 'center', justifyContent: 'center', gap: 6 },
  tileText: { fontFamily: fontFamily.headingBold, textAlign: 'center' },
  hint: { fontFamily: fontFamily.bodyBold, fontSize: 14 },
  check: { marginTop: 6, paddingHorizontal: 24, alignItems: 'center', justifyContent: 'center' },
  checkText: { fontFamily: fontFamily.heading, fontSize: 18 },
  wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  row: { flexDirection: 'row', gap: 10, alignItems: 'flex-start' },
  input: { flex: 1, borderWidth: 2, paddingHorizontal: 16, fontSize: 24, fontFamily: fontFamily.headingBold },
  orderRow: { flexDirection: 'row', alignItems: 'center', gap: 8, borderWidth: 2, paddingHorizontal: 10 },
  arrow: { width: 44, height: 44, borderWidth: 1, borderRadius: 10, alignItems: 'center', justifyContent: 'center' },
  bucket: { borderWidth: 2, borderStyle: 'dashed', padding: 12, minHeight: 110, gap: 8 },
  bucketTitle: { fontFamily: fontFamily.heading, fontSize: 17 },
  columns: { flexDirection: 'row', gap: 12 },
  column: { flex: 1, gap: 8 },
  answerBox: { borderWidth: 2, borderStyle: 'dashed', padding: 8, minHeight: 64, flexDirection: 'row', flexWrap: 'wrap', gap: 8, alignItems: 'center' },
  line: { height: 90, marginHorizontal: 16, marginTop: 8 },
  lineBar: { position: 'absolute', left: 0, right: 0, top: 24, height: 4, borderRadius: 2 },
  mark: { position: 'absolute', top: 0, height: 72, alignItems: 'center' },
  tick: { marginTop: 12, width: 2, height: 28 },
  markText: { marginTop: 4, fontFamily: fontFamily.bodyBold, fontSize: 13 },
  point: { position: 'absolute', top: 10, width: 32, height: 32, borderRadius: 16, borderWidth: 4 },
  bar: { flexDirection: 'row', borderWidth: 4, overflow: 'hidden' },
  segment: { flex: 1 },
});
