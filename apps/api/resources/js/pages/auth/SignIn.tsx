import { useState } from 'react';
import AuthLayout from '../../components/AuthLayout';
import CodeStep from '../../components/CodeStep';
import ContactInput, { contactValue, type ContactMethod } from '../../components/ContactInput';
import { Alert, Button, Field, PasswordInput, TextInput } from '../../components/ui';
import { api, messageOf, otp, type OtpChallenge } from '../../lib/api';

/** Parent sign-in: a code by WhatsApp/SMS/email, or email/phone + password. */
export default function SignIn({ status }: { status?: string | null }) {
    const [mode, setMode] = useState<'code' | 'password'>('code');
    const [method, setMethod] = useState<ContactMethod>('phone');
    const [contact, setContact] = useState('');
    const [password, setPassword] = useState('');
    const [remember, setRemember] = useState(true);
    const [challenge, setChallenge] = useState<OtpChallenge | null>(null);
    const [error, setError] = useState<string>();
    const [busy, setBusy] = useState(false);

    async function sendCode() {
        const { value, error: invalid } = contactValue(method, contact);
        if (!value) return setError(invalid);
        setBusy(true);
        setError(undefined);
        try {
            setChallenge(await otp.request(value, 'sign_in'));
        } catch (e) {
            setError(messageOf(e, 'destination'));
        } finally {
            setBusy(false);
        }
    }

    async function startSession(body: Record<string, unknown>) {
        const { redirect } = await api<{ redirect: string }>('POST', '/session', { ...body, remember });
        window.location.assign(redirect);
    }

    async function passwordSignIn() {
        setBusy(true);
        setError(undefined);
        try {
            await startSession({ identifier: contact, password });
        } catch (e) {
            setError(messageOf(e, 'identifier'));
            setBusy(false);
        }
    }

    if (challenge) {
        return (
            <AuthLayout title="Enter your code">
                <CodeStep
                    challenge={challenge}
                    onChallenge={setChallenge}
                    onBack={() => setChallenge(null)}
                    onVerified={(token) => startSession({ verification_token: token })}
                />
            </AuthLayout>
        );
    }

    return (
        <AuthLayout title="Sign in">
            <div className="space-y-7">
                <div>
                    <h1 className="font-display text-4xl font-extrabold tracking-tight">Welcome back</h1>
                    <p className="mt-2 text-lumora-muted">Sign in to see your children’s progress and privacy settings.</p>
                </div>

                {status && <Alert tone="success">{status}</Alert>}

                <form
                    className="space-y-5"
                    onSubmit={(e) => {
                        e.preventDefault();
                        void (mode === 'code' ? sendCode() : passwordSignIn());
                    }}
                >
                    {mode === 'code' ? (
                        <ContactInput method={method} onMethod={setMethod} value={contact} onChange={setContact} error={error} />
                    ) : (
                        <>
                            <Field label="Email or mobile number" htmlFor="identifier">
                                <TextInput id="identifier" autoComplete="username" value={contact} onChange={(e) => setContact(e.target.value)} invalid={!!error} />
                            </Field>
                            <Field label="Password" htmlFor="password" error={error}>
                                <PasswordInput id="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} invalid={!!error} />
                            </Field>
                            <div className="flex items-center justify-between">
                                <label className="flex items-center gap-2 text-sm font-medium">
                                    <input type="checkbox" checked={remember} onChange={(e) => setRemember(e.target.checked)} className="h-5 w-5 rounded-md accent-lumora-charcoal" />
                                    Keep me signed in
                                </label>
                                <a href="/forgot-password" className="text-sm font-bold underline decoration-lumora-yellow decoration-2 underline-offset-4">
                                    Forgot password?
                                </a>
                            </div>
                        </>
                    )}

                    <Button type="submit" block loading={busy}>
                        {mode === 'code' ? 'Send me a code' : 'Sign in'}
                    </Button>
                </form>

                <div className="flex items-center gap-3 text-xs font-bold tracking-wide text-lumora-muted uppercase">
                    <span className="h-px flex-1 bg-lumora-line" /> or <span className="h-px flex-1 bg-lumora-line" />
                </div>

                <Button variant="ghost" block onClick={() => { setMode(mode === 'code' ? 'password' : 'code'); setError(undefined); }}>
                    {mode === 'code' ? 'Sign in with a password' : 'Sign in with a code instead'}
                </Button>

                <p className="text-center text-sm text-lumora-muted">
                    New to Lumora?{' '}
                    <a href="/sign-up" className="font-bold text-lumora-charcoal underline decoration-lumora-yellow decoration-2 underline-offset-4">
                        Create a family account
                    </a>
                </p>
            </div>
        </AuthLayout>
    );
}
