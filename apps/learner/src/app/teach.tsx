import { lessonTime, rands } from '@lumora/core';
import * as DocumentPicker from 'expo-document-picker';
import { useCallback, useEffect, useState } from 'react';
import { Alert, Pressable, ScrollView, StyleSheet, Switch, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { Button, Field, Input, Notice } from '@/components/ui';
import { messageOf, request, type LessonLists, type LessonView, type TeacherDuty, type TeacherRating, type TeacherReview } from '@/lib/api';
import { router } from 'expo-router';
import { useSession } from '@/session/session';
import { fontFamily } from '@/theme/world';

interface Doc { kind: string; label: string; uploaded: boolean; id?: number; name?: string; size?: number; status: string | null; note?: string | null }
interface Profile {
  status: string; display_name: string | null; bio: string | null; subjects: string[]; grades: string[]; languages: string[]; province: string | null; hourly_rate: number | null;
  sace_number: string | null; demo_url: string | null; demo_notes: string | null; decision_note: string | null; documents: Doc[]; missing: string[];
  // Sprint 20A: mentors.
  kind: 'teacher' | 'mentor'; job_title: string | null; organisation: string | null; areas: string[]; careers: string[]; volunteer: boolean;
}
interface Options { subjects: { code: string; name: string }[]; grades: { code: string; name: string }[]; languages: string[]; provinces: Record<string, string>; rate: { min: number; max: number }; max_mb: number; areas: { key: string; name: string; icon: string }[]; careers: { slug: string; title: string }[] }
interface Payload { profile: Profile; options: Options }

const LANG: Record<string, string> = { en: 'English', zu: 'isiZulu', xh: 'isiXhosa', af: 'Afrikaans', st: 'Sesotho', tn: 'Setswana', nso: 'Sepedi', ts: 'Xitsonga', ss: 'siSwati', ve: 'Tshivenda', nr: 'isiNdebele' };
const STATUS: Record<string, string> = {
  draft: 'Complete the four steps, then send your application.',
  submitted: 'Application sent. The Lumora team is checking your documents and demo lesson, usually within 5 working days.',
  changes_requested: 'Lumora asked for changes. See the note, update what’s needed and send again.',
  approved: 'You’re approved to teach on Lumora. Set your hours below; learners can book you in them.',
  rejected: 'Your application was not approved.',
  suspended: 'Your teaching on Lumora is paused. Please contact support.',
};
const STEPS = ['About you', 'What you teach', 'Documents', 'Demo lesson'];
// Sprint 20A: mentors apply on the same screen, with their own steps and wording (same as the website).
const MENTOR_STEPS = ['About you', 'What you can talk about', 'Documents', 'Intro call'];
const MENTOR_STATUS: Record<string, string> = {
  submitted: 'Application sent. The Lumora team is checking your documents and will set up a short intro call, usually within 5 working days.',
  approved: 'You’re approved to mentor on Lumora. Learners aged 13–18 can find you. Set your free times below.',
  suspended: 'Your mentoring on Lumora is paused. Please contact support.',
};

/**
 * The teacher's application (Sprint 16B), the same steps as the website:
 * profile, subjects and rate, four vetting documents (PDF or photo), a demo
 * lesson link, then send. Teachers use the app's own neutral look, not a
 * learner world.
 */
export default function TeachScreen() {
  const { account, guardianToken, signOut } = useSession();
  const [data, setData] = useState<Payload | null>(null);
  const [form, setForm] = useState<Profile | null>(null);
  const [step, setStep] = useState(0);
  const [error, setError] = useState<string | null>(null);
  const [note, setNote] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [careerQuery, setCareerQuery] = useState('');

  const load = (p: Payload) => { setData(p); setForm(p.profile); };
  const mentor = form?.kind === 'mentor';
  const steps = mentor ? MENTOR_STEPS : STEPS;
  useEffect(() => {
    request<{ data: Payload }>('GET', '/teacher/profile', undefined, guardianToken).then((r) => load(r.data)).catch((e) => setError(messageOf(e)));
  }, [guardianToken]);

  const editable = !!form && ['draft', 'changes_requested'].includes(form.status);
  const run = async (task: () => Promise<void>) => {
    setBusy(true);
    setError(null);
    setNote(null);
    try { await task(); } catch (e) { setError(messageOf(e)); } finally { setBusy(false); }
  };
  const save = (next?: number) => run(async () => {
    if (!form) return;
    const r = await request<{ data: Payload }>('PUT', '/teacher/profile', {
      display_name: form.display_name, bio: form.bio, subjects: form.subjects, grades: form.grades, languages: form.languages, province: form.province,
      hourly_rate: form.hourly_rate, sace_number: form.sace_number, demo_url: form.demo_url, demo_notes: form.demo_notes,
      ...(mentor ? { job_title: form.job_title, organisation: form.organisation, areas: form.areas, careers: form.careers, volunteer: form.volunteer } : {}),
    }, guardianToken);
    load(r.data);
    setNote('Saved.');
    if (next !== undefined) setStep(next);
  });
  const upload = (kind: string) => run(async () => {
    const picked = await DocumentPicker.getDocumentAsync({ type: ['application/pdf', 'image/jpeg', 'image/png'], copyToCacheDirectory: true, multiple: false });
    if (picked.canceled || !picked.assets[0]) return;
    const a = picked.assets[0];
    const form = new FormData();
    form.append('file', { uri: a.uri, name: a.name, type: a.mimeType ?? 'application/pdf' } as unknown as Blob);
    load((await request<{ data: Payload }>('POST', `/teacher/documents/${kind}`, form, guardianToken)).data);
  });
  const submit = () => run(async () => { load((await request<{ data: Payload }>('POST', '/teacher/submit', {}, guardianToken)).data); });
  const toggle = (list: string[], v: string) => (list.includes(v) ? list.filter((x) => x !== v) : [...list, v]);
  const chips = (title: string, items: [string, string][], value: string[], onToggle: (v: string) => void, disabled = false) => (
    <View style={{ gap: 6 }}>
      {!!title && <Text style={styles.label}>{title}</Text>}
      <View style={styles.wrap}>
        {items.map(([k, label]) => (
          <Pressable key={k} accessibilityRole="button" accessibilityState={{ selected: value.includes(k), disabled }} disabled={disabled} onPress={() => onToggle(k)}
            style={[styles.chip, value.includes(k) && styles.chipOn]}>
            <Text style={styles.chipText}>{label}</Text>
          </Pressable>
        ))}
      </View>
    </View>
  );

  return (
    <SafeAreaView style={styles.safe}>
      <ScrollView contentContainerStyle={styles.page} keyboardShouldPersistTaps="handled">
        <View style={styles.header}>
          <Text style={styles.brand} accessibilityRole="header">{mentor ? 'Mentor on Lumora' : 'Teach on Lumora'}</Text>
          <Pressable accessibilityRole="button" onPress={() => void signOut()}><Text style={styles.link}>Sign out</Text></Pressable>
        </View>
        <Text style={styles.small}>{account?.name}</Text>
        {data && form && (
          <View style={{ gap: 14 }}>
            <Notice tone={form.status === 'approved' ? 'success' : ['rejected', 'suspended'].includes(form.status) ? 'error' : 'info'}>{(mentor ? MENTOR_STATUS[form.status] : undefined) ?? STATUS[form.status] ?? ''}</Notice>
            {form.status === 'approved' && <Teaching token={guardianToken} />}
            {!!form.decision_note && ['changes_requested', 'rejected', 'suspended'].includes(form.status) && <Notice tone="info">{`Note from Lumora: ${form.decision_note}`}</Notice>}
            <View style={styles.wrap}>
              {steps.map((s, i) => (
                <Pressable key={s} accessibilityRole="tab" accessibilityState={{ selected: step === i }} onPress={() => setStep(i)} style={[styles.chip, step === i && styles.stepOn]}>
                  <Text style={[styles.chipText, step === i && { color: '#FFFFFF' }]}>{i + 1}. {s}</Text>
                </Pressable>
              ))}
            </View>
            {error && <Notice tone="error">{error}</Notice>}
            {note && <Text accessibilityLiveRegion="polite" style={styles.label}>{note}</Text>}

            {step === 0 && (
              <View style={styles.card}>
                <Field label="Name learners will see"><Input editable={editable} value={form.display_name ?? ''} maxLength={120} onChangeText={(v) => setForm({ ...form, display_name: v })} /></Field>
                {mentor && <Field label="What you do" hint="For example: Civil engineer, Nurse, Graphic designer."><Input editable={editable} value={form.job_title ?? ''} maxLength={120} onChangeText={(v) => setForm({ ...form, job_title: v })} /></Field>}
                {mentor && <Field label="Where you work or study (optional)"><Input editable={editable} value={form.organisation ?? ''} maxLength={120} onChangeText={(v) => setForm({ ...form, organisation: v || null })} /></Field>}
                <Field label={mentor ? 'Your story' : 'About you'} hint={mentor ? 'How you got where you are, and what you wish you had known at 15.' : 'Your teaching experience and how you help learners.'}><Input multiline value={form.bio ?? ''} maxLength={1200} onChangeText={(v) => setForm({ ...form, bio: v })} style={{ minHeight: 110 }} /></Field>
                {chips('Province', Object.entries(data.options.provinces), form.province ? [form.province] : [], (v) => setForm({ ...form, province: v }), !editable)}
                {!mentor && <Field label="SACE registration number" hint="We check it against your certificate."><Input editable={editable} keyboardType="number-pad" value={form.sace_number ?? ''} maxLength={12} onChangeText={(v) => setForm({ ...form, sace_number: v.replace(/\D/g, '') })} /></Field>}
                <Button label="Save and continue" loading={busy} onPress={() => void save(1)} />
              </View>
            )}

            {step === 1 && mentor && (
              <View style={styles.card}>
                {chips('Strength areas you can talk about (up to 4)', data.options.areas.map((a) => [a.key, `${a.icon} ${a.name}`]), form.areas, (v) => setForm({ ...form, areas: toggle(form.areas, v).slice(0, 4) }), !editable)}
                {chips('Careers you know well (tap to remove)', form.careers.map((c) => [c, data.options.careers.find((x) => x.slug === c)?.title ?? c]), form.careers, (v) => setForm({ ...form, careers: form.careers.filter((x) => x !== v) }))}
                {form.careers.length < 6 && (
                  <View style={{ gap: 6 }}>
                    <Field label="Add a career"><Input value={careerQuery} placeholder="Type to search" onChangeText={setCareerQuery} /></Field>
                    {careerQuery.trim().length > 1 && chips('', data.options.careers.filter((c) => !form.careers.includes(c.slug) && c.title.toLowerCase().includes(careerQuery.trim().toLowerCase())).slice(0, 8).map((c) => [c.slug, c.title]), [], (v) => { setForm({ ...form, careers: [...form.careers, v] }); setCareerQuery(''); })}
                  </View>
                )}
                {chips('Languages you speak', data.options.languages.map((l) => [l, LANG[l] ?? l]), form.languages, (v) => setForm({ ...form, languages: toggle(form.languages, v) }))}
                {chips('Volunteer or paid', [['volunteer', 'Volunteer (free for families)'], ['paid', 'Paid, like lessons']], [form.volunteer ? 'volunteer' : 'paid'], (v) => setForm({ ...form, volunteer: v === 'volunteer', hourly_rate: v === 'volunteer' ? null : form.hourly_rate }))}
                {!form.volunteer && (
                  <Field label={`Your rate per hour (R${data.options.rate.min}–R${data.options.rate.max})`} hint="A 30-minute session costs half.">
                    <Input keyboardType="number-pad" value={form.hourly_rate?.toString() ?? ''} onChangeText={(v) => setForm({ ...form, hourly_rate: v ? Number(v.replace(/\D/g, '')) : null })} />
                  </Field>
                )}
                <Button label="Save and continue" loading={busy} onPress={() => void save(2)} />
              </View>
            )}

            {step === 1 && !mentor && (
              <View style={styles.card}>
                {chips('Subjects (up to 8)', data.options.subjects.map((s) => [s.code, s.name]), form.subjects, (v) => setForm({ ...form, subjects: toggle(form.subjects, v) }), !editable)}
                {chips('Grades', data.options.grades.map((g) => [g.code, g.name]), form.grades, (v) => setForm({ ...form, grades: toggle(form.grades, v) }), !editable)}
                {chips('Languages you teach in', data.options.languages.map((l) => [l, LANG[l] ?? l]), form.languages, (v) => setForm({ ...form, languages: toggle(form.languages, v) }))}
                <Field label={`Your rate per hour (R${data.options.rate.min}–R${data.options.rate.max})`} hint="A 30-minute lesson costs half.">
                  <Input keyboardType="number-pad" value={form.hourly_rate?.toString() ?? ''} onChangeText={(v) => setForm({ ...form, hourly_rate: v ? Number(v.replace(/\D/g, '')) : null })} />
                </Field>
                <Button label="Save and continue" loading={busy} onPress={() => void save(2)} />
              </View>
            )}

            {step === 2 && (
              <View style={styles.card}>
                <Text style={styles.small}>PDF, JPG or PNG, up to {data.options.max_mb} MB each. Documents are encrypted and only Lumora’s vetting team can open them.</Text>
                {form.documents.map((d) => (
                  <View key={d.kind} style={styles.doc}>
                    <Text style={styles.label}>{d.label}</Text>
                    <Text style={styles.small}>{d.uploaded ? `${d.name} · ${d.status === 'accepted' ? 'Accepted' : d.status === 'rejected' ? 'Please upload again' : 'Waiting for check'}` : 'Not uploaded yet'}</Text>
                    {!!d.note && <Text style={[styles.small, { color: '#B42318' }]}>{d.note}</Text>}
                    {editable && <Button label={d.uploaded ? 'Replace' : 'Upload'} variant="ghost" loading={busy} onPress={() => void upload(d.kind)} />}
                  </View>
                ))}
                <Button label="Continue" onPress={() => setStep(3)} />
              </View>
            )}

            {step === 3 && mentor && (
              <View style={styles.card}>
                <Text style={styles.small}>After you send your application, the Lumora team will set up a short video call (about 20 minutes) to get to know you and talk about keeping young people safe.</Text>
                <Text style={styles.small}>• Learners are aged 13–18, and every booking is approved by their parent.{'\n'}• Sessions happen only in the Lumora room and are recorded. Never share phone numbers, emails or social media.{'\n'}• After each session you write short notes and next steps.</Text>
                {editable && form.missing.length > 0 && <Notice tone="info">{`Still needed: ${form.missing.join(', ')}.`}</Notice>}
                {editable && <Button label="Send my application" loading={busy} disabled={form.missing.length > 0} onPress={() => void submit()} />}
              </View>
            )}

            {step === 3 && !mentor && (
              <View style={styles.card}>
                <Text style={styles.small}>Record a 5–10 minute lesson for one of your grades, as if a learner were with you. Upload it as an unlisted video (YouTube, Vimeo, Google Drive or OneDrive) and paste the link.</Text>
                <Field label="Demo lesson link"><Input editable={editable} autoCapitalize="none" keyboardType="url" value={form.demo_url ?? ''} placeholder="https://" onChangeText={(v) => setForm({ ...form, demo_url: v || null })} /></Field>
                <Field label="What the lesson covers (optional)"><Input editable={editable} value={form.demo_notes ?? ''} maxLength={500} onChangeText={(v) => setForm({ ...form, demo_notes: v || null })} /></Field>
                {editable && <Button label="Save" variant="ghost" loading={busy} onPress={() => void save()} />}
                {editable && form.missing.length > 0 && <Notice tone="info">{`Still needed: ${form.missing.join(', ')}.`}</Notice>}
                {editable && <Button label="Send my application" loading={busy} disabled={form.missing.length > 0} onPress={() => void submit()} />}
              </View>
            )}
          </View>
        )}
      </ScrollView>
    </SafeAreaView>
  );
}

const DAYS = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
interface Window { weekday: number; start: string; end: string }

/** Sprint 17A: an approved teacher's weekly hours (South African time) and lessons. */
function Teaching({ token }: { token: string | null }) {
  const [windows, setWindows] = useState<Window[]>([]);
  const [lessons, setLessons] = useState<LessonLists | null>(null);
  const [note, setNote] = useState<string | null>(null);
  const load = () => {
    request<{ data: { windows: Window[] } }>('GET', '/teacher/availability', undefined, token).then((r) => setWindows(r.data.windows)).catch(() => undefined);
    request<{ data: LessonLists }>('GET', '/teacher/lessons', undefined, token).then((r) => setLessons(r.data)).catch(() => undefined);
  };
  useEffect(load, [token]); // eslint-disable-line react-hooks/exhaustive-deps
  const save = async () => {
    setNote(null);
    try {
      setWindows((await request<{ data: { windows: Window[] } }>('PUT', '/teacher/availability', { windows }, token)).data.windows);
      setNote('Hours saved.');
    } catch (e) { setNote(messageOf(e)); }
  };
  const cancel = (l: LessonView) => Alert.alert('Cancel this lesson?', 'The family gets their money back.', [
    { text: 'Keep it', style: 'cancel' },
    { text: 'Cancel lesson', style: 'destructive', onPress: () => void request('POST', `/teacher/lessons/${l.uuid}/cancel`, { reason: 'Cancelled by the teacher' }, token).then(load) },
  ]);
  const set = (i: number, patch: Partial<Window>) => setWindows(windows.map((x, j) => (j === i ? { ...x, ...patch } : x)));
  return (
    <View style={{ gap: 12 }}>
      <Duty token={token} onAccepted={load} />
      <Earnings token={token} />
      <View style={styles.card}>
        <Text style={styles.label}>Your weekly hours</Text>
        <Text style={styles.small}>South African time, e.g. 16:00 to 18:00. Learners book 30 or 60 minutes inside these hours.</Text>
        {windows.map((w, i) => (
          <View key={i} style={[styles.doc, { gap: 8 }]}>
            <View style={styles.wrap}>
              {DAYS.map((d, k) => (
                <Pressable key={d} accessibilityRole="button" accessibilityState={{ selected: w.weekday === k + 1 }} onPress={() => set(i, { weekday: k + 1 })} style={[styles.chip, w.weekday === k + 1 && styles.stepOn]}>
                  <Text style={[styles.chipText, w.weekday === k + 1 && { color: '#FFFFFF' }]}>{d}</Text>
                </Pressable>
              ))}
            </View>
            <View style={[styles.wrap, { alignItems: 'center' }]}>
              <Input value={w.start} onChangeText={(v) => set(i, { start: v })} maxLength={5} keyboardType="numbers-and-punctuation" accessibilityLabel="From" style={{ minWidth: 80 }} />
              <Text style={styles.small}>to</Text>
              <Input value={w.end} onChangeText={(v) => set(i, { end: v })} maxLength={5} keyboardType="numbers-and-punctuation" accessibilityLabel="To" style={{ minWidth: 80 }} />
              <Pressable accessibilityRole="button" onPress={() => setWindows(windows.filter((_, j) => j !== i))}><Text style={styles.link}>Remove</Text></Pressable>
            </View>
          </View>
        ))}
        <Button label="Add hours" variant="ghost" onPress={() => setWindows([...windows, { weekday: 1, start: '16:00', end: '18:00' }])} />
        <Button label="Save hours" onPress={() => void save()} />
        {note && <Text style={styles.label}>{note}</Text>}
      </View>
      <View style={styles.card}>
        <Text style={styles.label}>Lessons</Text>
        {lessons && lessons.upcoming.length === 0 && <Text style={styles.small}>No lessons booked yet.</Text>}
        {lessons?.upcoming.map((l) => (
          <View key={l.uuid} style={styles.doc}>
            <Text style={styles.label}>{lessonTime(l.starts_at)} · {l.minutes} min</Text>
            <Text style={styles.small}>{l.subject} with {l.learner.first_name} · R{rands(l.price_cents)}</Text>
            {!!l.note && <Text style={styles.small}>“{l.note}”</Text>}
            {!!l.lum_summary && <Text style={styles.small}>From Lum AI: {l.lum_summary}</Text>}
            {l.can_join ? <Button label="Join the lesson" onPress={() => router.push({ pathname: '/lesson-room/[uuid]', params: { uuid: l.uuid, as: 'teacher' } })} />
              : l.status === 'confirmed' && <Text style={styles.small}>The room opens 10 minutes before the start.</Text>}
            {l.can_cancel && <Pressable accessibilityRole="button" onPress={() => cancel(l)}><Text style={styles.link}>Cancel</Text></Pressable>}
          </View>
        ))}
        {lessons && lessons.past.length > 0 && <Text style={styles.label}>Earlier · write notes</Text>}
        {lessons?.past.filter((l) => !['cancelled', 'refunded', 'awaiting_parent'].includes(l.status)).slice(0, 10).map((l) => <PastSession key={l.uuid} l={l} token={token} onSaved={load} />)}
      </View>
    </View>
  );
}

/** Sprint 20B: notes and next steps after a session (the same as the website; links to careers and skills are added on the website). */
function PastSession({ l, token, onSaved }: { l: LessonView; token: string | null; onSaved: () => void }) {
  const [open, setOpen] = useState(false);
  const [summary, setSummary] = useState(l.notes?.summary ?? '');
  const [next, setNext] = useState(l.notes?.next_steps ?? '');
  const [error, setError] = useState<string | null>(null);
  const save = () => {
    setError(null);
    request('PUT', `/teacher/lessons/${l.uuid}/notes`, { summary, next_steps: next || null, links: l.notes?.links ?? [] }, token).then(() => { setOpen(false); onSaved(); }).catch((e) => setError(messageOf(e)));
  };
  return (
    <View style={styles.doc}>
      <Text style={styles.small}>{lessonTime(l.starts_at)} · {l.subject} with {l.learner.first_name}</Text>
      {!!l.notes && !open && <Text style={styles.small}>Notes: {l.notes.summary}</Text>}
      <Pressable accessibilityRole="button" onPress={() => setOpen(!open)}><Text style={styles.link}>{l.notes ? 'Edit notes' : 'Write notes'}</Text></Pressable>
      {open && (
        <View style={{ gap: 8 }}>
          <Field label="What you talked about"><Input multiline value={summary} maxLength={2000} onChangeText={setSummary} style={{ minHeight: 80 }} /></Field>
          <Field label="Next steps for the learner"><Input multiline value={next} maxLength={1000} onChangeText={setNext} style={{ minHeight: 60 }} /></Field>
          {error && <Notice tone="error">{error}</Notice>}
          <Button label="Save notes" disabled={summary.trim().length < 10} onPress={save} />
        </View>
      )}
    </View>
  );
}

/** Sprint 18A: Help Now duty, incoming requests and ratings (the same as the website). */
function Duty({ token, onAccepted }: { token: string | null; onAccepted: () => void }) {
  const [duty, setDuty] = useState<TeacherDuty | null>(null);
  const [reviews, setReviews] = useState<{ summary: TeacherRating; reviews: TeacherReview[] } | null>(null);
  const [error, setError] = useState<string | null>(null);
  const load = useCallback(() => { request<{ data: TeacherDuty }>('GET', '/teacher/duty', undefined, token).then((r) => setDuty(r.data)).catch(() => undefined); }, [token]);
  useEffect(() => { load(); request<{ data: { summary: TeacherRating; reviews: TeacherReview[] } }>('GET', '/teacher/reviews', undefined, token).then((r) => setReviews(r.data)).catch(() => undefined); }, [load, token]);
  useEffect(() => { if (!duty?.on_duty) return; const t = setInterval(load, 8000); return () => clearInterval(t); }, [duty?.on_duty, load]);
  if (!duty) return null;
  const accept = (uuid: string) => {
    setError(null);
    request<{ data: LessonView }>('POST', `/teacher/help-requests/${uuid}/accept`, {}, token)
      .then((r) => { onAccepted(); router.push({ pathname: '/lesson-room/[uuid]', params: { uuid: r.data.uuid, as: 'teacher' } }); })
      .catch((e) => { setError(messageOf(e)); load(); });
  };
  return (
    <View style={styles.card}>
      <View style={styles.wrap}>
        <Text style={[styles.label, { flex: 1 }]}>⚡ Help Now</Text>
        <Switch accessibilityLabel="I'm on duty" value={duty.on_duty} onValueChange={(on) => { request<{ data: TeacherDuty }>('PUT', '/teacher/duty', { on }, token).then((r) => setDuty(r.data)).catch((e) => setError(messageOf(e))); }} trackColor={{ true: '#039855', false: '#E3E7EE' }} />
      </View>
      <Text style={styles.small}>{duty.on_duty && duty.until ? `On duty until ${new Date(duty.until).toLocaleTimeString('en-ZA', { hour: '2-digit', minute: '2-digit' })}. Learners can ask you for 15-minute help.` : 'Go on duty to get 15-minute Help Now sessions in your subjects. Duty ends after 4 hours.'}</Text>
      {error && <Text style={[styles.small, { color: '#B42318' }]}>{error}</Text>}
      {duty.on_duty && duty.requests.length === 0 && <Text style={styles.small}>No one is asking right now.</Text>}
      {duty.requests.map((r) => (
        <View key={r.uuid} style={[styles.doc, { backgroundColor: '#FFFAEB' }]}>
          <Text style={styles.label}>{r.subject} · Grade {r.grade} · {r.first_name}</Text>
          <Text style={styles.small}>“{r.question}”</Text>
          {!!r.lum_summary && <Text style={styles.small}>From Lum AI: {r.lum_summary}</Text>}
          <Button label={`Accept · you earn R${rands(r.net_cents)}`} onPress={() => accept(r.uuid)} />
        </View>
      ))}
      {reviews && <Text style={styles.label}>Your ratings {reviews.summary.average !== null ? `· ★ ${reviews.summary.average.toFixed(1)} (${reviews.summary.count})` : `· ${reviews.summary.count} so far (shown from 3)`}</Text>}
      {reviews?.reviews.filter((r) => r.comment).slice(0, 5).map((r) => <Text key={r.id} style={styles.small}>{'★'.repeat(r.rating)} “{r.comment}”{r.reply ? `\nYou replied: ${r.reply}` : ''}</Text>)}
    </View>
  );
}

interface EarningsData { bank: { holder: string; bank: string; branch_code: string; account_type: string; last4: string } | null; waiting_cents: number; released_cents: number; payouts: { month: string; lessons: number; net_cents: number; status: string; paid_at: string | null }[] }

/** Sprint 17B: earnings after Lumora's commission, payouts and bank details (account number never shown again). */
function Earnings({ token }: { token: string | null }) {
  const [data, setData] = useState<EarningsData | null>(null);
  const [bank, setBank] = useState({ holder: '', bank: '', branch_code: '', account_type: 'savings', account_number: '' });
  const [editing, setEditing] = useState(false);
  const [note, setNote] = useState<string | null>(null);
  useEffect(() => { request<{ data: EarningsData }>('GET', '/teacher/earnings', undefined, token).then((r) => setData(r.data)).catch(() => undefined); }, [token]);
  const save = async () => {
    setNote(null);
    try {
      setData((await request<{ data: EarningsData }>('PUT', '/teacher/bank', bank, token)).data);
      setEditing(false);
      setBank({ ...bank, account_number: '' });
      setNote('Bank details saved.');
    } catch (e) { setNote(messageOf(e)); }
  };
  if (!data) return null;
  return (
    <View style={styles.card}>
      <Text style={styles.label}>Earnings</Text>
      <Text style={styles.small}>After Lumora’s commission. Lessons are released 48 hours after they end; payouts are paid by EFT early each month.</Text>
      <Text style={styles.label}>Waiting: R{rands(data.waiting_cents)} · Next payout: R{rands(data.released_cents)}</Text>
      {data.payouts.map((p) => <Text key={p.month} style={styles.small}>{p.month} · {p.lessons} lessons · R{rands(p.net_cents)} · {p.status === 'paid' ? `paid ${p.paid_at}` : 'to be paid'}</Text>)}
      <Text style={styles.label}>Bank account</Text>
      {data.bank && !editing ? (
        <View style={styles.wrap}>
          <Text style={styles.small}>{data.bank.holder} · {data.bank.bank} ···{data.bank.last4}</Text>
          <Pressable accessibilityRole="button" onPress={() => { if (data.bank) setBank({ ...data.bank, account_number: '' }); setEditing(true); }}><Text style={styles.link}>Change</Text></Pressable>
        </View>
      ) : (
        <View style={{ gap: 8 }}>
          <Field label="Account holder"><Input value={bank.holder} onChangeText={(v) => setBank({ ...bank, holder: v })} /></Field>
          <Field label="Bank"><Input value={bank.bank} placeholder="e.g. Capitec" onChangeText={(v) => setBank({ ...bank, bank: v })} /></Field>
          <Field label="Branch code"><Input keyboardType="number-pad" maxLength={6} value={bank.branch_code} onChangeText={(v) => setBank({ ...bank, branch_code: v.replace(/\D/g, '') })} /></Field>
          <View style={styles.wrap}>
            {(['savings', 'cheque', 'transmission'] as const).map((k) => (
              <Pressable key={k} accessibilityRole="button" accessibilityState={{ selected: bank.account_type === k }} onPress={() => setBank({ ...bank, account_type: k })} style={[styles.chip, bank.account_type === k && styles.chipOn]}>
                <Text style={styles.chipText}>{k === 'cheque' ? 'Cheque / current' : k[0].toUpperCase() + k.slice(1)}</Text>
              </Pressable>
            ))}
          </View>
          <Field label="Account number"><Input keyboardType="number-pad" maxLength={16} value={bank.account_number} onChangeText={(v) => setBank({ ...bank, account_number: v.replace(/\D/g, '') })} /></Field>
          <Button label="Save bank details" onPress={() => void save()} />
        </View>
      )}
      {note && <Text style={styles.label}>{note}</Text>}
    </View>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: '#F6F7F9' },
  page: { padding: 20, gap: 12 },
  header: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  brand: { fontFamily: fontFamily.heading, fontSize: 24, color: '#17202D' },
  link: { fontFamily: fontFamily.bodyBold, fontSize: 14, color: '#647084' },
  label: { fontFamily: fontFamily.bodyBold, fontSize: 15, color: '#17202D' },
  small: { fontFamily: fontFamily.body, fontSize: 13, lineHeight: 19, color: '#647084' },
  card: { backgroundColor: '#FFFFFF', borderRadius: 20, borderWidth: 1, borderColor: '#E3E7EE', padding: 16, gap: 12 },
  wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  chip: { borderWidth: 1, borderColor: '#E3E7EE', backgroundColor: '#FFFFFF', borderRadius: 999, paddingHorizontal: 12, paddingVertical: 7 },
  chipOn: { backgroundColor: '#FFF1C2', borderColor: '#17202D' },
  stepOn: { backgroundColor: '#17202D', borderColor: '#17202D' },
  chipText: { fontFamily: fontFamily.bodyBold, fontSize: 13, color: '#17202D' },
  doc: { borderRadius: 14, backgroundColor: '#F6F7F9', padding: 12, gap: 6 },
});
