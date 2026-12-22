import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Button, WorldScreen } from '@/components/ui';
import { useT } from '@/i18n/use-t';
import { messageOf, request, type ExamOptions, type ExamView } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

/** Sprint 18B: tests and mock exams in the app, the same as the website. */
export default function ExamsScreen() {
  const t = useT();
  const { world } = useWorld();
  const c = world.colors;
  const { learner, learnerToken, guardianToken } = useSession();
  const token = learnerToken ?? guardianToken;
  const base = learner ? `/learners/${learner.uuid}/exams` : null;
  const [o, setO] = useState<ExamOptions | null>(null);
  const [kind, setKind] = useState<'term' | 'timed' | 'mock'>('term');
  const [subject, setSubject] = useState('');
  const [term, setTerm] = useState(1);
  const [minutes, setMinutes] = useState(40);
  const [topics, setTopics] = useState<{ uuid: string; title: string }[]>([]);
  const [picked, setPicked] = useState<string[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => { if (base) request<{ data: ExamOptions }>('GET', base, undefined, token).then((r) => { setO(r.data); setSubject(r.data.subjects[0]?.code ?? ''); }).catch((e) => setError(messageOf(e))); }, [base, token]);
  useEffect(() => {
    if (!base || !subject) return;
    setPicked([]);
    request<{ data: { uuid: string; title: string }[] }>('GET', `${base}/topics?subject=${subject}`, undefined, token).then((r) => setTopics(r.data)).catch(() => setTopics([]));
  }, [base, subject, token]);

  const start = (body: Record<string, unknown>) => {
    if (!base) return;
    setBusy(true);
    setError(null);
    request<{ data: ExamView }>('POST', base, body, token).then((r) => router.push({ pathname: '/exam/[uuid]', params: { uuid: r.data.uuid } })).catch((e) => setError(messageOf(e))).finally(() => setBusy(false));
  };
  const chip = (label: string, on: boolean, onPress: () => void, key: string) => (
    <Pressable key={key} accessibilityRole="button" accessibilityState={{ selected: on }} onPress={onPress} style={[styles.chip, { borderColor: on ? c.primary : c.border, backgroundColor: on ? c.accentSoft : c.surface }]}>
      <Text style={[styles.small, { color: c.text, fontFamily: fontFamily.bodyBold }]}>{label}</Text>
    </Pressable>
  );
  const grade12 = learner?.grade?.code === '12';

  return (
    <WorldScreen>
      <Pressable accessibilityRole="link" onPress={() => (router.canGoBack() ? router.back() : router.replace('/'))} style={{ minHeight: 40, justifyContent: 'center' }}>
        <Text style={[styles.bold, { color: c.accentText }]}>← {t('exam.open')}</Text>
      </Pressable>
      <Text accessibilityRole="header" style={[styles.h1, { color: c.text }]}>{t('exam.open')}</Text>
      <Text style={[styles.body, { color: c.text }]}>{t('exam.intro')}</Text>
      <Pressable accessibilityRole="link" onPress={() => router.push('/revision')}><Text style={[styles.bold, { color: c.accentText, textDecorationLine: 'underline' }]}>🗓️ {t('rev.open')}</Text></Pressable>
      {error && <Text accessibilityRole="alert" style={[styles.bold, { color: c.accentText }]}>{error}</Text>}
      {o && !o.allowed && <Text style={[styles.bold, styles.note, { backgroundColor: c.accentSoft, color: c.text }]}>{t('exam.premium')}</Text>}
      {o?.open && <Button label={`▶ ${t('exam.carryOn', { title: o.open.title })}`} onPress={() => router.push({ pathname: '/exam/[uuid]', params: { uuid: o.open!.uuid } })} />}
      {o && o.allowed && !o.open && (
        <View style={[styles.section, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
          <View style={styles.wrap}>
            {chip(`📅 ${t('exam.term')}`, kind === 'term', () => setKind('term'), 'term')}
            {chip(`⏱️ ${t('exam.timed')}`, kind === 'timed', () => setKind('timed'), 'timed')}
            {grade12 && chip(`🎓 ${t('exam.mock')}`, kind === 'mock', () => setKind('mock'), 'mock')}
          </View>
          {kind !== 'mock' && (
            <>
              <Text style={[styles.bold, { color: c.text }]}>{t('exam.subject')}</Text>
              <View style={styles.wrap}>{o.subjects.map((s) => chip(s.name, subject === s.code, () => setSubject(s.code), s.code))}</View>
            </>
          )}
          {kind === 'term' && (
            <>
              <Text style={[styles.small, { color: c.text }]}>{t('exam.termBody', { n: o.term_minutes })}</Text>
              <View style={styles.wrap}>{[1, 2, 3, 4].map((n) => chip(`${t('exam.termPick')} ${n}`, term === n, () => setTerm(n), String(n)))}</View>
              <Button label={t('exam.start')} disabled={busy || !subject} onPress={() => start({ kind: 'term', subject, term })} />
            </>
          )}
          {kind === 'timed' && (
            <>
              <Text style={[styles.bold, { color: c.text }]}>{t('exam.topics')}</Text>
              <View style={styles.wrap}>{topics.map((tp) => chip(tp.title, picked.includes(tp.uuid), () => setPicked(picked.includes(tp.uuid) ? picked.filter((x) => x !== tp.uuid) : [...picked, tp.uuid].slice(0, 8)), tp.uuid))}</View>
              <Text style={[styles.bold, { color: c.text }]}>{t('exam.length')}</Text>
              <View style={styles.wrap}>{o.timed_minutes.map((m) => chip(t('exam.min', { n: m }), minutes === m, () => setMinutes(m), String(m)))}</View>
              <Button label={t('exam.start')} disabled={busy || picked.length === 0} onPress={() => start({ kind: 'timed', subject, topics: picked, minutes })} />
            </>
          )}
          {kind === 'mock' && (
            <>
              <Text style={[styles.small, { color: c.text }]}>{t('exam.mockBody')}</Text>
              {o.papers.length === 0 && <Text style={[styles.small, { color: c.text }]}>{t('exam.none')}</Text>}
              {o.papers.map((p) => (
                <View key={p.id} style={[styles.paper, { backgroundColor: c.backgroundAlt }]}>
                  <View style={{ flex: 1 }}>
                    <Text style={[styles.bold, { color: c.text }]}>{p.title}</Text>
                    <Text style={[styles.small, { color: c.textMuted }]}>{Math.floor(p.minutes / 60)}h{p.minutes % 60 ? ` ${p.minutes % 60}m` : ''} · {t('exam.marks', { n: p.marks })}</Text>
                  </View>
                  <Button label={t('exam.start')} disabled={busy} onPress={() => start({ kind: 'mock', paper: p.id })} />
                </View>
              ))}
            </>
          )}
        </View>
      )}
      {o && o.history.length > 0 && (
        <View style={[styles.section, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
          <Text style={[styles.h2, { color: c.text }]}>{t('exam.history')}</Text>
          {o.history.map((h) => (
            <Pressable key={h.uuid} accessibilityRole="link" onPress={() => router.push({ pathname: '/exam/[uuid]', params: { uuid: h.uuid } })} style={styles.row}>
              <Text style={[styles.small, { color: c.text, flex: 1 }]}>{h.title}</Text>
              <Text style={[styles.small, { color: c.text, fontFamily: fontFamily.bodyBold }]}>{h.percent !== null ? `${Math.round(h.percent)}% · ${t('exam.level', { n: h.level ?? 1 })}` : ''}</Text>
            </Pressable>
          ))}
        </View>
      )}
    </WorldScreen>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading, fontSize: 28 },
  h2: { fontFamily: fontFamily.heading, fontSize: 20 },
  body: { fontFamily: fontFamily.body, fontSize: 16, lineHeight: 22 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  small: { fontFamily: fontFamily.body, fontSize: 13 },
  note: { padding: 10, borderRadius: 12 },
  section: { borderWidth: 1, padding: 16, gap: 10 },
  wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  chip: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 7 },
  paper: { flexDirection: 'row', alignItems: 'center', gap: 8, padding: 10, borderRadius: 12 },
  row: { flexDirection: 'row', gap: 8, paddingVertical: 6, minHeight: 40, alignItems: 'center' },
});
