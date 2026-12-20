import { useForm } from '@inertiajs/react';
import AuthLayout from '../../components/AuthLayout';
import { Alert, Button, Field, PasswordInput, TextInput } from '../../components/ui';

const aside = (
    <div className="space-y-5">
        <span aria-hidden className="inline-flex h-14 w-14 items-center justify-center rounded-2xl bg-lumora-yellow text-3xl">🏫</span>
        <h2 className="font-display text-5xl leading-[1.02] font-extrabold tracking-tight">Lumora School Hub</h2>
        <p className="max-w-md text-lg text-white/70">See how your learners are doing, where they need help, and how much they practise. Families link their own child with a class code and consent.</p>
    </div>
);

/** Accept a School Hub invitation (Sprint 10D): a new account, or an existing Lumora account by its password. */
export default function AcceptInvite({ token, invitation }: { token: string; invitation: { email: string; school: string; role: string; existing: boolean } | null }) {
    const form = useForm({ name: '', password: '', password_confirmation: '' });
    const role = invitation?.role === 'school_admin' ? 'school admin' : 'educator';

    return (
        <AuthLayout title="Join School Hub" aside={aside}>
            {invitation === null ? (
                <div className="space-y-4">
                    <h1 className="font-display text-3xl font-extrabold tracking-tight">This invitation has expired</h1>
                    <p className="text-lumora-muted">Invitations work once and for 72 hours. Ask your school admin to invite you again.</p>
                </div>
            ) : (
                <form className="space-y-5" onSubmit={(e) => { e.preventDefault(); form.post(`/school/invite/${token}`); }}>
                    <div>
                        <h1 className="font-display text-3xl font-extrabold tracking-tight">Join {invitation.school}</h1>
                        <p className="mt-2 text-lumora-muted">You’re joining as <strong className="text-lumora-charcoal">{role}</strong> with <strong className="text-lumora-charcoal">{invitation.email}</strong>.</p>
                    </div>
                    {invitation.existing ? (
                        <>
                            <Alert tone="info">This email already has a Lumora account. Enter its password to add School Hub to it.</Alert>
                            <Field label="Password" htmlFor="password" error={form.errors.password}>
                                <PasswordInput id="password" autoComplete="current-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
                            </Field>
                        </>
                    ) : (
                        <>
                            <Field label="Your full name" htmlFor="name" error={form.errors.name}>
                                <TextInput id="name" autoComplete="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                            </Field>
                            <Field label="Password" htmlFor="password" error={form.errors.password} hint="At least 10 characters, not found in known data breaches.">
                                <PasswordInput id="password" autoComplete="new-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
                            </Field>
                            <Field label="Type it again" htmlFor="password_confirmation">
                                <PasswordInput id="password_confirmation" autoComplete="new-password" value={form.data.password_confirmation} onChange={(e) => form.setData('password_confirmation', e.target.value)} />
                            </Field>
                        </>
                    )}
                    <Button type="submit" variant="dark" block loading={form.processing}>Join School Hub</Button>
                </form>
            )}
        </AuthLayout>
    );
}
