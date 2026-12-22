import DateTimePicker, { type DateTimePickerEvent } from '@react-native-community/datetimepicker';
import { router } from 'expo-router';
import { useEffect, useMemo, useState } from 'react';
import { Platform, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { Button, WorldScreen } from '@/components/ui';
import { useT } from '@/i18n/use-t';
import { messageOf, request, type ExamOptions, type RevisionSession, type RevisionView } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

const iso = (d: Date) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const dayName = (s: string) => new Date(`${s}T12:00:00`).toLocaleDateString('en-ZA', { weekday: 'short', day: 'numeric', month: 'short' });
const todayIso = () => iso(new Date());

/** Sprint 18C: exam dates and the revision plan in the app, the same as the website. */
export default function RevisionScreen() {
  const t = useT();
  const tk = (k: string) => t(k as Parameters<typeof t>[0]);
  const { world } = useWorld();
  const c = world.colors;
  const { learner, learnerToken, guardianToken } = useSession();
  const token = learnerToken ?? guardianToken;
  const base = learner ? `/learners/${learner.uuid}` : null;
  const [v, setV] = useState<RevisionView | null>(null);
  const [subjects, setSubjects] = useState<{ code: string; name: string }[]>([]);
  const [draft, setDraft] = useState<{ subject: string; label: string; date: string }[]>([]);
  const [picking, setPicking] = useState<{ kind: 'exam' | 'session'; key: string | number; value: string } | null>(null);
  const [error, setError] = useState<string | null>(null);
  const take = (x: RevisionView) => { setV(x); setDraft(x.exams.map((e) => ({ subject: e.subject_code, label: e.label ?? '', date: e.date }))); };
  useEffect(() => {
    if (!base) return;
    request<{ data: RevisionView }>('GET', `${base}/revision`, undefined, token).then((r) => take(r.data)).catch((e) => setError(messageOf(e)));
    request<{ data: ExamOptions }>('GET', `${base}/exams`, undefined, token).then((r) => setSubjects(r.data.subjects)).catch(() => undefined);
  }, [base, token]);
  const call = (method: 'PUT' | 'POST', path: string, body?: Record<string, unknown>) => {
    if (!base) return;
    setError(null);
    request<{ data: RevisionView }>(method, `${base}/revision${path}`, body ?? {}, token).then((r) => take(r.data)).catch((e) => setError(messageOf(e)));
  };
  const byDay = useMemo(() => {
    const m = new Map<string, RevisionSession[]>();
    for (const s of v?.sessions ?? []) m.set(s.date, [...(m.get(s.date) ?? []), s]);
    return Array.from(m.entries());
  }, [v]);
  const today = todayIso();
  const onPick = (e: DateTimePickerEvent, d?: Date) => {
    const p = picking;
    setPicking(Platform.OS === 'ios' && e.type !== 'dismissed' ? p : null);
    if (!p || !d || e.type === 'dismissed') return;
    if (p.kind === 'exam') setDraft(draft.map((x, j) => (j === p.key ? { ...x, date: iso(d) } : x)));
    else call('PUT', `/sessions/${p.key}`, { date: iso(d) });
  };
  const chip = (label: string, on: boolean, onPress: () => void, key: string) => (
    <Pressable key={key} accessibilityRole="button" accessibilityState={{ selected: on }} onPress={onPress} style={[styles.chip, { borderColor: on ? c.primary : c.border, backgroundColor: on ? c.accentSoft : c.surface }]}>
      <Text style={[styles.small, { color: c.text, fontFamily: fontFamily.bodyBold }]}>{label}</Text>
    </Pressable>
  );
  const box = [styles.section, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }];

  return (
    <WorldScreen>
      <Pressable accessibilityRole="link" onPress={() => (router.canGoBack() ? router.back() : router.replace('/'))} style={{ minHeight: 40, justifyContent: 'center' }}>
        <Text style={[styles.bold, { color: c.accentText }]}>← {t('rev.open')}</Text>
      </Pressable>
      <Text accessibilityRole="header" style={[styles.h1, { color: c.text }]}>{t('rev.open')}</Text>
      <Text style={[styles.body, { color: c.text }]}>{t('rev.intro')}</Text>
      {error && <Text accessibilityRole="alert" style={[styles.bold, { color: c.accentText }]}>{error}</Text>}
      {v && (
        <View style={box}>
          <Text style={[styles.h2, { color: c.text }]}>{t('rev.exams')}</Text>
          {v.suggested.length > 0 && <Button variant="ghost" label={`📅 ${t('rev.suggest', { date: dayName(v.suggested[0].date) })}`} onPress={() => call('POST', '/suggested')} />}
          {draft.map((d, i) => (
            <View key={i} style={[styles.exam, { backgroundColor: c.backgroundAlt }]}>
              <View style={styles.wrap}>{subjects.map((s) => chip(s.name, d.subject === s.code, () => setDraft(draft.map((x, j) => (j === i ? { ...x, subject: s.code } : x))), s.code))}</View>
              <TextInput value={d.label} onChangeText={(x) => setDraft(draft.map((y, j) => (j === i ? { ...y, label: x } : y)))} maxLength={60} placeholder={t('rev.label')} placeholderTextColor={c.textMuted} accessibilityLabel={t('rev.label')} style={[styles.input, { borderColor: c.border, color: c.text }]} />
              <View style={styles.wrap}>
                <Button variant="ghost" label={d.date ? dayName(d.date) : t('rev.date')} onPress={() => setPicking({ kind: 'exam', key: i, value: d.date || today })} />
                <Pressable accessibilityRole="button" onPress={() => setDraft(draft.filter((_, j) => j !== i))}><Text style={[styles.link, { color: c.text }]}>{t('rev.remove')}</Text></Pressable>
              </View>
            </View>
          ))}
          <Pressable accessibilityRole="button" onPress={() => setDraft([...draft, { subject: subjects[0]?.code ?? '', label: '', date: '' }])}><Text style={[styles.link, { color: c.text }]}>+ {t('rev.addExam')}</Text></Pressable>
          <Button label={t('rev.save')} disabled={draft.some((d) => !d.subject || !d.date)} onPress={() => call('PUT', '/exams', { exams: draft.map((d) => ({ subject: d.subject, label: d.label || null, date: d.date })) })} />
        </View>
      )}
      {v && (
        <View style={{ gap: 10 }}>
          <Text style={[styles.h2, { color: c.text }]}>{t('rev.plan')}</Text>
          {byDay.length === 0 && <Text style={[styles.body, { color: c.text }]}>{t('rev.none')}</Text>}
          {byDay.map(([date, list]) => (
            <View key={date} style={[box, date === today && { borderColor: c.primary, borderWidth: 2 }]}>
              <Text style={[styles.bold, { color: c.text }]}>{date === today ? `${t('rev.today')} · ` : ''}{dayName(date)}</Text>
              {list.map((s) => (
                <View key={s.uuid} style={[styles.exam, { backgroundColor: c.backgroundAlt, opacity: s.status === 'planned' ? 1 : 0.6 }]}>
                  <Text style={[styles.bold, { color: c.text }]}>{s.subject} · {s.topic.title}</Text>
                  <Text style={[styles.small, { color: c.textMuted }]}>{tk(`rev.round.${s.round}`)} · {t('rev.min', { n: s.minutes })}{s.reason ? ` · ${s.reason}` : ''}</Text>
                  {s.status === 'planned' ? (
                    <View style={styles.wrap}>
                      {date <= today && <Button label={t('rev.start')} onPress={() => { call('PUT', `/sessions/${s.uuid}`, { status: 'done' }); router.push(`/coach/${s.topic.uuid}`); }} />}
                      <Pressable accessibilityRole="button" onPress={() => call('PUT', `/sessions/${s.uuid}`, { status: 'done' })}><Text style={[styles.link, { color: c.text }]}>{t('rev.done')}</Text></Pressable>
                      <Pressable accessibilityRole="button" onPress={() => call('PUT', `/sessions/${s.uuid}`, { status: 'skipped' })}><Text style={[styles.link, { color: c.text }]}>{t('rev.skip')}</Text></Pressable>
                      <Pressable accessibilityRole="button" onPress={() => setPicking({ kind: 'session', key: s.uuid, value: s.date })}><Text style={[styles.link, { color: c.text }]}>{t('rev.move')}…</Text></Pressable>
                    </View>
                  ) : <Text style={[styles.bold, { color: c.text }]}>{s.status === 'done' ? '✓' : '–'}</Text>}
                </View>
              ))}
            </View>
          ))}
        </View>
      )}
      {picking && <DateTimePicker value={new Date(`${picking.value}T12:00:00`)} mode="date" minimumDate={new Date()} onChange={onPick} />}
    </WorldScreen>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading, fontSize: 28 },
  h2: { fontFamily: fontFamily.heading, fontSize: 20 },
  body: { fontFamily: fontFamily.body, fontSize: 16, lineHeight: 22 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  small: { fontFamily: fontFamily.body, fontSize: 13 },
  link: { fontFamily: fontFamily.bodyBold, fontSize: 13, textDecorationLine: 'underline', paddingVertical: 8 },
  section: { borderWidth: 1, padding: 14, gap: 8 },
  exam: { padding: 10, borderRadius: 12, gap: 6 },
  wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 6, alignItems: 'center' },
  chip: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 6 },
  input: { borderWidth: 1, borderRadius: 10, padding: 8, fontFamily: fontFamily.body, fontSize: 15 },
});
