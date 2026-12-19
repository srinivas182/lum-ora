import { Head, Link } from '@inertiajs/react';
import { Card, Logo } from '../components/ui';

/** Shown after a one-tap opt-out (Sprint 6D). */
export default function NotificationStopped({ label }: { label: string }) {
    return (
        <main className="flex min-h-screen items-center justify-center bg-lumora-canvas p-6">
            <Head title="Stopped" />
            <Card className="max-w-md space-y-3 text-center">
                <div className="flex justify-center"><Logo /></div>
                <h1 className="font-display text-2xl font-extrabold">Done: no more “{label}”</h1>
                <p className="text-lumora-muted">You can turn it back on any time in your Lumora account under Notifications.</p>
                <Link href="/parent/account" className="inline-block font-bold underline">Open my account</Link>
            </Card>
        </main>
    );
}
