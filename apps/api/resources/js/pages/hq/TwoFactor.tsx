import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import AuthLayout from '../../components/AuthLayout';
import { hqAside } from '../../components/HqAside';
import { Alert, Button, Field, OtpInput, TextInput } from '../../components/ui';

/** Authenticator code (or a recovery code) after the password. */
export default function TwoFactor({ email }: { email: string }) {
    const [recovery, setRecovery] = useState(false);
    const form = useForm({ code: '', recovery_code: '', remember_device: false });
    const submit = () => form.post('/hq/two-factor', { onError: () => form.setData('code', '') });

    return (
        <AuthLayout title="Two-factor sign-in" aside={hqAside} dark>
            <form className="space-y-6" onSubmit={(e) => { e.preventDefault(); submit(); }}>
                <div>
                    <h1 className="font-display text-3xl font-extrabold tracking-tight">{recovery ? 'Use a recovery code' : 'Enter your authenticator code'}</h1>
                    <p className="mt-2 text-lumora-muted">Signing in as <strong className="text-lumora-charcoal">{email}</strong>.</p>
                </div>
                {recovery ? (
                    <Field label="Recovery code" htmlFor="recovery" hint="Each code works once.">
                        <TextInput id="recovery" autoComplete="off" placeholder="ABCD-EFGH" value={form.data.recovery_code} onChange={(e) => form.setData('recovery_code', e.target.value)} />
                    </Field>
                ) : (
                    <OtpInput value={form.data.code} onChange={(v) => form.setData('code', v)} onComplete={(v) => { form.data.code = v; submit(); }} invalid={!!form.errors.code} label="Authenticator code" />
                )}
                {form.errors.code && <Alert tone="error">{form.errors.code}</Alert>}
                <label className="flex items-center gap-2 text-sm font-medium">
                    <input type="checkbox" className="h-5 w-5 accent-lumora-charcoal" checked={form.data.remember_device} onChange={(e) => form.setData('remember_device', e.target.checked)} />
                    Trust this browser for 30 days
                </label>
                <Button type="submit" variant="dark" block loading={form.processing}>Sign in</Button>
                <Button variant="link" onClick={() => setRecovery(!recovery)}>{recovery ? 'Use the authenticator app instead' : 'Lost your phone? Use a recovery code'}</Button>
            </form>
        </AuthLayout>
    );
}
