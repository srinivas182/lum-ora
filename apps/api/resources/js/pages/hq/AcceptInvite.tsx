import { useForm } from '@inertiajs/react';
import AuthLayout from '../../components/AuthLayout';
import { hqAside } from '../../components/HqAside';
import { Alert, Button, Field, PasswordInput, TextInput } from '../../components/ui';

export default function AcceptInvite({ token, invitation }: { token: string; invitation: { email: string; role: string } | null }) {
    const form = useForm({ name: '', password: '', password_confirmation: '' });

    return (
        <AuthLayout title="Join Lumora HQ" aside={hqAside} dark>
            {invitation === null ? (
                <div className="space-y-4">
                    <h1 className="font-display text-3xl font-extrabold tracking-tight">This invitation has expired</h1>
                    <p className="text-lumora-muted">Invitations work once and for 72 hours. Ask an HQ admin to invite you again.</p>
                </div>
            ) : (
                <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); form.post(`/hq/invite/${token}`); }}>
                    <div>
                        <h1 className="font-display text-3xl font-extrabold tracking-tight">Welcome to Lumora HQ</h1>
                        <p className="mt-2 text-lumora-muted">You’re joining as <strong className="text-lumora-charcoal">{invitation.role}</strong> with <strong className="text-lumora-charcoal">{invitation.email}</strong>.</p>
                    </div>
                    <Field label="Your full name" htmlFor="name" error={form.errors.name}>
                        <TextInput id="name" autoComplete="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                    </Field>
                    <Field label="Password" htmlFor="password" error={form.errors.password} hint="At least 10 characters, not found in known data breaches.">
                        <PasswordInput id="password" autoComplete="new-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
                    </Field>
                    <Field label="Type it again" htmlFor="password_confirmation">
                        <PasswordInput id="password_confirmation" autoComplete="new-password" value={form.data.password_confirmation} onChange={(e) => form.setData('password_confirmation', e.target.value)} />
                    </Field>
                    {Object.keys(form.errors).length > 0 && !form.errors.name && !form.errors.password && <Alert tone="error">{Object.values(form.errors)[0]}</Alert>}
                    <Button type="submit" variant="dark" block loading={form.processing}>Continue to two-factor setup</Button>
                </form>
            )}
        </AuthLayout>
    );
}
