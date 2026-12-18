import { isAcceptablePin } from '@lumora/core';
import { useState } from 'react';
import { api, messageOf, type OtpChallenge } from '../lib/api';
import CodeStep from './CodeStep';
import { Alert, Button, Field, OtpInput } from './ui';

/**
 * Forgotten parent PIN (website): a code to the parent's own phone or email,
 * then a new PIN. `onDone` saves it (portal: /api/v1/me/pin; child's world:
 * leaving through /learn/leave).
 */
export default function ForgotPin({ onDone, onCancel }: { onDone: (token: string, pin: string) => Promise<void> | void; onCancel: () => void }) {
    const [challenge, setChallenge] = useState<OtpChallenge | null>(null);
    const [token, setToken] = useState<string | null>(null);
    const [pin, setPin] = useState({ next: '', confirm: '' });
    const [error, setError] = useState<string>();
    const [busy, setBusy] = useState(false);

    async function start() {
        setBusy(true);
        setError(undefined);
        try {
            setChallenge(await api<OtpChallenge>('POST', '/api/v1/me/pin/forgot'));
        } catch (e) {
            setError(messageOf(e));
        } finally {
            setBusy(false);
        }
    }

    async function save() {
        if (!isAcceptablePin(pin.next)) return setError('Choose 4 digits that are hard to guess.');
        if (pin.next !== pin.confirm) return setError('The new PINs do not match.');
        setBusy(true);
        setError(undefined);
        try {
            await onDone(token!, pin.next);
        } catch (e) {
            setError(messageOf(e));
            setBusy(false);
        }
    }

    if (!challenge) {
        return (
            <div className="space-y-4">
                <p className="text-sm text-lumora-muted">We'll send a code to your phone (or email) to prove it's you, then you choose a new PIN.</p>
                {error && <Alert tone="error">{error}</Alert>}
                <div className="flex gap-2">
                    <Button variant="ghost" onClick={onCancel}>Back</Button>
                    <Button variant="dark" loading={busy} onClick={() => void start()}>Send me a code</Button>
                </div>
            </div>
        );
    }
    if (!token) return <CodeStep challenge={challenge} onChallenge={setChallenge} onVerified={(t) => setToken(t)} onBack={onCancel} />;

    return (
        <div className="space-y-4">
            <Field label="New PIN"><OtpInput length={4} masked value={pin.next} onChange={(v) => setPin({ ...pin, next: v })} label="New PIN" /></Field>
            <Field label="Type it again"><OtpInput length={4} masked autoFocus={false} value={pin.confirm} onChange={(v) => setPin({ ...pin, confirm: v })} label="Confirm new PIN" /></Field>
            {error && <Alert tone="error">{error}</Alert>}
            <Button loading={busy} onClick={() => void save()}>Save new PIN</Button>
        </div>
    );
}
