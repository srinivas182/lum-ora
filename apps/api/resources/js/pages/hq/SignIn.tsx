import { useForm } from '@inertiajs/react';
import AuthLayout from '../../components/AuthLayout';
import { hqAside } from '../../components/HqAside';
import { Alert, Button, Field, PasswordInput, TextInput } from '../../components/ui';


export default function SignIn({ status }: { status?: string | null }) {
    const form = useForm({ email: '', password: '' });

    return (
        <AuthLayout title="HQ sign in" aside={hqAside} dark>
            <form className="space-y-6" onSubmit={(e) => { e.preventDefault(); form.post('/hq/sign-in'); }}>
                <div>
                    <h1 className="font-display text-4xl font-extrabold tracking-tight">Sign in to HQ</h1>
                    <p className="mt-2 text-lumora-muted">You’ll confirm with your authenticator app next.</p>
                </div>
                {status && <Alert tone="info">{status}</Alert>}
                <Field label="Work email" htmlFor="email" error={form.errors.email}>
                    <TextInput id="email" type="email" autoComplete="username" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} invalid={!!form.errors.email} />
                </Field>
                <Field label="Password" htmlFor="password" error={form.errors.password}>
                    <PasswordInput id="password" autoComplete="current-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
                </Field>
                <Button type="submit" variant="dark" block loading={form.processing}>Continue</Button>
                <p className="text-center text-sm text-lumora-muted">No account? HQ access is by invitation from an HQ admin.</p>
            </form>
        </AuthLayout>
    );
}
