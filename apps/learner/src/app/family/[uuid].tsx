import { Redirect, router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Alert, Linking, Text, View } from 'react-native';
import { AvatarBadge } from '@/components/avatar';
import { ContactField, contactValue, type ContactMethod } from '@/components/contact-field';
import { Card, GrownUpScreen, Row, Toggle } from '@/components/grown-up-ui';
import { Button, CodeBoxes, Field, Input, Notice } from '@/components/ui';
import { messageOf, request, type Learner } from '@/lib/api';
import { gatePassedRecently } from '@/session/gate-pass';
import { useSession } from '@/session/session';
import { fontFamily } from '@/theme/world';

interface Purpose { purpose: string; required: boolean; granted: boolean; title: string; body: string; changed_at: string | null }
interface HistoryEntry { purpose: string; granted: boolean; recorded_at: string; source: string }
interface ExportEntry { id: number; status: string; requested_at: string }

const when = (iso: string) => new Date(iso).toLocaleString('en-ZA', { dateStyle: 'medium', timeStyle: 'short' });

/**
 * One child, in the app (same features as the parent portal, Sprint 2D):
 * Consent & privacy with history, data download, profile, own login (13+),
 * and closing the profile.
 */
export default function ChildSettings() {
  const { uuid } = useLocalSearchParams<{ uuid: string }>();
  const { guardianToken, refresh } = useSession();
  const [allowed] = useState(() => gatePassedRecently());
  const [learner, setLearner] = useState<Learner | null>(null);
  const [purposes, setPurposes] = useState<Purpose[]>([]);
  const [history, setHistory] = useState<HistoryEntry[]>([]);
  const [exports, setExports] = useState<ExportEntry[]>([]);
  const [name, setName] = useState('');
  const [confirmName, setConfirmName] = useState('');
  const [notice, setNotice] = useState<{ tone: 'success' | 'error'; text: string } | null>(null);
  const base = `/learners/${uuid}`;
  const call = useCallback(<T,>(method: 'GET' | 'POST' | 'PATCH' | 'DELETE', path: string, body?: unknown) => request<T>(method, path, body, guardianToken), [guardianToken]);

  const load = useCallback(async () => {
    try {
      const [l, c, h, x] = await Promise.all([
        call<{ data: Learner }>('GET', base),
        call<{ purposes: Purpose[] }>('GET', `${base}/consents`),
        call<{ data: HistoryEntry[] }>('GET', `${base}/consents/history`),
        call<{ data: ExportEntry[] }>('GET', `${base}/data-exports`),
      ]);
      setLearner(l.data);
      setName(l.data.display_name);
      setPurposes(c.purposes);
      setHistory(h.data);
      setExports(x.data);
    } catch (e) {
      setNotice({ tone: 'error', text: messageOf(e) });
    }
  }, [base, call]);
  useEffect(() => { void load(); }, [load]);

  if (!allowed) return <Redirect href="/who" />;
  if (!learner) return <GrownUpScreen title="Loading…">{notice && <Notice tone="error">{notice.text}</Notice>}</GrownUpScreen>;

  async function run(action: () => Promise<unknown>, success?: string) {
    setNotice(null);
    try {
      await action();
      await load();
      if (success) setNotice({ tone: 'success', text: success });
    } catch (e) {
      setNotice({ tone: 'error', text: messageOf(e) });
    }
  }

  const change = (p: Purpose, granted: boolean) => {
    const go = () => void run(() => call('POST', `${base}/consents`, { purpose: p.purpose, granted }), granted ? 'Consent given.' : 'Consent withdrawn.');
    if (granted) return go();
    Alert.alert(`Turn off “${p.title}”?`, 'You can turn it back on at any time.', [{ text: 'Cancel', style: 'cancel' }, { text: 'Turn off', style: 'destructive', onPress: go }]);
  };

  return (
    <GrownUpScreen title={learner.display_name} sub={`Age ${learner.age}${learner.grade ? ` · ${learner.grade.name}` : ''} · ${learner.world.band}`}>
      <View style={{ alignItems: 'flex-start' }}><AvatarBadge choice={learner.avatar} world={learner.world.key} size={72} /></View>
      {notice && <Notice tone={notice.tone}>{notice.text}</Notice>}

      <Card title="Consent & privacy" body="What Lumora may do for this child. Required items keep the account working.">
        {purposes.map((p) => (
          <Row key={p.purpose} label={p.title} detail={p.required ? `${p.body} (required)` : p.body}
            right={<Toggle label={p.title} value={p.granted} disabled={p.required} onChange={(v) => change(p, v)} />} />
        ))}
      </Card>

      <Card title="Consent history">
        {history.length === 0 && <Text style={{ fontFamily: fontFamily.body, color: '#647084' }}>No changes yet.</Text>}
        {history.slice(0, 20).map((h, i) => <Row key={i} label={`${h.granted ? 'Given' : 'Withdrawn'}: ${purposes.find((p) => p.purpose === h.purpose)?.title ?? h.purpose}`} detail={when(h.recorded_at)} />)}
      </Card>

      <Card title="Download this child's data" body="A readable PDF and a JSON file of everything Lumora holds about this child. Links last 7 days.">
        {exports.map((x) => (
          <Row key={x.id} label={`Requested ${when(x.requested_at)}`} detail={x.status === 'ready' ? 'Ready' : x.status === 'expired' ? 'Expired' : 'Preparing…'}
            right={x.status === 'ready' ? <Button variant="link" label="Open PDF" onPress={() => void call<{ url: string }>('POST', `${base}/data-exports/${x.id}/link`, { format: 'pdf' }).then((r) => Linking.openURL(r.url)).catch((e) => setNotice({ tone: 'error', text: messageOf(e) }))} /> : undefined} />
        ))}
        <Button variant="ghost" label="Prepare a download" onPress={() => void run(() => call('POST', `${base}/data-exports`), 'We are preparing the download. Check back in a minute.')} />
      </Card>

      <Card title="Profile">
        <Field label="Name shown in Lumora"><Input value={name} onChangeText={setName} maxLength={40} /></Field>
        <Button variant="dark" label="Save" onPress={() => void run(() => call('PATCH', base, { display_name: name }).then(refresh), 'Saved.')} />
      </Card>

      {(learner.can_have_own_login || learner.has_own_login) && <OwnLogin learner={learner} base={base} call={call} onChanged={() => void load()} />}

      <Card title="Close profile" body="Closing hides the profile at once. You can restore it within 30 days; after that it is deleted for good.">
        <Field label={`Type ${learner.first_name} to confirm`}><Input value={confirmName} onChangeText={setConfirmName} autoCapitalize="words" /></Field>
        <Button variant="ghost" label={`Close ${learner.first_name}'s profile`} disabled={confirmName.trim() !== learner.first_name}
          onPress={() => void call('DELETE', base, { confirm_name: confirmName.trim() }).then(refresh).then(() => router.replace('/grown-ups')).catch((e) => setNotice({ tone: 'error', text: messageOf(e) }))} />
      </Card>
      <Button variant="ghost" label="Back" onPress={() => router.back()} />
    </GrownUpScreen>
  );
}

/** A teen (13+) gets their own sign-in: a code to the teen's phone or email confirms it. */
function OwnLogin({ learner, base, call, onChanged }: { learner: Learner; base: string; call: <T>(m: 'GET' | 'POST' | 'PATCH' | 'DELETE', p: string, b?: unknown) => Promise<T>; onChanged: () => void }) {
  const [method, setMethod] = useState<ContactMethod>('phone');
  const [value, setValue] = useState('');
  const [error, setError] = useState<string>();
  const [challenge, setChallenge] = useState<{ challenge_id: string; destination_masked: string } | null>(null);
  const [code, setCode] = useState('');

  const confirm = (value: string) => {
    if (!challenge) return;
    setError(undefined);
    void call('POST', `${base}/login/confirm`, { challenge_id: challenge.challenge_id, code: value })
      .then(() => { setChallenge(null); setCode(''); onChanged(); })
      .catch((e) => { setCode(''); setError(messageOf(e)); });
  };

  if (learner.has_own_login) {
    return (
      <Card title="Own login" body={`${learner.first_name} signs in with their own number or email.`}>
        <Button variant="ghost" label="Remove own login" onPress={() => void call('DELETE', `${base}/login`).then(onChanged)} />
      </Card>
    );
  }
  if (challenge) {
    return (
      <Card title="Own login" body={`Ask ${learner.first_name} for the code sent to ${challenge.destination_masked}.`}>
        <CodeBoxes value={code} onChange={setCode} label="Code" onComplete={(v) => confirm(v)} invalid={!!error} />
        {error && <Notice tone="error">{error}</Notice>}
        <Button label="Confirm" disabled={code.length < 6} onPress={() => confirm(code)} />
        <Button variant="link" label="Back" onPress={() => { setChallenge(null); setCode(''); }} />
      </Card>
    );
  }
  return (
    <Card title="Own login (13+)" body={`Let ${learner.first_name} sign in on their own phone. They will get a code to confirm.`}>
      <ContactField method={method} onMethod={setMethod} value={value} onChange={setValue} error={error} />
      <Button variant="dark" label="Send code" onPress={() => {
        const c = contactValue(method, value);
        if (!c.value) return setError(c.error);
        void call<{ challenge_id: string; destination_masked: string }>('POST', `${base}/login`, { destination: c.value })
          .then(setChallenge)
          .catch((e) => setError(messageOf(e)));
      }} />
    </Card>
  );
}
