import { isAcceptablePin } from '@lumora/core';
import { useEffect, useState } from 'react';
import ParentLayout from '../../components/ParentLayout';
import ForgotPin from '../../components/ForgotPin';
import { NotificationSettings } from '../../components/NotificationSettings';
import { ReferralCard } from '../../components/ReferralCard';
import { Alert, Button, Card, Field, OtpInput } from '../../components/ui';
import { api, messageOf, type Account as AccountData } from '../../lib/api';

interface Device {
    id: number;
    name: string;
    kind: 'parent' | 'child';
    last_used_at: string | null;
    created_at: string;
    current: boolean;
}

/** Parent PIN and signed-in devices. */
export default function Account({ account }: { account: AccountData }) {
    const [pin, setPin] = useState({ current: '', next: '', confirm: '' });
    const [forgot, setForgot] = useState(false);
    const [pinMessage, setPinMessage] = useState<{ tone: 'success' | 'error'; text: string } | null>(null);
    const [devices, setDevices] = useState<Device[]>([]);
    const [busy, setBusy] = useState(false);

    const loadDevices = async () => setDevices((await api<{ data: Device[] }>('GET', '/api/v1/me/devices')).data);
    useEffect(() => { void loadDevices(); }, []);

    async function savePin() {
        if (!isAcceptablePin(pin.next)) return setPinMessage({ tone: 'error', text: 'Choose 4 digits that are hard to guess.' });
        if (pin.next !== pin.confirm) return setPinMessage({ tone: 'error', text: 'The new PINs do not match.' });
        setBusy(true);
        try {
            await api('POST', '/api/v1/me/pin', { pin: pin.next, pin_confirmation: pin.confirm, current_pin: pin.current || null });
            setPin({ current: '', next: '', confirm: '' });
            setPinMessage({ tone: 'success', text: 'Parent PIN saved.' });
        } catch (e) {
            setPinMessage({ tone: 'error', text: messageOf(e) });
        } finally {
            setBusy(false);
        }
    }

    async function signOutDevice(id: number) {
        await api('DELETE', `/api/v1/me/devices/${id}`);
        await loadDevices();
    }

    return (
        <ParentLayout title="Account & security">
            <h1 className="font-display text-3xl font-extrabold tracking-tight">Account & security</h1>
            <ReferralCard />
            <div className="grid gap-6 lg:grid-cols-2">
                <Card className="space-y-5">
                    <div>
                        <h2 className="font-display text-xl font-extrabold">Parent PIN</h2>
                        <p className="mt-1 text-sm text-lumora-muted">Children need it to leave their world, switch child or open grown-up settings on a shared device.</p>
                    </div>
                    {account.has_parent_pin && (
                        <Field label="Current PIN">
                            <OtpInput length={4} masked autoFocus={false} value={pin.current} onChange={(v) => setPin({ ...pin, current: v })} label="Current PIN" />
                        </Field>
                    )}
                    <Field label="New PIN">
                        <OtpInput length={4} masked autoFocus={false} value={pin.next} onChange={(v) => setPin({ ...pin, next: v })} label="New PIN" />
                    </Field>
                    <Field label="Type it again">
                        <OtpInput length={4} masked autoFocus={false} value={pin.confirm} onChange={(v) => setPin({ ...pin, confirm: v })} label="Confirm new PIN" />
                    </Field>
                    {pinMessage && <Alert tone={pinMessage.tone}>{pinMessage.text}</Alert>}
                    <Button loading={busy} onClick={savePin}>{account.has_parent_pin ? 'Change PIN' : 'Set PIN'}</Button>
                    {account.has_parent_pin && !forgot && <button type="button" className="text-sm font-bold underline" onClick={() => setForgot(true)}>Forgot your PIN?</button>}
                    {forgot && <ForgotPin onCancel={() => setForgot(false)} onDone={async (token, newPin) => {
                        await api('POST', '/api/v1/me/pin', { pin: newPin, pin_confirmation: newPin, verification_token: token });
                        setForgot(false);
                        setPinMessage({ tone: 'success', text: 'New parent PIN saved.' });
                    }} />}
                </Card>

                <Card className="space-y-4">
                    <div>
                        <h2 className="font-display text-xl font-extrabold">Signed-in devices</h2>
                        <p className="mt-1 text-sm text-lumora-muted">Phones and tablets using the Lumora app. Devices unused for 30 days are signed out automatically.</p>
                    </div>
                    {devices.length === 0 && <p className="text-sm text-lumora-muted">No app devices yet.</p>}
                    <ul className="space-y-2">
                        {devices.map((d) => (
                            <li key={d.id} className="flex items-center justify-between gap-3 rounded-2xl bg-lumora-canvas px-4 py-3">
                                <div>
                                    <p className="font-bold">{d.name} {d.kind === 'child' && <span className="ml-1 rounded-full bg-white px-2 py-0.5 text-xs">child</span>}</p>
                                    <p className="text-sm text-lumora-muted">Last used {d.last_used_at ? new Date(d.last_used_at).toLocaleDateString('en-ZA') : 'never'}</p>
                                </div>
                                <Button variant="ghost" onClick={() => signOutDevice(d.id)}>Sign out</Button>
                            </li>
                        ))}
                    </ul>
                    <div className="border-t border-lumora-line pt-4 text-sm text-lumora-muted">
                        Signed in as <strong className="text-lumora-charcoal">{account.email ?? account.phone_masked}</strong>
                    </div>
                </Card>
            </div>
            <NotificationSettings />
        </ParentLayout>
    );
}
