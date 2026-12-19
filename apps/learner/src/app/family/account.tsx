import { isAcceptablePin } from '@lumora/core';
import { Redirect, router } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { ForgotPin } from '@/components/forgot-pin';
import { NotificationSettings } from '@/components/notification-settings';
import { Card, GrownUpScreen, Row } from '@/components/grown-up-ui';
import { Button, CodeBoxes, Field, Notice } from '@/components/ui';
import { messageOf, request } from '@/lib/api';
import { gatePassedRecently } from '@/session/gate-pass';
import { useSession } from '@/session/session';

interface Device { id: number; name: string; last_used_at: string | null; current: boolean }

/** Account & security in the app: parent PIN (set, change, forgotten) and signed-in devices. */
export default function AccountScreen() {
  const { account, guardianToken, refresh } = useSession();
  const [allowed] = useState(() => gatePassedRecently());
  const [devices, setDevices] = useState<Device[]>([]);
  const [pin, setPin] = useState({ current: '', next: '', confirm: '' });
  const [forgot, setForgot] = useState(false);
  const [message, setMessage] = useState<{ tone: 'success' | 'error'; text: string } | null>(null);
  const [busy, setBusy] = useState(false);

  const load = useCallback(async () => {
    try {
      setDevices((await request<{ data: Device[] }>('GET', '/me/devices', undefined, guardianToken)).data);
    } catch (e) {
      setMessage({ tone: 'error', text: messageOf(e) });
    }
  }, [guardianToken]);
  useEffect(() => { void load(); }, [load]);

  if (!allowed) return <Redirect href="/who" />;

  async function savePin() {
    if (!isAcceptablePin(pin.next)) return setMessage({ tone: 'error', text: 'Choose 4 digits that are hard to guess.' });
    if (pin.next !== pin.confirm) return setMessage({ tone: 'error', text: 'The new PINs do not match.' });
    setBusy(true);
    try {
      await request('POST', '/me/pin', { pin: pin.next, pin_confirmation: pin.confirm, current_pin: pin.current || null }, guardianToken);
      await refresh();
      setPin({ current: '', next: '', confirm: '' });
      setMessage({ tone: 'success', text: 'Parent PIN saved.' });
    } catch (e) {
      setMessage({ tone: 'error', text: messageOf(e) });
    } finally {
      setBusy(false);
    }
  }

  return (
    <GrownUpScreen title="Account & security" sub={`Signed in as ${account?.email ?? account?.phone_masked ?? ''}`}>
      {message && <Notice tone={message.tone}>{message.text}</Notice>}
      <Card title="Parent PIN" body="Children need it to leave their world, switch child or open grown-up settings on a shared device.">
        {forgot ? (
          <ForgotPin onCancel={() => setForgot(false)} onDone={() => { setForgot(false); setMessage({ tone: 'success', text: 'New parent PIN saved.' }); }} />
        ) : (
          <>
            {account?.has_parent_pin && <Field label="Current PIN"><CodeBoxes length={4} masked autoFocus={false} value={pin.current} onChange={(v) => setPin({ ...pin, current: v })} label="Current PIN" /></Field>}
            <Field label="New PIN"><CodeBoxes length={4} masked autoFocus={false} value={pin.next} onChange={(v) => setPin({ ...pin, next: v })} label="New PIN" /></Field>
            <Field label="Type it again"><CodeBoxes length={4} masked autoFocus={false} value={pin.confirm} onChange={(v) => setPin({ ...pin, confirm: v })} label="Confirm new PIN" /></Field>
            <Button label={account?.has_parent_pin ? 'Change PIN' : 'Set PIN'} loading={busy} onPress={() => void savePin()} />
            {account?.has_parent_pin && <Button variant="link" label="Forgot your PIN?" onPress={() => setForgot(true)} />}
          </>
        )}
      </Card>
      <Card title="Signed-in devices" body="Devices unused for 30 days are signed out automatically.">
        {devices.map((d) => (
          <Row key={d.id} label={`${d.name}${d.current ? ' (this device)' : ''}`} detail={d.last_used_at ? `Last used ${new Date(d.last_used_at).toLocaleDateString('en-ZA')}` : 'Not used yet'}
            right={d.current ? undefined : <Button variant="link" label="Sign out" onPress={() => void request('DELETE', `/me/devices/${d.id}`, undefined, guardianToken).then(load)} />} />
        ))}
      </Card>
      <Button variant="ghost" label="Back" onPress={() => router.back()} />
      <NotificationSettings token={guardianToken} />
    </GrownUpScreen>
  );
}
