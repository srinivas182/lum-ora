import * as DocumentPicker from 'expo-document-picker';
import { useEffect, useState } from 'react';
import { Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { Button, Field, Input, Notice } from '@/components/ui';
import { messageOf, request } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily } from '@/theme/world';

interface Doc { kind: string; label: string; uploaded: boolean; id?: number; name?: string; size?: number; status: string | null; note?: string | null }
interface Profile {
  status: string; display_name: string | null; bio: string | null; subjects: string[]; grades: string[]; languages: string[]; province: string | null; hourly_rate: number | null;
  sace_number: string | null; demo_url: string | null; demo_notes: string | null; decision_note: string | null; documents: Doc[]; missing: string[];
}
interface Options { subjects: { code: string; name: string }[]; grades: { code: string; name: string }[]; languages: string[]; provinces: Record<string, string>; rate: { min: number; max: number }; max_mb: number }
interface Payload { profile: Profile; options: Options }

const LANG: Record<string, string> = { en: 'English', zu: 'isiZulu', xh: 'isiXhosa', af: 'Afrikaans', st: 'Sesotho', tn: 'Setswana', nso: 'Sepedi', ts: 'Xitsonga', ss: 'siSwati', ve: 'Tshivenda', nr: 'isiNdebele' };
const STATUS: Record<string, string> = {
  draft: 'Complete the four steps, then send your application.',
  submitted: 'Application sent. The Lumora team is checking your documents and demo lesson, usually within 5 working days.',
  changes_requested: 'Lumora asked for changes. See the note, update what’s needed and send again.',
  approved: 'You’re approved to teach on Lumora. Bookings open when Ask a Teacher launches.',
  rejected: 'Your application was not approved.',
  suspended: 'Your teaching on Lumora is paused. Please contact support.',
};
const STEPS = ['About you', 'What you teach', 'Documents', 'Demo lesson'];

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

  const load = (p: Payload) => { setData(p); setForm(p.profile); };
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
      <Text style={styles.label}>{title}</Text>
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
          <Text style={styles.brand} accessibilityRole="header">Teach on Lumora</Text>
          <Pressable accessibilityRole="button" onPress={() => void signOut()}><Text style={styles.link}>Sign out</Text></Pressable>
        </View>
        <Text style={styles.small}>{account?.name}</Text>
        {data && form && (
          <View style={{ gap: 14 }}>
            <Notice tone={form.status === 'approved' ? 'success' : ['rejected', 'suspended'].includes(form.status) ? 'error' : 'info'}>{STATUS[form.status] ?? ''}</Notice>
            {!!form.decision_note && ['changes_requested', 'rejected', 'suspended'].includes(form.status) && <Notice tone="info">{`Note from Lumora: ${form.decision_note}`}</Notice>}
            <View style={styles.wrap}>
              {STEPS.map((s, i) => (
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
                <Field label="About you" hint="Your teaching experience and how you help learners."><Input multiline value={form.bio ?? ''} maxLength={1200} onChangeText={(v) => setForm({ ...form, bio: v })} style={{ minHeight: 110 }} /></Field>
                {chips('Province', Object.entries(data.options.provinces), form.province ? [form.province] : [], (v) => setForm({ ...form, province: v }), !editable)}
                <Field label="SACE registration number" hint="We check it against your certificate."><Input editable={editable} keyboardType="number-pad" value={form.sace_number ?? ''} maxLength={12} onChangeText={(v) => setForm({ ...form, sace_number: v.replace(/\D/g, '') })} /></Field>
                <Button label="Save and continue" loading={busy} onPress={() => void save(1)} />
              </View>
            )}

            {step === 1 && (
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

            {step === 3 && (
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
