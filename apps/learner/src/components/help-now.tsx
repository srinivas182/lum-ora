import { lessonTime } from '@lumora/core';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Linking, Pressable, StyleSheet, Text, TextInput, View } from 'react-native';
import { Card, Row, Toggle } from '@/components/grown-up-ui';
import { Button } from '@/components/ui';
import { tr } from '@/i18n/tr';
import { messageOf, request, type HelpNowHome, type HelpRequestView, type Learner, type LessonLists, type LessonView, type TeacherRating } from '@/lib/api';
import { fontFamily, useWorld } from '@/theme/world';

/**
 * Sprint 18A in the app, the same as the website: Help Now for learners,
 * star ratings for verified sessions, the rating line on teacher cards and the
 * parent's lessons card (switch for under-13s, recordings, ratings).
 */

export function HelpNowCard({ base, token, summary, learnerUuid }: { base: string; token: string | null; summary?: string | null; learnerUuid: string }) {
  const { world } = useWorld();
  const c = world.colors;
  const [home, setHome] = useState<HelpNowHome | null>(null);
  const [subject, setSubject] = useState('');
  const [question, setQuestion] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [now, setNow] = useState(() => Date.now());
  const load = () => { request<{ data: HelpNowHome }>('GET', `${base}/help-now`, undefined, token).then((r) => { setHome(r.data); setSubject((s) => s || r.data.subjects[0]?.code || ''); }).catch((e) => setError(messageOf(e))); };
  useEffect(load, [base, token]); // eslint-disable-line react-hooks/exhaustive-deps
  const req = home?.request ?? null;
  useEffect(() => {
    if (req?.status !== 'open') return;
    const tick = setInterval(() => setNow(Date.now()), 1000);
    const poll = setInterval(() => { request<{ data: HelpRequestView }>('GET', `${base}/help-now/${req.uuid}`, undefined, token).then((r) => setHome((h) => (h ? { ...h, request: r.data } : h))).catch(() => undefined); }, 4000);
    return () => { clearInterval(tick); clearInterval(poll); };
  }, [req?.uuid, req?.status, base, token]);
  if (!home) return null;
  const price = home.price_cents / 100;
  const ask = () => { setError(null); request<{ data: HelpRequestView }>('POST', `${base}/help-now`, { subject, question, lum_summary: summary ?? null }, token).then((r) => setHome({ ...home, request: r.data })).catch((e) => setError(messageOf(e))); };
  const short = home.wallet_cents < home.price_cents;
  return (
    <View style={[styles.box, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }]} accessibilityLiveRegion="polite">
      <Text style={[styles.h2, { color: c.text }]} accessibilityRole="header">⚡ {tr('help.title')}</Text>
      <Text style={[styles.small, { color: c.text }]}>{tr('help.intro', { n: home.minutes })}</Text>
      {home.teachers_on_duty > 0 && <Text style={[styles.small, { color: c.textMuted }]}>{tr('help.onDuty', { n: home.teachers_on_duty })}</Text>}
      {!home.allowed ? <Text style={[styles.bold, { color: c.text }]}>{tr('help.needsParent')}</Text>
        : req?.status === 'open' ? (
          <View style={{ gap: 6 }}>
            <Text style={[styles.bold, { color: c.text }]}>{tr('help.waiting', { s: Math.max(0, Math.round((new Date(req.expires_at).getTime() - now) / 1000)) })}</Text>
            <Pressable accessibilityRole="button" onPress={() => { request('POST', `${base}/help-now/${req.uuid}/cancel`, {}, token).then(load).catch(() => undefined); }}><Text style={[styles.link, { color: c.accentText }]}>{tr('help.cancel')}</Text></Pressable>
          </View>
        ) : req?.status === 'matched' && req.lesson?.can_join ? (
          <View style={{ gap: 6 }}>
            <Text style={[styles.bold, { color: c.text }]}>{tr('help.matched', { name: req.lesson.teacher.name })}</Text>
            <Button label={tr('help.join')} onPress={() => router.push({ pathname: '/lesson-room/[uuid]', params: { uuid: req.lesson!.uuid, learner: learnerUuid } })} />
          </View>
        ) : home.teachers_on_duty === 0 || home.subjects.length === 0 ? <Text style={[styles.small, { color: c.text }]}>{tr('help.noneOnDuty')}</Text> : (
          <View style={{ gap: 8 }}>
            {req?.status === 'expired' && <Text style={[styles.bold, { color: c.text }]}>{tr('help.expired')}</Text>}
            <View style={styles.wrap}>
              {home.subjects.map((s) => (
                <Pressable key={s.code} accessibilityRole="button" accessibilityState={{ selected: subject === s.code }} onPress={() => setSubject(s.code)} style={[styles.chip, { borderColor: subject === s.code ? c.primary : c.border, backgroundColor: subject === s.code ? c.accentSoft : c.surface }]}>
                  <Text style={[styles.small, { color: c.text, fontFamily: fontFamily.bodyBold }]}>{s.name}</Text>
                </Pressable>
              ))}
            </View>
            <TextInput value={question} onChangeText={setQuestion} maxLength={1000} multiline placeholder={tr('help.question')} placeholderTextColor={c.textMuted} accessibilityLabel={tr('help.question')} style={[styles.input, { borderColor: c.border, color: c.text }]} />
            {short && <Text style={[styles.bold, { color: c.accentText }]}>{tr('help.walletLow', { price })}</Text>}
            <Button label={tr('help.ask', { price })} disabled={question.trim().length < 5 || !subject || short} onPress={ask} />
          </View>
        )}
      {error && <Text accessibilityRole="alert" style={[styles.bold, { color: c.accentText }]}>{error}</Text>}
    </View>
  );
}

export function RateLesson({ base, token, lesson, onDone }: { base: string; token: string | null; lesson: LessonView; onDone: () => void }) {
  const [open, setOpen] = useState(false);
  const [stars, setStars] = useState(0);
  const [comment, setComment] = useState('');
  const [error, setError] = useState<string | null>(null);
  if (!lesson.can_review) return null;
  if (!open) return <Pressable accessibilityRole="button" onPress={() => setOpen(true)}><Text style={styles.link}>{tr('rate.cta')}</Text></Pressable>;
  return (
    <View style={{ gap: 6 }}>
      <Text style={styles.bold}>{tr('rate.title')}</Text>
      <View style={styles.wrap} accessibilityRole="radiogroup">
        {[1, 2, 3, 4, 5].map((n) => (
          <Pressable key={n} accessibilityRole="radio" accessibilityState={{ checked: stars === n }} accessibilityLabel={tr('rate.stars', { n })} onPress={() => setStars(n)} hitSlop={6}>
            <Text style={{ fontSize: 30, color: n <= stars ? '#F5B301' : '#C9CED6' }}>★</Text>
          </Pressable>
        ))}
      </View>
      <TextInput value={comment} onChangeText={setComment} maxLength={500} multiline placeholder={tr('rate.comment')} accessibilityLabel={tr('rate.comment')} style={[styles.input, { borderColor: '#E3E7EE', color: '#17202D' }]} />
      <Button label={tr('rate.send')} disabled={stars === 0} onPress={() => { request('POST', `${base}/lessons/${lesson.uuid}/review`, { rating: stars, comment: comment.trim() || null }, token).then(onDone).catch((e) => setError(messageOf(e))); }} />
      {error && <Text accessibilityRole="alert" style={[styles.small, { color: '#B42318' }]}>{error}</Text>}
    </View>
  );
}

export function RatingLine({ rating, color }: { rating: TeacherRating; color: string }) {
  return rating.average !== null
    ? <Text style={[styles.small, { color, fontFamily: fontFamily.bodyBold }]}><Text style={{ color: '#F5B301' }}>★</Text> {rating.average.toFixed(1)} · {tr('rate.reviews', { n: rating.count })}</Text>
    : <Text style={[styles.small, { color }]}>{tr('rate.new')}</Text>;
}

/** Parent: the child's lessons with teachers (same as the website's tab). */
export function ChildLessonsCard({ learner, token }: { learner: Learner; token: string | null }) {
  const base = `/learners/${learner.uuid}`;
  const [lists, setLists] = useState<LessonLists | null>(null);
  const [helpNow, setHelpNow] = useState(Boolean(learner.help_now_allowed));
  const [error, setError] = useState<string | null>(null);
  const load = () => { request<{ data: { lessons: LessonLists } }>('GET', `${base}/teachers`, undefined, token).then((r) => setLists(r.data.lessons)).catch(() => undefined); };
  useEffect(load, [base, token]); // eslint-disable-line react-hooks/exhaustive-deps
  if (learner.world.key === 'little') return null;
  const all = lists ? [...lists.upcoming, ...lists.past] : [];
  return (
    <Card title={tr('room.lessonsTab')}>
      {learner.age < 13 && (
        <Row label={tr('help.switch', { name: learner.first_name })} detail={tr('help.switchBody')}
          right={<Toggle label={tr('help.switch', { name: learner.first_name })} value={helpNow} onChange={(v) => { setHelpNow(v); request('PUT', `${base}/help-now/setting`, { allowed: v }, token).catch((e) => { setHelpNow(!v); setError(messageOf(e)); }); }} />} />
      )}
      {error && <Text accessibilityRole="alert" style={[styles.small, { color: '#B42318' }]}>{error}</Text>}
      {lists && all.length === 0 && <Text style={styles.small}>{tr('room.noLessons', { name: learner.first_name })}</Text>}
      {all.slice(0, 12).map((l) => (
        <View key={l.uuid} style={styles.lesson}>
          <Text style={styles.bold}>{lessonTime(l.starts_at)} · {l.subject} · {l.teacher.name}</Text>
          <Text style={styles.small}>{tr(`tch.st.${l.status}` as Parameters<typeof tr>[0])}{l.kind === 'help_now' ? ` · ${tr('help.title')}` : ''}</Text>
          {!!l.lum_summary && <Text style={styles.small}>“{l.lum_summary}”</Text>}
          {!!l.notes && <Text style={styles.small}>{`${tr('men.notes')}: ${l.notes.summary}${l.notes.next_steps ? `\n${tr('men.next')}: ${l.notes.next_steps}` : ''}`}</Text>}
          {l.has_recording && <Pressable accessibilityRole="button" onPress={() => { request<{ data: { url: string } }>('GET', `${base}/lessons/${l.uuid}/recording`, undefined, token).then((r) => Linking.openURL(r.data.url)).catch((e) => setError(messageOf(e))); }}><Text style={styles.link}>{tr('room.watch')}</Text></Pressable>}
          <RateLesson base={base} token={token} lesson={l} onDone={load} />
        </View>
      ))}
    </Card>
  );
}

const styles = StyleSheet.create({
  box: { borderWidth: 1, padding: 16, gap: 8 },
  h2: { fontFamily: fontFamily.heading, fontSize: 20 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15, color: '#17202D' },
  small: { fontFamily: fontFamily.body, fontSize: 13, color: '#17202D' },
  link: { fontFamily: fontFamily.bodyBold, fontSize: 13, textDecorationLine: 'underline', color: '#17202D' },
  wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  chip: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 12, paddingVertical: 7 },
  input: { borderWidth: 1, borderRadius: 12, padding: 10, minHeight: 64, fontFamily: fontFamily.body, fontSize: 15, textAlignVertical: 'top' },
  lesson: { gap: 3, paddingVertical: 8, borderTopWidth: 1, borderTopColor: '#E3E7EE' },
});
