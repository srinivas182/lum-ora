import { nscLevel } from '@lumora/core';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { WorldScreen } from '@/components/ui';
import { useT } from '@/i18n/use-t';
import { messageOf, request, type ApsCheck, type ApsProgramme, type ApsReport } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

interface Row { subject: string; current: string; target: string }

/**
 * "My APS" (Sprint 14A), the same as the website: marks now and aimed for,
 * the APS at each university by its own rule, and verified programmes
 * grouped into meets, close and not yet, each saying what is missing.
 */
export default function ApsScreen() {
  const t = useT();
  const { world } = useWorld();
  const c = world.colors;
  const { learner, learnerToken, guardianToken } = useSession();
  const token = learnerToken ?? guardianToken;
  const base = learner ? `/learners/${learner.uuid}` : null;
  const [report, setReport] = useState<ApsReport | null>(null);
  const [rows, setRows] = useState<Row[]>([]);
  const [view, setView] = useState<'now' | 'target'>('now');
  const [picking, setPicking] = useState<number | null>(null);
  const [busy, setBusy] = useState(false);
  const [note, setNote] = useState<string | null>(null);

  const load = (r: ApsReport) => {
    setReport(r);
    setRows(r.marks.map((m) => ({ subject: m.subject, current: m.current?.toString() ?? '', target: m.target?.toString() ?? '' })));
    if (!r.has_target) setView('now');
  };
  useEffect(() => {
    if (base) request<{ data: ApsReport }>('GET', `${base}/aps`, undefined, token).then((r) => load(r.data)).catch((e) => setNote(messageOf(e)));
  }, [base, token]);

  const num = (v: string) => (v.trim() === '' ? null : Math.max(0, Math.min(100, Math.round(Number(v)))));
  const save = async () => {
    if (!base) return;
    setBusy(true);
    setNote(null);
    try {
      const r = await request<{ data: ApsReport }>('PUT', `${base}/aps/marks`, { marks: rows.filter((x) => x.subject).map((x) => ({ subject: x.subject, current: num(x.current), target: num(x.target) })) }, token);
      load(r.data);
      setNote(t('aps.saved'));
    } catch (e) {
      setNote(messageOf(e));
    } finally {
      setBusy(false);
    }
  };

  const box = { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg };
  const check = (p: ApsProgramme): ApsCheck => (view === 'target' && p.target ? p.target : p.now);
  const name = (code: string) => report?.subjects.find((s) => s.code === code)?.name ?? code;
  const used = new Set(rows.map((r) => r.subject));
  const groups: { key: ApsCheck['status']; title: string }[] = [{ key: 'meets', title: t('aps.meets') }, { key: 'close', title: t('aps.close') }, { key: 'not_yet', title: t('aps.notYet') }];

  return (
    <WorldScreen>
      <Pressable accessibilityRole="link" onPress={() => (router.canGoBack() ? router.back() : router.replace('/explore'))} style={{ minHeight: 40, justifyContent: 'center' }}>
        <Text style={[styles.bold, { color: c.accentText }]}>← {t('careers.all')}</Text>
      </Pressable>
      <Text style={[styles.h1, { color: c.text }]} accessibilityRole="header">{t('aps.title')}</Text>
      <Text style={[styles.body, { color: c.text }]}>{t('aps.intro')}</Text>
      {report && (
        <View style={{ gap: 12 }}>
          <View style={[styles.section, box]}>
            {rows.map((r, i) => (
              <View key={i} style={[styles.markRow, { borderColor: c.border }]}>
                <Pressable accessibilityRole="button" onPress={() => setPicking(picking === i ? null : i)} style={[styles.pick, { borderColor: c.border }]}>
                  <Text style={[styles.bold, { color: r.subject ? c.text : c.textMuted }]}>{r.subject ? name(r.subject) : t('aps.subject')} ▾</Text>
                </Pressable>
                {picking === i && (
                  <View style={styles.chips}>
                    {report.subjects.filter((s) => s.code === r.subject || !used.has(s.code)).map((s) => (
                      <Pressable key={s.code} accessibilityRole="button" onPress={() => { setRows(rows.map((x, j) => (j === i ? { ...x, subject: s.code } : x))); setPicking(null); }}
                        style={[styles.chip, { borderColor: c.border, backgroundColor: s.code === r.subject ? c.accentSoft : c.surface }]}>
                        <Text style={[styles.small, { color: c.text }]}>{s.name}</Text>
                      </Pressable>
                    ))}
                  </View>
                )}
                <View style={styles.row}>
                  {(['current', 'target'] as const).map((k) => (
                    <View key={k} style={{ flex: 1, gap: 2 }}>
                      <Text style={[styles.small, { color: c.textMuted }]}>{k === 'current' ? t('aps.now') : t('aps.aim')}</Text>
                      <TextInput keyboardType="number-pad" maxLength={3} value={r[k]} accessibilityLabel={`${name(r.subject)} ${k === 'current' ? t('aps.now') : t('aps.aim')}`}
                        onChangeText={(v) => setRows(rows.map((x, j) => (j === i ? { ...x, [k]: v.replace(/[^0-9]/g, '') } : x)))}
                        style={[styles.input, { borderColor: c.border, color: c.text }]} />
                      {r[k] !== '' && <Text style={[styles.small, { color: c.textMuted }]}>{t('aps.level', { n: nscLevel(Number(r[k])) })}</Text>}
                    </View>
                  ))}
                  <Pressable accessibilityRole="button" accessibilityLabel={t('aps.remove')} onPress={() => setRows(rows.filter((_, j) => j !== i))} style={{ padding: 8 }}>
                    <Text style={[styles.bold, { color: c.accentText }]}>✕</Text>
                  </Pressable>
                </View>
              </View>
            ))}
            {rows.length < 10 && (
              <Pressable accessibilityRole="button" onPress={() => setRows([...rows, { subject: '', current: '', target: '' }])} style={[styles.button, { backgroundColor: c.accentSoft, minHeight: world.touchTarget }]}>
                <Text style={[styles.bold, { color: c.text }]}>+ {t('aps.add')}</Text>
              </Pressable>
            )}
            <Pressable accessibilityRole="button" disabled={busy} onPress={() => void save()} style={[styles.button, { backgroundColor: c.primary, minHeight: world.touchTarget, opacity: busy ? 0.5 : 1 }]}>
              <Text style={[styles.bold, { color: c.onPrimary }]}>{t('aps.save')}</Text>
            </Pressable>
            {note && <Text accessibilityLiveRegion="polite" style={[styles.bold, { color: c.text }]}>{note}</Text>}
            <Text style={[styles.small, { color: c.textMuted }]}>{t('aps.private')}</Text>
          </View>

          {report.has_target && (
            <View style={[styles.row, styles.toggle, { borderColor: c.border }]} accessibilityRole="tablist">
              {(['now', 'target'] as const).map((v) => (
                <Pressable key={v} accessibilityRole="tab" accessibilityState={{ selected: view === v }} onPress={() => setView(v)} style={[styles.tab, { backgroundColor: view === v ? c.primary : 'transparent' }]}>
                  <Text style={[styles.bold, { color: view === v ? c.onPrimary : c.text }]}>{v === 'now' ? t('aps.viewNow') : t('aps.viewAim')}</Text>
                </Pressable>
              ))}
            </View>
          )}

          {report.marks.some((m) => m.current !== null || m.target !== null) && (
            <View style={[styles.section, box]}>
              <Text style={[styles.h2, { color: c.text }]} accessibilityRole="header">{t('aps.universities')}</Text>
              {report.universities.map((u) => (
                <View key={u.slug} style={[styles.uni, { backgroundColor: c.backgroundAlt }]}>
                  <View style={{ flex: 1 }}>
                    <Text style={[styles.bold, { color: c.text }]}>{u.short_name ?? u.name}</Text>
                    <Text style={[styles.small, { color: c.textMuted }]}>
                      {t('aps.ruleNote', { n: u.subjects, lo: t(`aps.lo.${u.life_orientation}`) })}{u.scale === 'percent' ? ` ${t('aps.scale.percent')}` : ''}{!u.rules_checked ? ` · ${t('aps.unchecked')}` : ''}
                    </Text>
                  </View>
                  <Text style={[styles.big, { color: c.text }]}>{(view === 'target' ? u.aps_target : u.aps) ?? '—'}</Text>
                </View>
              ))}
            </View>
          )}

          <View style={{ gap: 8 }}>
            <Text style={[styles.h2, { color: c.text }]} accessibilityRole="header">{t('aps.within')}</Text>
            {report.programmes.length === 0 && <Text style={[styles.body, { color: c.textMuted }]}>{t('aps.none')}</Text>}
            {groups.map((g) => {
              const list = report.programmes.filter((p) => check(p).status === g.key);
              if (list.length === 0) return null;
              return (
                <View key={g.key} style={{ gap: 6 }}>
                  <Text style={[styles.bold, { color: c.text }]}>{g.title} ({list.length})</Text>
                  {list.map((p) => {
                    const ch = check(p);
                    return (
                      <View key={p.id} style={[styles.section, box]}>
                        <Text style={[styles.bold, { color: c.text }]}>{p.institution.short_name ?? p.institution.name} · {p.name}</Text>
                        <Text style={[styles.small, { color: c.text }]}>{ch.aps_needed !== null ? t('aps.needs', { n: ch.aps_needed }) : ''} · APS {ch.aps}{ch.aps_short > 0 ? ` · ${t('aps.short', { n: ch.aps_short })}` : ''}</Text>
                        {ch.missing.map((m, i) => (
                          <Text key={i} style={[styles.small, { color: c.accentText }]}>
                            {m.have !== null ? t('aps.missingLevel', { subjects: m.subjects.join(t('careers.study.or')), need: m.need, have: m.have }) : t('aps.missingSubject', { subjects: m.subjects.join(t('careers.study.or')), need: m.need })}
                          </Text>
                        ))}
                      </View>
                    );
                  })}
                </View>
              );
            })}
            <Text style={[styles.small, { color: c.textMuted }]}>{t('aps.disclaimer')}</Text>
          </View>
        </View>
      )}
    </WorldScreen>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading, fontSize: 26 },
  h2: { fontFamily: fontFamily.heading, fontSize: 19 },
  body: { fontFamily: fontFamily.body, fontSize: 15, lineHeight: 22 },
  small: { fontFamily: fontFamily.body, fontSize: 13 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  big: { fontFamily: fontFamily.heading, fontSize: 24 },
  section: { borderWidth: 1, padding: 12, gap: 8 },
  row: { flexDirection: 'row', alignItems: 'flex-start', gap: 8 },
  markRow: { gap: 6, borderBottomWidth: StyleSheet.hairlineWidth, paddingBottom: 8 },
  pick: { borderWidth: 1, borderRadius: 12, padding: 10 },
  chips: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  chip: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 6 },
  input: { borderWidth: 1, borderRadius: 12, padding: 10, fontFamily: fontFamily.body, fontSize: 16 },
  button: { borderRadius: 16, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 16 },
  toggle: { borderWidth: 1, borderRadius: 999, padding: 4, alignSelf: 'flex-start' },
  tab: { borderRadius: 999, paddingHorizontal: 16, paddingVertical: 6 },
  uni: { flexDirection: 'row', alignItems: 'center', borderRadius: 12, padding: 10, gap: 8 },
});
