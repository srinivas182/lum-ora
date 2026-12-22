import { lessonTime, rands } from '@lumora/core';
import { router } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { RateLesson, RatingLine } from '@/components/help-now';
import { Button, WorldScreen } from '@/components/ui';
import { useT } from '@/i18n/use-t';
import { messageOf, request, type LessonView, type MentorCard, type MentorsHome } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

/**
 * Sprint 20B: mentors in the app, the same as the website: matched to the
 * Strength Map and saved careers, ages 13–18, the parent approves every
 * learner booking, recorded room, mentor's notes afterwards.
 */
export default function MentorsScreen() {
  const t = useT();
  const tk = (k: string, v?: Record<string, string | number>) => t(k as Parameters<typeof t>[0], v);
  const { world } = useWorld();
  const c = world.colors;
  const { learner, learnerToken, guardianToken } = useSession();
  const token = learnerToken ?? guardianToken;
  const base = learner ? `/learners/${learner.uuid}` : null;
  const [home, setHome] = useState<MentorsHome | null>(null);
  const [free, setFree] = useState(false);
  const [open, setOpen] = useState<MentorCard | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const load = useCallback(() => {
    if (!base) return;
    request<{ data: MentorsHome }>('GET', `${base}/mentors${free ? '?free=1' : ''}`, undefined, token).then((r) => setHome(r.data)).catch((e) => setError(messageOf(e)));
  }, [base, free, token]);
  useEffect(load, [load]);
  const choose = (m: MentorCard) => { if (base) request<{ data: MentorCard }>('GET', `${base}/mentors/${m.id}`, undefined, token).then((r) => setOpen(r.data)).catch((e) => setError(messageOf(e))); };
  const box = [styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }];
  const sessions = home ? [...home.sessions.upcoming, ...home.sessions.past.slice(0, 8)] : [];

  return (
    <WorldScreen>
      <Pressable accessibilityRole="link" onPress={() => (router.canGoBack() ? router.back() : router.replace('/'))} style={{ minHeight: 40, justifyContent: 'center' }}>
        <Text style={[styles.bold, { color: c.accentText }]}>← {t('men.title')}</Text>
      </Pressable>
      <Text accessibilityRole="header" style={[styles.h1, { color: c.text }]}>🧭 {t('men.title')}</Text>
      <Text style={[styles.body, { color: c.text }]}>{t('men.intro')}</Text>
      {error && <Text accessibilityRole="alert" style={[styles.bold, { color: c.accentText }]}>{error}</Text>}
      {message && <Text accessibilityLiveRegion="polite" style={[styles.bold, { color: c.text, backgroundColor: c.accentSoft, padding: 10, borderRadius: 12 }]}>{message}</Text>}
      {home && home.top_areas.length > 0 && <Text style={[styles.small, { color: c.text }]}>{t('men.matched', { areas: home.top_areas.map((a) => a.name).join(', ') })}</Text>}
      <Pressable accessibilityRole="checkbox" accessibilityState={{ checked: free }} onPress={() => setFree(!free)} style={[styles.chip, { borderColor: c.border, backgroundColor: free ? c.accentSoft : c.surface }]}>
        <Text style={[styles.small, { color: c.text, fontFamily: fontFamily.bodyBold }]}>{free ? '☑' : '☐'} {t('men.freeOnly')}</Text>
      </Pressable>
      {home?.mentors.length === 0 && <View style={box}><Text style={[styles.body, { color: c.text }]}>{t('men.none')}</Text></View>}
      {home?.mentors.map((m) => (
        <View key={m.id} style={box}>
          <Text style={[styles.h2, { color: c.text }]}>{m.name}</Text>
          <Text style={[styles.bold, { color: c.text }]}>{m.job_title}{m.organisation ? ` · ${m.organisation}` : ''}</Text>
          {(m.why_areas?.length || m.why_careers?.length) ? <Text style={[styles.small, { color: c.accentText }]}>✨ {[m.why_areas?.length ? t('men.whyAreas', { areas: m.why_areas.join(', ') }) : '', m.why_careers?.length ? t('men.whyCareers', { careers: m.why_careers.join(', ') }) : ''].filter(Boolean).join(' · ')}</Text> : null}
          {!!m.story && <Text style={[styles.small, { color: c.text }]}>{m.story}</Text>}
          {m.rating?.average != null && <RatingLine rating={m.rating} color={c.textMuted} />}
          <Text style={[styles.bold, { color: c.text }]}>{m.volunteer ? t('men.free') : t('men.price', { n: rands(m.price_30) })}</Text>
          <Button label={t('men.book')} onPress={() => choose(m)} />
          {open?.id === m.id && base && <Book base={base} token={token} mentor={open} onBooked={(l) => { setOpen(null); setMessage(l.status === 'awaiting_parent' ? t('men.asked') : t('men.booked')); load(); }} onError={setError} />}
        </View>
      ))}
      {home && (
        <View style={box}>
          <Text style={[styles.h2, { color: c.text }]}>{t('men.sessions')}</Text>
          <Text style={[styles.small, { color: c.textMuted }]}>{t('men.rules', { n: home.per_week })}</Text>
          {sessions.length === 0 && <Text style={[styles.small, { color: c.textMuted }]}>{t('men.noSessions')}</Text>}
          {sessions.map((l) => (
            <View key={l.uuid} style={[styles.session, { backgroundColor: c.backgroundAlt }]}>
              <Text style={[styles.bold, { color: c.text }]}>{lessonTime(l.starts_at)}</Text>
              <Text style={[styles.small, { color: c.text }]}>{l.focus} · {l.teacher.name} · {tk(`tch.st.${l.status}`)}</Text>
              {l.can_join && learner && <Button label={t('room.join')} onPress={() => router.push({ pathname: '/lesson-room/[uuid]', params: { uuid: l.uuid, learner: learner.uuid } })} />}
              {!!l.notes && <Text style={[styles.small, { color: c.text }]}>{`${t('men.notes')}: ${l.notes.summary}${l.notes.next_steps ? `\n${t('men.next')}: ${l.notes.next_steps}` : ''}`}</Text>}
              {base && <RateLesson base={base} token={token} lesson={l} onDone={() => { setMessage(t('rate.thanks')); load(); }} />}
            </View>
          ))}
        </View>
      )}
    </WorldScreen>
  );
}

function Book({ base, token, mentor, onBooked, onError }: { base: string; token: string | null; mentor: MentorCard; onBooked: (l: LessonView) => void; onError: (e: string) => void }) {
  const t = useT();
  const { world } = useWorld();
  const c = world.colors;
  const [minutes, setMinutes] = useState<30 | 60>(30);
  const [slot, setSlot] = useState('');
  const [focus, setFocus] = useState('');
  const [busy, setBusy] = useState(false);
  const slots = mentor.slots?.[String(minutes) as '30' | '60'] ?? [];
  const chip = (on: boolean) => [styles.chip, { borderColor: c.border, backgroundColor: on ? c.accentSoft : c.surface }];
  const book = () => {
    setBusy(true);
    request<{ data: LessonView }>('POST', `${base}/mentoring`, { mentor_id: mentor.id, focus, starts_at: slot, minutes }, token).then((r) => onBooked(r.data)).catch((e) => onError(messageOf(e))).finally(() => setBusy(false));
  };
  return (
    <View style={{ gap: 8 }}>
      <Text style={[styles.bold, { color: c.text }]}>{t('men.focus')}</Text>
      <TextInput value={focus} onChangeText={setFocus} maxLength={120} placeholder={t('men.focusHint')} placeholderTextColor={c.textMuted} accessibilityLabel={t('men.focus')} style={[styles.input, { borderColor: c.border, color: c.text }]} />
      <View style={styles.wrap}>{([30, 60] as const).map((m) => <Pressable key={m} accessibilityRole="button" accessibilityState={{ selected: minutes === m }} onPress={() => { setMinutes(m); setSlot(''); }} style={chip(minutes === m)}><Text style={[styles.small, { color: c.text }]}>{t('men.minutes', { n: m })}</Text></Pressable>)}</View>
      {slots.length === 0 ? <Text style={[styles.small, { color: c.text }]}>{t('men.noSlots')}</Text> : (
        <View style={styles.wrap}>{slots.slice(0, 10).map((s) => <Pressable key={s} accessibilityRole="button" accessibilityState={{ selected: slot === s }} onPress={() => setSlot(s)} style={chip(slot === s)}><Text style={[styles.small, { color: c.text }]}>{lessonTime(s)}</Text></Pressable>)}</View>
      )}
      <Text style={[styles.small, { color: c.text }]}>{t('men.safety')}</Text>
      <Button label={mentor.volunteer ? t('men.askFree') : t('men.askPaid', { n: rands(minutes === 30 ? mentor.price_30 : mentor.price_60) })} loading={busy} disabled={!slot || focus.trim().length < 3} onPress={book} />
    </View>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading, fontSize: 28 },
  h2: { fontFamily: fontFamily.heading, fontSize: 21 },
  body: { fontFamily: fontFamily.body, fontSize: 16, lineHeight: 22 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  small: { fontFamily: fontFamily.body, fontSize: 13, lineHeight: 18 },
  card: { borderWidth: 1, padding: 14, gap: 8 },
  session: { padding: 10, borderRadius: 12, gap: 4 },
  wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  chip: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 6, alignSelf: 'flex-start' },
  input: { borderWidth: 1, borderRadius: 10, padding: 8, fontFamily: fontFamily.body, fontSize: 15 },
});
