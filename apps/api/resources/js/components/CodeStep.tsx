import { formatCountdown } from '@lumora/core';
import { useState } from 'react';
import { ApiError, messageOf, otp, type OtpChallenge } from '../lib/api';
import { Alert, ArrowLeft, Button, OtpInput, useCountdown } from './ui';

const channelLabel = { whatsapp: 'WhatsApp', sms: 'SMS', email: 'email' } as const;

/**
 * "Enter the code" step used by sign-in, sign-up and password reset.
 * Shows where the code went, a resend timer, and "Send by SMS instead"
 * once WhatsApp has had 30 seconds (South African numbers).
 */
export default function CodeStep({ challenge, onChallenge, onVerified, onBack }: { challenge: OtpChallenge; onChallenge: (c: OtpChallenge) => void; onVerified: (token: string) => Promise<void> | void; onBack: () => void }) {
    const [code, setCode] = useState('');
    const [error, setError] = useState<string>();
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState<string>();
    const resendIn = useCountdown(challenge.resend_after, challenge);
    const smsIn = useCountdown(challenge.sms_fallback_after ?? 0, challenge);

    async function verify(value: string) {
        if (busy) return;
        setBusy(true);
        setError(undefined);
        try {
            const { verification_token } = await otp.verify(challenge.challenge_id, value);
            await onVerified(verification_token);
        } catch (e) {
            setCode('');
            setError(e instanceof ApiError && e.reason === 'invalid_code' && typeof e.data.attempts_left === 'number' ? `That code is not right. ${e.data.attempts_left} tries left.` : messageOf(e));
        } finally {
            setBusy(false);
        }
    }

    async function resend(channel?: 'sms') {
        setError(undefined);
        try {
            const next = await otp.resend(challenge.challenge_id, channel);
            onChallenge(next);
            setCode('');
            setNotice(`We sent a new code by ${channelLabel[next.channel]}.`);
        } catch (e) {
            setError(messageOf(e));
        }
    }

    return (
        <div className="space-y-6">
            <button type="button" onClick={onBack} className="inline-flex items-center gap-2 text-sm font-bold text-lumora-muted hover:text-lumora-charcoal">
                <ArrowLeft /> Change {challenge.channel === 'email' ? 'email' : 'number'}
            </button>
            <div>
                <h1 className="font-display text-3xl font-extrabold tracking-tight">Enter your code</h1>
                <p className="mt-2 text-lumora-muted">
                    We sent a 6-digit code by <strong className="text-lumora-charcoal">{channelLabel[challenge.channel]}</strong> to <strong className="text-lumora-charcoal">{challenge.destination_masked}</strong>.
                </p>
            </div>

            <OtpInput value={code} onChange={(v) => { setCode(v); setError(undefined); }} onComplete={verify} invalid={!!error} label="6-digit code" />

            {error && <Alert tone="error">{error}</Alert>}
            {notice && !error && <Alert tone="success">{notice}</Alert>}

            <Button block loading={busy} disabled={code.length < 6} onClick={() => verify(code)}>
                Continue
            </Button>

            <div className="flex flex-wrap items-center justify-between gap-3 text-sm">
                {resendIn > 0 ? (
                    <span className="text-lumora-muted">Resend code in {formatCountdown(resendIn)}</span>
                ) : (
                    <Button variant="link" onClick={() => resend()}>
                        Resend code
                    </Button>
                )}
                {challenge.channel === 'whatsapp' && challenge.sms_fallback_after !== null && (
                    smsIn > 0 ? (
                        <span className="text-lumora-muted">No WhatsApp? SMS in {formatCountdown(smsIn)}</span>
                    ) : (
                        <Button variant="link" onClick={() => resend('sms')}>
                            Send by SMS instead
                        </Button>
                    )
                )}
            </div>
        </div>
    );
}
