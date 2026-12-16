import { useState } from 'react';
import AuthLayout from '../../components/AuthLayout';
import CodeStep from '../../components/CodeStep';
import ContactInput, { contactValue, type ContactMethod } from '../../components/ContactInput';
import { Alert, Button, Field, PasswordInput } from '../../components/ui';
import { api, messageOf, otp, type OtpChallenge } from '../../lib/api';

/** Reset a password with a code to the account's email or phone. */
export default function ForgotPassword() {
    const [method, setMethod] = useState<ContactMethod>('email');
    const [contact, setContact] = useState('');
    const [challenge, setChallenge] = useState<OtpChallenge | null>(null);
    const [token, setToken] = useState<string | null>(null);
    const [password, setPassword] = useState('');
    const [confirm, setConfirm] = useState('');
    const [error, setError] = useState<string>();
    const [busy, setBusy] = useState(false);
    const [done, setDone] = useState(false);

    async function send() {
        const { value, error: invalid } = contactValue(method, contact);
        if (!value) return setError(invalid);
        setBusy(true);
        setError(undefined);
        try {
            setChallenge(await otp.request(value, 'reset_password'));
        } catch (e) {
            setError(messageOf(e, 'destination'));
        } finally {
            setBusy(false);
        }
    }

    async function save() {
        if (password !== confirm) return setError('The passwords do not match.');
        setBusy(true);
        setError(undefined);
        try {
            await api('POST', '/api/v1/auth/password/reset', { verification_token: token, password, password_confirmation: confirm });
            setDone(true);
        } catch (e) {
            setError(messageOf(e, 'password'));
        } finally {
            setBusy(false);
        }
    }

    return (
        <AuthLayout title="Reset your password">
            {done ? (
                <div className="space-y-6">
                    <h1 className="font-display text-3xl font-extrabold tracking-tight">Password changed</h1>
                    <p className="text-lumora-muted">For your security we signed you out on every device. Sign in with your new password.</p>
                    <Button block onClick={() => window.location.assign('/sign-in')}>
                        Go to sign in
                    </Button>
                </div>
            ) : token ? (
                <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); void save(); }}>
                    <h1 className="font-display text-3xl font-extrabold tracking-tight">Choose a new password</h1>
                    <Field label="New password" htmlFor="password" hint="At least 10 characters. A short sentence is easy to remember.">
                        <PasswordInput id="password" autoComplete="new-password" value={password} onChange={(e) => setPassword(e.target.value)} />
                    </Field>
                    <Field label="Type it again" htmlFor="confirm">
                        <PasswordInput id="confirm" autoComplete="new-password" value={confirm} onChange={(e) => setConfirm(e.target.value)} />
                    </Field>
                    {error && <Alert tone="error">{error}</Alert>}
                    <Button type="submit" block loading={busy}>
                        Save password
                    </Button>
                </form>
            ) : challenge ? (
                <CodeStep challenge={challenge} onChallenge={setChallenge} onBack={() => setChallenge(null)} onVerified={(t) => setToken(t)} />
            ) : (
                <form className="space-y-6" onSubmit={(e) => { e.preventDefault(); void send(); }}>
                    <div>
                        <h1 className="font-display text-3xl font-extrabold tracking-tight">Forgot your password?</h1>
                        <p className="mt-2 text-lumora-muted">We’ll send a code to the email or number on your account.</p>
                    </div>
                    <ContactInput method={method} onMethod={setMethod} value={contact} onChange={setContact} error={error} />
                    <Button type="submit" block loading={busy}>
                        Send code
                    </Button>
                    <a href="/sign-in" className="block text-center text-sm font-bold underline decoration-lumora-yellow decoration-2 underline-offset-4">
                        Back to sign in
                    </a>
                </form>
            )}
        </AuthLayout>
    );
}
