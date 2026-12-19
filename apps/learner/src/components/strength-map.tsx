import { compassPoint, compassPolygon, sparkStyle, topArea } from '@lumora/core';
import { useCallback, useEffect, useState } from 'react';
import { Alert, Modal, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import Svg, { Line, Polygon, Text as SvgText } from 'react-native-svg';
import { useT } from '@/i18n/use-t';
import { request, type SparkAnswer, type SparkCardsView, type StrengthArea, type StrengthMapView } from '@/lib/api';
import { useSession } from '@/session/session';
import { deviceReadAloud } from '@/speech/read-aloud';
import { fontFamily, useWorld } from '@/theme/world';
import { Lumi } from './lumi';

/**
 * The Strength Map (Sprint 7C, spec §4.3), the same as the website: sparks
 * (Sunny Clay), six regions (Sunrise Trail) or a compass (The Studio). No
 * numbers under 14 (S7-3); "Why this?" shows the evidence itself.
 */
export function StrengthMap({ map, parent = false }: { map: StrengthMapView; parent?: boolean }) {
  const { world } = useWorld();
  const t = useT();
  const { account } = useSession();
  const locale = account?.locale ?? 'en';
  const [open, setOpen] = useState<StrengthArea | null>(null);
  const c = world.colors;
  const top = topArea(map.areas);
  const view = parent ? (map.numbers ? 'compass' : 'map') : world.key === 'little' ? 'sparks' : world.key === 'rising' ? 'map' : 'compass';
  const say = top ? top.says : t('strengths.empty');

  return (
    <View style={{ gap: 14 }}>
      {!parent && (
        <Pressable accessibilityRole="button" accessibilityLabel={say} onPress={() => void deviceReadAloud.speak(say, { language: locale })}
          style={[styles.lumi, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
          <Lumi size={world.key === 'little' ? 72 : 56} mood={top ? 'celebrating' : 'thinking'} />
          <Text style={[styles.say, { color: c.text }]}>{say}</Text>
        </Pressable>
      )}
      {view === 'sparks' && (
        <View style={styles.sparks} accessibilityLabel={t('strengths.sparks')}>
          {map.areas.map((a) => {
            const s = sparkStyle(a.glow);
            return (
              <Pressable key={a.key} accessibilityRole="button" accessibilityLabel={`${a.name}. ${a.says}`}
                onPress={() => { void deviceReadAloud.speak(`${a.name}. ${a.says}`, { language: locale }); setOpen(a); }}
                style={[styles.spark, { backgroundColor: `${a.colour}${a.glow === 0 ? '22' : '44'}`, opacity: s.opacity, shadowColor: a.colour, shadowOpacity: s.rays ? 0.9 : 0, shadowRadius: s.rays * 2, elevation: s.rays }]}>
                <Text style={{ fontSize: 48 * s.scale }}>{a.icon}</Text>
              </Pressable>
            );
          })}
        </View>
      )}
      {view === 'map' && (
        <View style={styles.regions}>
          {map.areas.map((a, i) => (
            <Pressable key={a.key} accessibilityRole="button" accessibilityLabel={`${a.name}. ${a.says}`} onPress={() => setOpen(a)}
              style={[styles.region, {
                backgroundColor: `${a.colour}${['10', '26', '40', '66'][a.glow]}`, borderColor: a.glow ? a.colour : c.border, borderStyle: a.confidence === 'low' ? 'dashed' : 'solid',
                borderTopLeftRadius: i % 2 ? 28 : 12, borderTopRightRadius: i % 2 ? 12 : 28, borderBottomLeftRadius: i % 2 ? 12 : 28, borderBottomRightRadius: i % 2 ? 28 : 12,
              }]}>
              <Text style={{ fontSize: 28 }}>{a.icon}</Text>
              <Text style={[styles.regionName, { color: c.text }]}>{a.name}</Text>
              <Text style={[styles.small, { color: c.textMuted }]}>{a.says}</Text>
            </Pressable>
          ))}
        </View>
      )}
      {view === 'compass' && <Compass map={map} onOpen={setOpen} />}
      <AreaSheet area={open} onClose={() => setOpen(null)} />
    </View>
  );
}

function Compass({ map, onOpen }: { map: StrengthMapView; onOpen: (a: StrengthArea) => void }) {
  const { world } = useWorld();
  const t = useT();
  const c = world.colors;
  const [month, setMonth] = useState<string | null>(null);
  const R = 110;
  const C = { x: 150, y: 140 };
  const n = map.areas.length;
  const past = month ? map.history.find((h) => h.month === month) : null;
  return (
    <View style={{ gap: 12 }}>
      <View style={[styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]} accessibilityLabel={t('strengths.title')}>
        <Svg width="100%" height={280} viewBox="0 0 300 280">
          {[0.25, 0.5, 0.75, 1].map((r) => (
            <Polygon key={r} points={Array.from({ length: n }, (_, i) => { const p = compassPoint(i, n, r, R, C); return `${p.x},${p.y}`; }).join(' ')} fill="none" stroke={c.border} />
          ))}
          {map.areas.map((a, i) => {
            const end = compassPoint(i, n, 1, R, C);
            const label = compassPoint(i, n, 1.18, R, C);
            return [
              <Line key={`${a.key}-l`} x1={C.x} y1={C.y} x2={end.x} y2={end.y} stroke={a.colour} strokeWidth={2} strokeDasharray={a.confidence === 'low' ? '4 4' : undefined} />,
              <SvgText key={`${a.key}-t`} x={label.x} y={label.y + 6} fontSize={18} textAnchor="middle">{a.icon}</SvgText>,
            ];
          })}
          {past ? (
            <Polygon points={compassPolygon(map.areas.map((a) => ((past.areas[a.key]?.glow ?? 0) / 3) * 2 - 1), R, C)} fill={`${c.textMuted}33`} stroke={c.textMuted} strokeDasharray="5 4" />
          ) : [
            <Polygon key="i" points={compassPolygon(map.areas.map((a) => a.interest), R, C)} fill={`${c.primary}33`} stroke={c.primary} strokeWidth={2} />,
            <Polygon key="a" points={compassPolygon(map.areas.map((a) => a.ability), R, C)} fill={`${c.accent}22`} stroke={c.accent} strokeWidth={2} />,
          ]}
        </Svg>
        <View style={styles.legend}>
          <Text style={[styles.legendText, { color: c.primary }]}>■ {t('strengths.interest')}</Text>
          <Text style={[styles.legendText, { color: c.accent }]}>■ {t('strengths.ability')}</Text>
        </View>
        <Text style={[styles.small, { color: c.textMuted }]}>{t('strengths.legend')}</Text>
        {map.history.length > 0 && (
          <View style={{ marginTop: 8, gap: 6 }}>
            <Text style={[styles.bold, { color: c.text }]}>{t('strengths.changed')}</Text>
            <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={{ gap: 6 }}>
              {[...map.history.map((h) => h.month), null].map((m) => (
                <Pressable key={m ?? 'now'} accessibilityRole="radio" accessibilityState={{ checked: month === m }} onPress={() => setMonth(m)}
                  style={[styles.chip, { borderColor: c.border, backgroundColor: month === m ? c.accentSoft : 'transparent' }]}>
                  <Text style={[styles.small, { color: c.text }]}>{m ?? t('strengths.now')}</Text>
                </Pressable>
              ))}
            </ScrollView>
          </View>
        )}
      </View>
      {map.areas.map((a) => (
        <Pressable key={a.key} accessibilityRole="button" onPress={() => onOpen(a)}
          style={[styles.row, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.md, borderStyle: a.confidence === 'low' ? 'dashed' : 'solid' }]}>
          <View style={styles.rowHead}>
            <Text style={[styles.bold, { color: c.text, flex: 1 }]}>{a.icon} {a.name}</Text>
            <Text style={[styles.small, { color: c.textMuted }]}>{t(`strengths.confidence.${a.confidence}`)}</Text>
          </View>
          {map.numbers && (
            <View style={styles.bars}>
              <Bar label={t('strengths.interest')} value={a.interest} colour={c.primary} />
              <Bar label={t('strengths.ability')} value={a.ability} colour={c.accent} />
            </View>
          )}
          <Text style={[styles.small, { color: c.textMuted }]}>{a.says}</Text>
        </Pressable>
      ))}
    </View>
  );
}

function Bar({ label, value, colour }: { label: string; value: number | null; colour: string }) {
  const pct = value === null ? 0 : Math.round(((value + 1) / 2) * 100);
  return (
    <View style={{ flex: 1 }} accessible={false}>
      <Text style={styles.small}>{label}</Text>
      <View style={styles.track}><View style={[styles.fill, { width: `${pct}%`, backgroundColor: colour }]} /></View>
    </View>
  );
}

function AreaSheet({ area, onClose }: { area: StrengthArea | null; onClose: () => void }) {
  const { world } = useWorld();
  const t = useT();
  const c = world.colors;
  return (
    <Modal visible={area !== null} transparent animationType="slide" onRequestClose={onClose}>
      <Pressable style={styles.backdrop} onPress={onClose} accessibilityLabel={t('strengths.close')}>
        {area && (
          <Pressable style={[styles.sheet, { backgroundColor: c.surface, borderTopLeftRadius: world.radius.lg, borderTopRightRadius: world.radius.lg }]} onPress={() => undefined}>
            <View style={styles.rowHead}>
              <Text style={{ fontSize: 30 }}>{area.icon}</Text>
              <View style={{ flex: 1 }}>
                <Text style={[styles.sheetTitle, { color: c.text }]} accessibilityRole="header">{area.name}</Text>
                <Text style={[styles.small, { color: c.textMuted }]}>{area.description}</Text>
              </View>
            </View>
            <Text style={[styles.bold, { color: c.text }]}>{area.says}</Text>
            {world.key !== 'little' && <Text style={[styles.small, { color: c.textMuted }]}>{t(`strengths.confidence.${area.confidence}`)}</Text>}
            <Text style={[styles.bold, { color: c.text }]}>{t('strengths.why')}</Text>
            {area.why.length === 0 ? <Text style={[styles.body, { color: c.text }]}>{t('strengths.why.none')}</Text>
              : area.why.map((e, i) => <Text key={i} style={[styles.body, { color: c.text }]}>• {e.note}</Text>)}
            <View style={[styles.try, { backgroundColor: c.accentSoft }]}>
              <Text style={[styles.bold, { color: c.text }]}>{t('strengths.try')}</Text>
              <Text style={[styles.body, { color: c.text }]}>{area.explore}</Text>
            </View>
            <Pressable accessibilityRole="button" onPress={onClose} style={[styles.close, { borderColor: c.border }]}>
              <Text style={[styles.bold, { color: c.text }]}>{t('strengths.close')}</Text>
            </Pressable>
          </Pressable>
        )}
      </Pressable>
    </Modal>
  );
}

/** The parent's view (Sprint 7C): the child's map with every reason, and a reset. */
export function ParentStrengthCard({ learnerUuid, name, token }: { learnerUuid: string; name: string; token: string | null }) {
  const t = useT();
  const { account } = useSession();
  const locale = account?.locale ?? 'en';
  const [map, setMap] = useState<StrengthMapView | null>(null);
  const load = useCallback(() => {
    request<{ data: StrengthMapView }>('GET', `/learners/${learnerUuid}/strength-map?lang=${locale}`, undefined, token).then((r) => setMap(r.data)).catch(() => undefined);
  }, [learnerUuid, locale, token]);
  useEffect(load, [load]);
  if (!map) return null;
  return (
    <View style={styles.parent}>
      <Text style={styles.parentTitle}>{t('parent.strengths.title', { name })}</Text>
      <Text style={[styles.small, { color: '#647084' }]}>{t('parent.strengths.body', { name })}</Text>
      {map.evidence_count === 0 ? <Text style={styles.bold}>{t('parent.strengths.empty', { name })}</Text> : <StrengthMap map={map} parent />}
      {map.can_reset && map.evidence_count > 0 && (
        <Pressable accessibilityRole="button" onPress={() => Alert.alert(t('parent.strengths.reset'), t('parent.strengths.reset.confirm', { name }), [
          { text: t('strengths.close'), style: 'cancel' },
          { text: t('parent.strengths.reset'), style: 'destructive', onPress: () => void request('DELETE', `/learners/${learnerUuid}/strength-map`, undefined, token).then(load) },
        ])}>
          <Text style={[styles.bold, { textDecorationLine: 'underline' }]}>{t('parent.strengths.reset')}</Text>
        </Pressable>
      )}
    </View>
  );
}

const styles = StyleSheet.create({
  lumi: { flexDirection: 'row', alignItems: 'center', gap: 12, padding: 14, borderWidth: 1 },
  say: { flex: 1, fontFamily: fontFamily.heading, fontSize: 18 },
  sparks: { flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', rowGap: 16 },
  spark: { width: '30%', aspectRatio: 1, borderRadius: 999, alignItems: 'center', justifyContent: 'center' },
  regions: { flexDirection: 'row', flexWrap: 'wrap', gap: 10 },
  region: { flexBasis: '47%', flexGrow: 1, minHeight: 132, padding: 14, borderWidth: 2, gap: 4 },
  regionName: { fontFamily: fontFamily.heading, fontSize: 16 },
  card: { padding: 12, borderWidth: 1, gap: 4 },
  legend: { flexDirection: 'row', gap: 14 },
  legendText: { fontFamily: fontFamily.bodyBold, fontSize: 13 },
  chip: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 12, minHeight: 36, justifyContent: 'center' },
  row: { borderWidth: 1, padding: 12, gap: 6 },
  rowHead: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  bars: { flexDirection: 'row', gap: 12 },
  track: { height: 8, borderRadius: 4, backgroundColor: 'rgba(0,0,0,0.06)', marginTop: 4 },
  fill: { height: 8, borderRadius: 4 },
  backdrop: { flex: 1, backgroundColor: 'rgba(0,0,0,0.4)', justifyContent: 'flex-end' },
  sheet: { padding: 20, gap: 10 },
  sheetTitle: { fontFamily: fontFamily.heading, fontSize: 20 },
  try: { borderRadius: 16, padding: 12, gap: 4 },
  close: { borderWidth: 1, borderRadius: 999, minHeight: 44, alignItems: 'center', justifyContent: 'center' },
  parent: { gap: 10, backgroundColor: '#FFFFFF', borderRadius: 20, borderWidth: 1, borderColor: '#E6E9EF', padding: 16 },
  parentTitle: { fontFamily: fontFamily.heading, fontSize: 18, color: '#17202D' },
  small: { fontFamily: fontFamily.body, fontSize: 13 },
  body: { fontFamily: fontFamily.body, fontSize: 15 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15, color: '#17202D' },
  spark7: { backgroundColor: '#F5F7FA', borderRadius: 16, padding: 12, gap: 10 },
  answers: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  answer: { minHeight: 44, borderRadius: 12, paddingHorizontal: 14, justifyContent: 'center' },
  answerLight: { backgroundColor: '#FFFFFF', borderWidth: 1, borderColor: '#E6E9EF' },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  noticed: { backgroundColor: '#F5F7FA', borderRadius: 999, paddingHorizontal: 12, paddingVertical: 6, fontFamily: fontFamily.body, fontSize: 13, color: '#17202D' },
});

/** Spark Cards for the parent of a child aged 1–7 (Sprint 7D), the same as the website. */
export function SparkCards({ learnerUuid, name, token }: { learnerUuid: string; name: string; token: string | null }) {
  const t = useT();
  const { account } = useSession();
  const locale = account?.locale ?? 'en';
  const [view, setView] = useState<SparkCardsView | null>(null);
  const [changing, setChanging] = useState<string | null>(null);
  useEffect(() => {
    request<{ data: SparkCardsView }>('GET', `/learners/${learnerUuid}/spark-cards?lang=${locale}`, undefined, token).then((r) => setView(r.data)).catch(() => undefined);
  }, [learnerUuid, locale, token]);
  if (!view?.eligible || view.cards.length === 0) return null;
  const answer = (uuid: string, a: SparkAnswer) => {
    setView({ ...view, cards: view.cards.map((c) => (c.uuid === uuid ? { ...c, answer: a } : c)) });
    setChanging(null);
    request<{ data: { noticed: SparkCardsView['noticed'] } }>('POST', `/learners/${learnerUuid}/spark-cards/${uuid}?lang=${locale}`, { answer: a, channel: 'app' }, token)
      .then((r) => setView((v) => (v ? { ...v, noticed: r.data.noticed } : v))).catch(() => undefined);
  };
  const label = (a: SparkAnswer) => (a === 'yes' ? `✓ ${t('sparks.yes')}` : a === 'no' ? t('sparks.no') : t('sparks.unsure'));
  return (
    <View style={styles.parent} accessibilityLabel={t('sparks.title')}>
      <Text style={styles.parentTitle}>✨ {t('sparks.title')}</Text>
      <Text style={[styles.small, { color: '#647084' }]}>{t('sparks.body', { name })}</Text>
      {view.cards.map((c) => (
        <View key={c.uuid} style={styles.spark7}>
          <View style={styles.rowHead}>
            <Text style={{ fontSize: 28 }}>{c.icon}</Text>
            <Text style={[styles.bold, { flex: 1 }]}>{c.question}</Text>
          </View>
          {c.answer !== null && changing !== c.uuid ? (
            <View style={styles.rowHead}>
              <Text style={styles.bold}>{label(c.answer)}</Text>
              <Pressable accessibilityRole="button" onPress={() => setChanging(c.uuid)}><Text style={[styles.bold, { textDecorationLine: 'underline' }]}>{t('sparks.change')}</Text></Pressable>
            </View>
          ) : (
            <View style={styles.answers}>
              <Pressable accessibilityRole="button" onPress={() => answer(c.uuid, 'yes')} style={[styles.answer, { backgroundColor: '#17202D' }]}><Text style={[styles.bold, { color: '#FFFFFF' }]}>{t('sparks.yes')}</Text></Pressable>
              <Pressable accessibilityRole="button" onPress={() => answer(c.uuid, 'no')} style={[styles.answer, styles.answerLight]}><Text style={styles.bold}>{t('sparks.no')}</Text></Pressable>
              <Pressable accessibilityRole="button" onPress={() => answer(c.uuid, 'not_sure')} style={styles.answer}><Text style={[styles.small, { textDecorationLine: 'underline' }]}>{t('sparks.unsure')}</Text></Pressable>
            </View>
          )}
        </View>
      ))}
      {view.cards.every((c) => c.answer !== null) && <Text style={styles.bold}>{t('sparks.thanks')}</Text>}
      {view.noticed.length > 0 && (
        <View style={{ gap: 6 }}>
          <Text style={styles.bold}>{t('sparks.noticed')}</Text>
          <View style={styles.chips}>
            {view.noticed.map((n) => <Text key={n.text} style={styles.noticed}>{n.icon} {n.text}{n.times > 1 ? ` · ${t('sparks.times', { n: n.times })}` : ''}</Text>)}
          </View>
        </View>
      )}
    </View>
  );
}
