import { lessonTime, rands, sastDay } from '@lumora/core';
import { router } from 'expo-router';
import { useCallback, useEffect, useMemo, useState } from 'react';
import { Alert, Linking, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { HelpNowCard, RateLesson, RatingLine } from '@/components/help-now';
import { WorldScreen } from '@/components/ui';
import { useT } from '@/i18n/use-t';
import { messageOf, request, type AskTeacherHome, type LessonView, type TeacherDetail } from '@/lib/api';
import { handoff as handoffStore, type Handoff } from '@/lib/handoff';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

const LANG: Record<string, string> = { en: 'English', zu: 'isiZulu', xh: 'isiXhosa', af: 'Afrikaans', st: 'Sesotho', tn: 'Setswana', nso: 'Sepedi', ts: 'Xitsonga', ss: 'siSwati', ve: 'Tshivenda', nr: 'isiNdebele' };

/**
 * Ask a Teacher (Sprint 17A), the same as the website: find a checked
 * teacher, pick a free time, book (under 13 the grown-up approves), and see
 * your lessons. The price is held from the family lesson wallet.
 */
export default function TeachersScreen() {
  const t = useT();
  const tk = (key: string) => t(key as Parameters<typeof t>[0]);
  const { world } = useWorld();
  const c = world.colors;
  const { learner, learnerToken, guardianToken } = useSession();
  const token = learnerToken ?? guardianToken;
  const base = learner ? `/learners/${learner.uuid}` : null;
  const [home, setHome] = useState<AskTeacherHome | null>(null);
  const [subject, setSubject] = useState('');
  const [subjects, setSubjects] = useState<{ code: string; name: string }[]>([]);
  const [open, setOpen] = useState<TeacherDetail | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [disputing, setDisputing] = useState<string | null>(null);
  const [reason, setReason] = useState('');
  const [handoff, setHandoff] = useState<Handoff | null>(() => handoffStore.get());
  useEffect(() => { if (handoff?.subject) setSubject(handoff.subject); }, []); // eslint-disable-line react-hooks/exhaustive-deps
  const dropHandoff = () => { handoffStore.set(null); setHandoff(null); };
  const watch = (l: LessonView) => { if (base) request<{ data: { url: string } }>('GET', `${base}/lessons/${l.uuid}/recording`, undefined, token).then((r) => Linking.openURL(r.data.url)).catch((e) => setError(messageOf(e))); };

  const load = useCallback(() => {
    if (!base) return;
    request<{ data: AskTeacherHome }>('GET', `${base}/teachers${subject ? `?subject=${subject}` : ''}`, undefined, token).then((r) => {
      setHome(r.data);
      if (!subject) setSubjects(Array.from(new Map(r.data.teachers.flatMap((x) => x.subjects).map((s) => [s.code, s])).values()).sort((a, b) => a.name.localeCompare(b.name)));
    }).catch((e) => setError(messageOf(e)));
  }, [base, subject, token]);
  useEffect(load, [load]);

  const cancel = (l: LessonView) => {
    const go = () => { if (base) request('POST', `${base}/lessons/${l.uuid}/cancel`, {}, token).then(load).catch((e) => setError(messageOf(e))); };
    if (l.free_cancel) go();
    else Alert.alert(t('tch.cancel'), t('tch.cancelLate'), [{ text: t('cv.remove'), style: 'cancel' }, { text: t('tch.cancel'), style: 'destructive', onPress: go }]);
  };
  const box = { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg };
  const chip = (label: string, on: boolean, onPress: () => void, key: string) => (
    <Pressable key={key} accessibilityRole="button" accessibilityState={{ selected: on }} onPress={onPress} style={[styles.chip, { borderColor: on ? c.primary : c.border, backgroundColor: on ? c.accentSoft : c.surface }]}>
      <Text style={[styles.small, { color: c.text, fontFamily: fontFamily.bodyBold }]}>{label}</Text>
    </Pressable>
  );

  return (
    <WorldScreen>
      <Pressable accessibilityRole="link" onPress={() => (open ? setOpen(null) : router.canGoBack() ? router.back() : router.replace('/'))} style={{ minHeight: 40, justifyContent: 'center' }}>
        <Text style={[styles.bold, { color: c.accentText }]}>← {open ? t('tch.back') : t('tch.title')}</Text>
      </Pressable>
      {!open && <Text style={[styles.h1, { color: c.text }]} accessibilityRole="header">{t('tch.title')}</Text>}
      {!open && <Text style={[styles.body, { color: c.text }]}>{t('tch.intro')}</Text>}
      {message && <Text accessibilityLiveRegion="polite" style={[styles.bold, styles.note, { backgroundColor: c.accentSoft, color: c.text }]}>{message}</Text>}
      {error && <Text accessibilityRole="alert" style={[styles.bold, { color: c.accentText }]}>{error}</Text>}
      {handoff && !open && (
        <View style={[styles.note, { backgroundColor: c.backgroundAlt }]}>
          <Text style={[styles.bold, { color: c.text }]}>{t('room.handoffTitle')}</Text>
          <Text style={[styles.small, { color: c.text }]}>“{handoff.summary}”</Text>
          <Pressable accessibilityRole="button" onPress={dropHandoff}><Text style={[styles.small, { color: c.accentText, fontFamily: fontFamily.bodyBold }]}>{t('room.handoffDrop')}</Text></Pressable>
        </View>
      )}
      {home && open && base && <Booking teacher={open} home={home} base={base} token={token} lumSummary={handoff?.summary ?? null} onDone={(m) => { setOpen(null); setMessage(m); dropHandoff(); load(); }} />}
      {home && !open && base && learner && <HelpNowCard base={base} token={token} summary={handoff?.summary ?? null} learnerUuid={learner.uuid} />}
      {home && !open && (
        <View style={{ gap: 12 }}>
          <View style={styles.wrap}>
            {chip(t('tch.any'), !subject, () => setSubject(''), 'any')}
            {subjects.map((s) => chip(s.name, subject === s.code, () => setSubject(s.code), s.code))}
          </View>
          {home.teachers.length === 0 && <Text style={[styles.bold, { color: c.text }]}>{t('tch.none')}</Text>}
          {home.teachers.map((x) => (
            <View key={x.id} style={[styles.section, box]}>
              <View style={styles.row}>
                <Text style={[styles.initials, { backgroundColor: c.accentSoft, color: c.text }]}>{x.initials}</Text>
                <View style={{ flex: 1 }}>
                  <Text style={[styles.h2, { color: c.text }]}>{x.name}</Text>
                  <Text style={[styles.small, { color: c.text }]}>{x.subjects.map((s) => s.name).join(', ')}</Text>
                </View>
              </View>
              <Text style={[styles.small, { color: c.textMuted }]}>{t('tch.languages', { langs: x.languages.map((l) => LANG[l] ?? l).join(', ') })}</Text>
              <RatingLine rating={x.rating} color={c.text} />
              <Text style={[styles.bold, { color: c.text }]}>{t('tch.rate', { n: x.hourly_rate })} · {x.next_free ? t('tch.next', { when: lessonTime(x.next_free) }) : t('tch.noTimes')}</Text>
              <Pressable accessibilityRole="button" onPress={() => { if (base) request<{ data: TeacherDetail }>('GET', `${base}/teachers/${x.id}`, undefined, token).then((r) => setOpen(r.data)).catch((e) => setError(messageOf(e))); }}
                style={[styles.button, { backgroundColor: c.primary, minHeight: world.touchTarget }]}>
                <Text style={[styles.bold, { color: c.onPrimary }]}>{t('tch.view')}</Text>
              </Pressable>
            </View>
          ))}
          <View style={[styles.section, box]}>
            <Text style={[styles.h2, { color: c.text }]}>{t('tch.lessons')}</Text>
            <Text style={[styles.bold, { color: c.text }]}>{t('tch.wallet', { n: rands(home.wallet_cents) })}</Text>
            {home.lessons.upcoming.length + home.lessons.past.length === 0 && <Text style={[styles.small, { color: c.textMuted }]}>{t('tch.noLessons')}</Text>}
            {home.lessons.upcoming.map((l) => (
              <View key={l.uuid} style={[styles.note, { backgroundColor: c.backgroundAlt }]}>
                <Text style={[styles.bold, { color: c.text }]}>{lessonTime(l.starts_at)}</Text>
                <Text style={[styles.small, { color: c.text }]}>{l.subject} {t('tch.with', { name: l.teacher.name })} · {tk(`tch.st.${l.status}`)}</Text>
                {l.can_join && learner && (
                  <Pressable accessibilityRole="button" onPress={() => router.push({ pathname: '/lesson-room/[uuid]', params: { uuid: l.uuid, learner: learner.uuid } })} style={[styles.button, { backgroundColor: c.primary, minHeight: 40 }]}>
                    <Text style={[styles.bold, { color: c.onPrimary }]}>{t('room.join')}</Text>
                  </Pressable>
                )}
                {!l.can_join && l.status === 'confirmed' && <Text style={[styles.small, { color: c.textMuted }]}>{t('room.joinSoon')}</Text>}
                {l.can_cancel && <Pressable accessibilityRole="button" onPress={() => cancel(l)}><Text style={[styles.small, { color: c.accentText, fontFamily: fontFamily.bodyBold }]}>{l.free_cancel ? t('tch.cancelFree') : t('tch.cancel')}</Text></Pressable>}
              </View>
            ))}
            {home.lessons.past.slice(0, 8).map((l) => (
              <View key={l.uuid}>
                <Text style={[styles.small, { color: c.text }]}>{lessonTime(l.starts_at)} · {l.subject} · {tk(`tch.st.${l.status}`)}</Text>
                {base && <RateLesson base={base} token={token} lesson={l} onDone={() => { setMessage(t('rate.thanks')); load(); }} />}
                {l.has_recording && <Pressable accessibilityRole="button" onPress={() => watch(l)}><Text style={[styles.small, { color: c.accentText, fontFamily: fontFamily.bodyBold }]}>{t('room.watch')}</Text></Pressable>}
                {l.status === 'completed' && !!l.dispute_until && new Date(l.dispute_until) > new Date() && (
                  <Pressable accessibilityRole="button" onPress={() => setDisputing(l.uuid)}><Text style={[styles.small, { color: c.accentText, fontFamily: fontFamily.bodyBold }]}>{t('tch.question2')}</Text></Pressable>
                )}
                {disputing === l.uuid && (
                  <View style={{ gap: 6 }}>
                    <TextInput value={reason} onChangeText={setReason} maxLength={1000} multiline placeholder={t('tch.questionAsk')} placeholderTextColor={c.textMuted} accessibilityLabel={t('tch.questionAsk')} style={[styles.input, { borderColor: c.border, color: c.text }]} />
                    <Pressable accessibilityRole="button" disabled={reason.trim().length < 10} onPress={() => { if (base) request('POST', `${base}/lessons/${l.uuid}/dispute`, { reason }, token).then(() => { setDisputing(null); setReason(''); setMessage(t('tch.questionSent')); load(); }).catch((e) => setError(messageOf(e))); }}
                      style={[styles.button, { backgroundColor: c.primary, minHeight: 40, opacity: reason.trim().length < 10 ? 0.5 : 1 }]}>
                      <Text style={[styles.bold, { color: c.onPrimary }]}>{t('tch.question2')}</Text>
                    </Pressable>
                  </View>
                )}
              </View>
            ))}
          </View>
        </View>
      )}
    </WorldScreen>
  );
}

function Booking({ teacher, home, base, token, onDone, lumSummary }: { teacher: TeacherDetail; home: AskTeacherHome; base: string; token: string | null; onDone: (msg: string) => void; lumSummary: string | null }) {
  const [summary, setSummary] = useState(lumSummary ?? '');
  const t = useT();
  const { world } = useWorld();
  const c = world.colors;
  const [minutes, setMinutes] = useState<30 | 60>(60);
  const [slot, setSlot] = useState<string | null>(null);
  const [subject, setSubject] = useState(teacher.subjects[0]?.code ?? '');
  const [note, setNote] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const price = minutes === 60 ? teacher.price_60 : teacher.price_30;
  const short = !home.needs_parent && home.wallet_cents < price;
  const days = useMemo(() => {
    const m = new Map<string, string[]>();
    for (const s of teacher.slots[String(minutes) as '30' | '60']) m.set(sastDay(s), [...(m.get(sastDay(s)) ?? []), s]);
    return Array.from(m.entries());
  }, [teacher, minutes]);
  const book = async () => {
    if (!slot) return;
    setBusy(true);
    setError(null);
    try {
      const r = await request<{ data: LessonView }>('POST', `${base}/lessons`, { teacher_id: teacher.id, subject, starts_at: slot, minutes, note: note || null, lum_summary: summary.trim() || null }, token);
      onDone(r.data.status === 'awaiting_parent' ? t('tch.requested') : t('tch.booked'));
    } catch (e) {
      setError(messageOf(e));
    } finally {
      setBusy(false);
    }
  };
  const chip = (label: string, on: boolean, onPress: () => void, key: string) => (
    <Pressable key={key} accessibilityRole="button" accessibilityState={{ selected: on }} onPress={onPress} style={[styles.chip, { borderColor: on ? c.primary : c.border, backgroundColor: on ? c.primary : c.surface }]}>
      <Text style={[styles.small, { color: on ? c.onPrimary : c.text, fontFamily: fontFamily.bodyBold }]}>{label}</Text>
    </Pressable>
  );
  return (
    <View style={[styles.section, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]}>
      <View style={styles.row}>
        <Text style={[styles.initials, { backgroundColor: c.accentSoft, color: c.text }]}>{teacher.initials}</Text>
        <View style={{ flex: 1 }}>
          <Text style={[styles.h1, { color: c.text }]}>{teacher.name}</Text>
          <RatingLine rating={teacher.rating} color={c.text} />
          <Text style={[styles.small, { color: c.text }]}>{t('tch.rate', { n: teacher.hourly_rate })}</Text>
        </View>
      </View>
      {!!teacher.bio && <Text style={[styles.body, { color: c.text }]}>{teacher.bio}</Text>}
      <Text style={[styles.bold, { color: c.text }]}>{t('tch.subject')}</Text>
      <View style={styles.wrap}>{teacher.subjects.map((s) => chip(s.name, subject === s.code, () => setSubject(s.code), s.code))}</View>
      <Text style={[styles.bold, { color: c.text }]}>{t('tch.length')}</Text>
      <View style={styles.wrap}>{([30, 60] as const).map((m) => chip(`${t('tch.min', { n: m })} · R${rands(m === 60 ? teacher.price_60 : teacher.price_30)}`, minutes === m, () => { setMinutes(m); setSlot(null); }, String(m)))}</View>
      <Text style={[styles.bold, { color: c.text }]}>{t('tch.pickTime')}</Text>
      {days.length === 0 && <Text style={[styles.small, { color: c.text }]}>{t('tch.noTimes')}</Text>}
      {days.map(([day, times]) => (
        <View key={day} style={{ gap: 4 }}>
          <Text style={[styles.small, { color: c.textMuted, fontFamily: fontFamily.bodyBold }]}>{day}</Text>
          <View style={styles.wrap}>{times.map((s) => chip(lessonTime(s).split(', ')[1] ?? s, slot === s, () => setSlot(s), s))}</View>
        </View>
      ))}
      {lumSummary !== null && (
        <View style={{ gap: 4 }}>
          <Text style={[styles.bold, { color: c.text }]}>{t('room.handoffTitle')}</Text>
          <Text style={[styles.small, { color: c.textMuted }]}>{t('room.handoffBody')}</Text>
          <TextInput value={summary} onChangeText={setSummary} maxLength={1500} multiline accessibilityLabel={t('room.handoffTitle')} style={[styles.input, { borderColor: c.border, color: c.text }]} />
        </View>
      )}
      <TextInput value={note} onChangeText={setNote} maxLength={500} multiline placeholder={t('tch.question')} placeholderTextColor={c.textMuted} accessibilityLabel={t('tch.question')}
        style={[styles.input, { borderColor: c.border, color: c.text }]} />
      <Text style={[styles.small, { color: c.text, fontFamily: home.needs_parent ? fontFamily.bodyBold : fontFamily.body }]}>{home.needs_parent ? t('tch.needsParent') : t('tch.wallet', { n: rands(home.wallet_cents) })}</Text>
      {short && <Text style={[styles.bold, { color: c.accentText }]}>{t('tch.walletLow')}</Text>}
      {error && <Text accessibilityRole="alert" style={[styles.bold, { color: c.accentText }]}>{error}</Text>}
      <Pressable accessibilityRole="button" disabled={!slot || busy || short} onPress={() => void book()} style={[styles.button, { backgroundColor: c.primary, minHeight: world.touchTarget, opacity: !slot || busy || short ? 0.5 : 1 }]}>
        <Text style={[styles.bold, { color: c.onPrimary }]}>{t('tch.book', { price: rands(price) })}</Text>
      </Pressable>
    </View>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading, fontSize: 24 },
  h2: { fontFamily: fontFamily.heading, fontSize: 18 },
  body: { fontFamily: fontFamily.body, fontSize: 15, lineHeight: 22 },
  small: { fontFamily: fontFamily.body, fontSize: 13, lineHeight: 19 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  section: { borderWidth: 1, padding: 12, gap: 8 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 10 },
  wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  chip: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 7 },
  note: { borderRadius: 12, padding: 10, gap: 2 },
  initials: { width: 48, height: 48, borderRadius: 24, textAlign: 'center', lineHeight: 48, fontFamily: fontFamily.heading, fontSize: 18, overflow: 'hidden' },
  input: { borderWidth: 1, borderRadius: 12, padding: 10, minHeight: 70, fontFamily: fontFamily.body, fontSize: 15 },
  button: { borderRadius: 16, alignItems: 'center', justifyContent: 'center', paddingHorizontal: 16 },
});
