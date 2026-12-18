import { isAcceptablePin } from '@lumora/core';
import { useState } from 'react';
import { Text, View } from 'react-native';
import { messageOf, request, type OtpChallenge } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily } from '@/theme/world';
import { CodeEntry } from './code-entry';
import { Button, CodeBoxes, Field, Notice } from './ui';

/**
 * Forgotten parent PIN (app): a code to the parent's own phone or email, then a
 * new PIN. Works from the PIN gate on a child's device because the code only
 * reaches the parent.
 */
export function ForgotPin({ onDone, onCancel }: { onDone: () => void; onCancel: () => void }) {
  const { guardianToken, refresh } = useSession();
  const [challenge, setChallenge] = useState<OtpChallenge | null>(null);
  const [token, setToken] = useState<string | null>(null);
  const [pin, setPin] = useState('');
  const [confirm, setConfirm] = useState('');
  const [error, setError] = useState<string>();
  const [busy, setBusy] = useState(false);

  async function start() {
    setBusy(true);
    setError(undefined);
    try {
      setChallenge(await request<OtpChallenge>('POST', '/me/pin/forgot', undefined, guardianToken));
    } catch (e) {
      setError(messageOf(e));
    } finally {
      setBusy(false);
    }
  }

  async function save() {
    if (!isAcceptablePin(pin)) return setError('Choose 4 digits that are hard to guess.');
    if (pin !== confirm) return setError('The new PINs do not match.');
    setBusy(true);
    try {
      await request('POST', '/me/pin', { pin, pin_confirmation: confirm, verification_token: token }, guardianToken);
      await refresh();
      onDone();
    } catch (e) {
      setError(messageOf(e));
      setBusy(false);
    }
  }

  if (!challenge) {
    return (
      <View style={{ gap: 12, width: '100%' }}>
        <Text style={{ fontFamily: fontFamily.body, color: '#647084', fontSize: 15 }}>We'll send a code to your phone (or email) to prove it's you, then you choose a new PIN.</Text>
        {error && <Notice tone="error">{error}</Notice>}
        <Button variant="dark" label="Send me a code" loading={busy} onPress={() => void start()} />
        <Button variant="link" label="Back" onPress={onCancel} />
      </View>
    );
  }
  if (!token) return <CodeEntry challenge={challenge} onChallenge={setChallenge} onVerified={(t) => setToken(t)} onBack={onCancel} />;

  return (
    <View style={{ gap: 12, width: '100%' }}>
      <Field label="New PIN"><CodeBoxes length={4} masked value={pin} onChange={setPin} label="New PIN" /></Field>
      <Field label="Type it again"><CodeBoxes length={4} masked autoFocus={false} value={confirm} onChange={setConfirm} label="Confirm new PIN" /></Field>
      {error && <Notice tone="error">{error}</Notice>}
      <Button label="Save new PIN" loading={busy} onPress={() => void save()} />
    </View>
  );
}
