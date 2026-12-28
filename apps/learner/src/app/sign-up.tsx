import { dateOfBirthProblem, isAcceptablePin, OWN_LOGIN_MIN_AGE, parseDate, worldForBirthDate } from '@lumora/core';
import { worlds } from '@lumora/tokens';
import { router } from 'expo-router';
import { useEffect, useState } from 'react';
import { Platform, Pressable, StyleSheet, Switch, Text, View } from 'react-native';
import { CodeEntry } from '@/components/code-entry';
import { ContactField, contactValue, type ContactMethod } from '@/components/contact-field';
import { AuthShell, Button, CodeBoxes, Field, Input, Notice, PasswordInput, Title, WorldBadge } from '@/components/ui';
import { ApiError, messageOf, request, type Account, type Learner, type OtpChallenge } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily } from '@/theme/world';
import { tr } from '@/i18n/tr';

type Step = 'role' | 'teen' | 'contact' | 'code' | 'about' | 'pin' | 'children' | 'consent' | 'done';
interface Child { first_name: string; day: string; month: string; year: string }
interface ConsentText { purpose: string; required: boolean; title: string; body: string; is_draft: boolean }

const device = Platform.OS === 'web' ? 'Lumora web' : Platform.OS === 'ios' ? 'iPhone or iPad' : 'Android device';
const dobOf = (c: Child) => (c.year && c.month && c.day ? `${c.year}-${c.month.padStart(2, '0')}-${c.day.padStart(2, '0')}` : '');
const numbered: Step[] = ['contact', 'code', 'about', 'pin', 'children', 'consent'];

/** The same stepped family sign-up as the website, native on Android, iOS and the web build. */
export default function SignUp() {
  const { signedIn } = useSession();
  const [step, setStep] = useState<Step>('role');
  // Sprint 16B: teachers sign up here too, then apply on the teacher screen.
  const [joinAs, setJoinAs] = useState<'parent' | 'teacher' | 'mentor'>('parent');
  const [method, setMethod] = useState<ContactMethod>('phone');
  const [contact, setContact] = useState('');
  const [challenge, setChallenge] = useState<OtpChallenge | null>(null);
  const [verification, setVerification] = useState<string | null>(null);
  const [about, setAbout] = useState({ name: '', password: '', accept: false });
  const [refCode, setRefCode] = useState(''); // Sprint 24B: invite or campaign code
  const [session, setSession] = useState<{ token: string; account: Account } | null>(null);
  const [pin, setPin] = useState({ first: '', second: '' });
  const [children, setChildren] = useState<Child[]>([{ first_name: '', day: '', month: '', year: '' }]);
  const [texts, setTexts] = useState<ConsentText[]>([]);
  const [choices, setChoices] = useState<Record<string, boolean>[]>([{}]);
  const [created, setCreated] = useState<Learner[]>([]);
  const [error, setError] = useState<string | undefined>();
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    void request<{ data: ConsentText[] }>('GET', '/consent-texts').then((r) => setTexts(r.data)).catch(() => undefined);
  }, []);

  async function run(task: () => Promise<void>) {
    setBusy(true);
    setError(undefined);
    try {
      await task();
    } catch (e) {
      setError(e instanceof ApiError ? messageOf(e) : e instanceof Error ? e.message : 'Something went wrong.');
    } finally {
      setBusy(false);
    }
  }

  const progress = numbered.indexOf(step) + 1;
  const header = (title: string, sub?: string) => (
    <>
      {progress > 0 && (
        <View style={styles.progress} accessibilityLabel={`Step ${progress} of ${numbered.length}`}>
          {numbered.map((s, i) => <View key={s} style={[styles.bar, i < progress && { backgroundColor: '#17202D' }]} />)}
        </View>
      )}
      <Title sub={sub}>{title}</Title>
    </>
  );

  return (
    <AuthShell>
      {step === 'role' && (
        <>
          <Title sub="Pick the one that fits you best.">Who’s joining?</Title>
          <RoleCard title="Parent or guardian" text="Set up your family and choose what each child can use." onPress={() => { setJoinAs('parent'); setStep('contact'); }} dark />
          <RoleCard title={`I’m ${OWN_LOGIN_MIN_AGE} or older`} text="Ask a parent to set up your account. Only they can give consent." onPress={() => setStep('teen')} />
          <RoleCard title="Teacher" text="Apply to teach on Lumora. We check your ID, qualifications, SACE registration and police clearance." onPress={() => { setJoinAs('teacher'); setStep('contact'); }} />
          <RoleCard title="Mentor" text="Share your career with learners aged 13–18, paid or as a volunteer. We check your ID, police clearance and experience." onPress={() => { setJoinAs('mentor'); setStep('contact'); }} />
          <RoleCard title="School" text="Schools join through Lumora. Contact us at lumora.co.za." onPress={() => setError('Schools are set up by the Lumora team. Contact us on the Lumora website.')} />
          {error && <Notice>{error}</Notice>}
          <Button variant="link" label="Already have an account? Sign in" onPress={() => router.replace('/sign-in')} />
        </>
      )}

      {step === 'teen' && <TeenStart onBack={() => setStep('role')} />}

      {step === 'contact' && (
        <>
          {header('Your number or email', 'We’ll send a code to check it’s you.')}
          <ContactField method={method} onMethod={setMethod} value={contact} onChange={setContact} error={error} />
          <Button label="Send code" loading={busy} onPress={() => run(async () => {
            const { value, error: invalid } = contactValue(method, contact);
            if (!value) throw new Error(invalid);
            setChallenge(await request<OtpChallenge>('POST', '/auth/otp/request', { destination: value, purpose: 'sign_up' }));
            setStep('code');
          })} />
        </>
      )}

      {step === 'code' && challenge && (
        <>
          {header('')}
          <CodeEntry challenge={challenge} onChallenge={setChallenge} onBack={() => setStep('contact')} onVerified={(token) => { setVerification(token); setStep('about'); }} />
        </>
      )}

      {step === 'about' && (
        <>
          {header('About you')}
          <Field label="Your full name"><Input value={about.name} onChangeText={(name) => setAbout({ ...about, name })} textContentType="name" autoComplete="name" /></Field>
          <Field label={method === 'email' ? 'Password' : 'Password (optional)'} hint={method === 'email' ? 'At least 10 characters.' : 'You can always sign in with a code instead.'}>
            <PasswordInput value={about.password} onChangeText={(password) => setAbout({ ...about, password })} textContentType="newPassword" autoComplete="new-password" />
          </Field>
          {joinAs === 'parent' && (
            <Field label={tr('ref.signupCode')}>
              <Input value={refCode} onChangeText={(v: string) => setRefCode(v.toUpperCase())} maxLength={24} autoCapitalize="characters" autoCorrect={false} accessibilityLabel={tr('ref.signupCode')} />
            </Field>
          )}
          <View style={styles.agree}>
            <Switch value={about.accept} onValueChange={(accept) => setAbout({ ...about, accept })} accessibilityLabel="I agree to the terms and privacy policy" />
            <Text style={styles.agreeText}>{joinAs === 'teacher' ? 'I agree to the Lumora terms and privacy policy, and that Lumora will check my ID, qualifications, SACE registration and police clearance before I can teach.' : joinAs === 'mentor' ? 'I agree to the Lumora terms and privacy policy, and that Lumora will check my ID, police clearance and experience before I can mentor.' : 'I agree to the Lumora terms and privacy policy, and I am the parent or legal guardian of the children I add.'}</Text>
          </View>
          {error && <Notice tone="error">{error}</Notice>}
          <Button label="Continue" loading={busy} onPress={() => run(async () => {
            if (!about.name.trim()) throw new Error('Enter your name.');
            if (!about.accept) throw new Error('Please agree to the terms and privacy policy.');
            const res = await request<{ token: string; account: Account }>('POST', '/auth/register', {
              verification_token: verification, name: about.name.trim(), password: about.password || null, accept_terms: true, device_name: device, role: joinAs,
              ref: joinAs === 'parent' && refCode.trim() ? refCode.trim() : null,
            });
            if (joinAs !== 'parent') {
              await signedIn(res.token, res.account);
              return;
            }
            setSession(res);
            setStep('pin');
          })} />
        </>
      )}

      {step === 'pin' && (
        <>
          {header('Set your parent PIN', 'Children need it to leave their world, switch child or open grown-up settings.')}
          <Field label="Choose 4 digits"><CodeBoxes length={4} masked value={pin.first} onChange={(first) => setPin({ ...pin, first })} label="New PIN" /></Field>
          <Field label="Type them again"><CodeBoxes length={4} masked autoFocus={false} value={pin.second} onChange={(second) => setPin({ ...pin, second })} label="Confirm PIN" /></Field>
          {error && <Notice tone="error">{error}</Notice>}
          <Button label="Save PIN" loading={busy} disabled={pin.first.length < 4 || pin.second.length < 4} onPress={() => run(async () => {
            if (!isAcceptablePin(pin.first)) throw new Error('Choose 4 digits that are hard to guess.');
            if (pin.first !== pin.second) throw new Error('The two PINs do not match.');
            await request('POST', '/me/pin', { pin: pin.first, pin_confirmation: pin.second }, session?.token);
            setStep('children');
          })} />
        </>
      )}

      {step === 'children' && (
        <>
          {header('Add your children', 'Add brothers and sisters together. Each child opens Lumora in the world for their age.')}
          {children.map((child, i) => {
            const dob = dobOf(child);
            const date = parseDate(dob);
            const world = date && !dateOfBirthProblem(dob) ? worldForBirthDate(date) : null;
            const set = (patch: Partial<Child>) => setChildren(children.map((c, j) => (j === i ? { ...c, ...patch } : c)));
            return (
              <View key={i} style={styles.card}>
                <Text style={styles.cardTitle}>Child {i + 1}</Text>
                <Field label="First name"><Input value={child.first_name} onChangeText={(first_name) => set({ first_name })} /></Field>
                <Field label="Date of birth" hint="Day, month, year">
                  <View style={{ flexDirection: 'row', gap: 8 }}>
                    <Input style={{ flex: 1 }} placeholder="DD" keyboardType="number-pad" maxLength={2} value={child.day} onChangeText={(day) => set({ day })} accessibilityLabel="Day" />
                    <Input style={{ flex: 1 }} placeholder="MM" keyboardType="number-pad" maxLength={2} value={child.month} onChangeText={(month) => set({ month })} accessibilityLabel="Month" />
                    <Input style={{ flex: 1.5 }} placeholder="YYYY" keyboardType="number-pad" maxLength={4} value={child.year} onChangeText={(year) => set({ year })} accessibilityLabel="Year" />
                  </View>
                </Field>
                {world && (
                  <View style={[styles.preview, { backgroundColor: worlds[world].colors.background }]}>
                    <Text style={styles.previewText}>{child.first_name || 'Your child'} will open Lumora in</Text>
                    <WorldBadge world={world} />
                  </View>
                )}
                {children.length > 1 && <Button variant="link" label="Remove" onPress={() => setChildren(children.filter((_, j) => j !== i))} />}
              </View>
            );
          })}
          <Button variant="ghost" label="+ Add another child" onPress={() => setChildren([...children, { first_name: '', day: '', month: '', year: '' }])} />
          {error && <Notice tone="error">{error}</Notice>}
          <Button label="Continue" onPress={() => {
            const problem = children.map((c) => (!c.first_name.trim() ? 'Enter each child’s first name.' : dateOfBirthProblem(dobOf(c)))).find(Boolean);
            if (problem) return setError(problem);
            setError(undefined);
            setChoices(children.map((_, i) => choices[i] ?? {}));
            setStep('consent');
          }} />
        </>
      )}

      {step === 'consent' && (
        <>
          {header('Your choices for each child', 'You decide separately for each child, as POPIA requires. Change them any time in the Consent & Privacy Centre.')}
          {texts.some((t) => t.is_draft) && <Notice>Draft wording – pending legal review</Notice>}
          {children.map((child, i) => (
            <View key={i} style={styles.card}>
              <Text style={styles.cardTitle}>{child.first_name}{i < created.length ? ' ✓' : ''}</Text>
              {texts.map((t) => (
                <View key={t.purpose} style={styles.consentRow}>
                  <View style={{ flex: 1 }}>
                    <Text style={styles.consentTitle}>{t.title}</Text>
                    <Text style={styles.consentBody}>{t.body}</Text>
                  </View>
                  <Switch value={t.required || !!choices[i]?.[t.purpose]} disabled={t.required} onValueChange={(v) => setChoices(choices.map((c, j) => (j === i ? { ...c, [t.purpose]: v } : c)))} accessibilityLabel={t.title} />
                </View>
              ))}
            </View>
          ))}
          {error && <Notice tone="error">{error}</Notice>}
          <Button label={`Agree and create ${children.length > 1 ? 'profiles' : 'profile'}`} loading={busy} onPress={() => run(async () => {
            const made = [...created];
            for (let i = made.length; i < children.length; i++) {
              const { data } = await request<{ data: Learner }>('POST', '/learners', {
                first_name: children[i].first_name.trim(), date_of_birth: dobOf(children[i]), consents: { ...choices[i], account: true }, confirm_duplicate: true,
              }, session?.token);
              made.push(data);
              setCreated([...made]);
            }
            setStep('done');
          })} />
        </>
      )}

      {step === 'done' && session && (
        <>
          <Title sub="Pick who’s learning on this device. Your parent PIN keeps grown-up settings safe.">You’re all set!</Title>
          {created.map((l) => (
            <View key={l.uuid} style={[styles.card, { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between' }]}>
              <Text style={styles.cardTitle}>{l.first_name}</Text>
              <WorldBadge world={l.world.key} />
            </View>
          ))}
          <Button label="Who’s learning?" onPress={() => void request<{ data: Account }>('GET', '/auth/me', undefined, session.token).then((r) => signedIn(session.token, r.data))} />
        </>
      )}
    </AuthShell>
  );
}

function RoleCard({ title, text, onPress, dark }: { title: string; text: string; onPress: () => void; dark?: boolean }) {
  return (
    <Pressable accessibilityRole="button" onPress={onPress} style={({ pressed }) => [styles.role, dark && { backgroundColor: '#17202D', borderColor: '#17202D' }, pressed && { transform: [{ scale: 0.98 }] }]}>
      <Text style={[styles.roleTitle, dark && { color: '#FFFFFF' }]}>{title}</Text>
      <Text style={[styles.roleText, dark && { color: 'rgba(255,255,255,0.7)' }]}>{text}</Text>
    </Pressable>
  );
}

function TeenStart({ onBack }: { onBack: () => void }) {
  const [form, setForm] = useState({ first_name: '', day: '', month: '', year: '', parent: '' });
  const [sent, setSent] = useState<string | null>(null);
  const [error, setError] = useState<string | undefined>();
  const [busy, setBusy] = useState(false);
  if (sent) return (
    <>
      <Title sub={`We sent a link to ${sent}. Ask your parent to open it. When they’ve set up your account, they can give you your own login.`}>Message sent!</Title>
      <Button variant="ghost" label="Done" onPress={onBack} />
    </>
  );
  return (
    <>
      <Button variant="link" label="← Back" onPress={onBack} />
      <Title sub="Lumora needs a parent or guardian to set up your account. We’ll send them a link.">Ask a parent to join</Title>
      <Field label="Your first name"><Input value={form.first_name} onChangeText={(first_name) => setForm({ ...form, first_name })} /></Field>
      <Field label="Your date of birth">
        <View style={{ flexDirection: 'row', gap: 8 }}>
          <Input style={{ flex: 1 }} placeholder="DD" keyboardType="number-pad" maxLength={2} value={form.day} onChangeText={(day) => setForm({ ...form, day })} />
          <Input style={{ flex: 1 }} placeholder="MM" keyboardType="number-pad" maxLength={2} value={form.month} onChangeText={(month) => setForm({ ...form, month })} />
          <Input style={{ flex: 1.5 }} placeholder="YYYY" keyboardType="number-pad" maxLength={4} value={form.year} onChangeText={(year) => setForm({ ...form, year })} />
        </View>
      </Field>
      <Field label="Your parent’s mobile number or email"><Input value={form.parent} onChangeText={(parent) => setForm({ ...form, parent })} autoCapitalize="none" /></Field>
      {error && <Notice tone="error">{error}</Notice>}
      <Button label="Send to my parent" loading={busy} onPress={async () => {
        setBusy(true);
        setError(undefined);
        try {
          const res = await request<{ sent_to: string }>('POST', '/parent-invitations', { first_name: form.first_name, date_of_birth: dobOf({ ...form, first_name: '' }), parent_destination: form.parent });
          setSent(res.sent_to);
        } catch (e) {
          setError(messageOf(e));
        } finally {
          setBusy(false);
        }
      }} />
    </>
  );
}

const styles = StyleSheet.create({
  progress: { flexDirection: 'row', gap: 6 },
  bar: { flex: 1, height: 6, borderRadius: 3, backgroundColor: '#E3E7EE' },
  role: { borderRadius: 24, borderWidth: 1, borderColor: '#E3E7EE', backgroundColor: '#FFFFFF', padding: 18, gap: 4 },
  roleTitle: { fontFamily: fontFamily.heading, fontSize: 18, color: '#17202D' },
  roleText: { fontFamily: fontFamily.body, fontSize: 14, color: '#647084' },
  agree: { flexDirection: 'row', gap: 12, alignItems: 'center', backgroundColor: '#FFFFFF', borderRadius: 18, borderWidth: 1, borderColor: '#E3E7EE', padding: 14 },
  agreeText: { flex: 1, fontFamily: fontFamily.body, fontSize: 14, color: '#17202D' },
  card: { backgroundColor: '#FFFFFF', borderRadius: 24, borderWidth: 1, borderColor: '#E3E7EE', padding: 16, gap: 12 },
  cardTitle: { fontFamily: fontFamily.heading, fontSize: 17, color: '#17202D' },
  preview: { borderRadius: 16, padding: 12, gap: 8 },
  previewText: { fontFamily: fontFamily.body, fontSize: 14, color: '#17202D' },
  consentRow: { flexDirection: 'row', gap: 12, alignItems: 'flex-start', borderTopWidth: 1, borderTopColor: '#F0F2F5', paddingTop: 12 },
  consentTitle: { fontFamily: fontFamily.bodyBold, fontSize: 15, color: '#17202D' },
  consentBody: { fontFamily: fontFamily.body, fontSize: 13, color: '#647084', marginTop: 2 },
});
