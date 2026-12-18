import { useState } from 'react';
import AuthLayout from '../../components/AuthLayout';
import { hqAside } from '../../components/HqAside';
import { Alert, Button, Steps } from '../../components/ui';

/** Shown once, right after two-factor enrolment. */
export default function RecoveryCodes({ codes }: { codes: string[] }) {
    const [saved, setSaved] = useState(false);
    const text = `Lumora HQ recovery codes (each works once)\n\n${codes.join('\n')}\n`;

    return (
        <AuthLayout title="Save your recovery codes" aside={hqAside} dark>
            <div className="space-y-6">
                <Steps current={2} total={2} label="Two-factor sign-in · step 2 of 2" />
                <div>
                    <h1 className="font-display text-3xl font-extrabold tracking-tight">Save your recovery codes</h1>
                    <p className="mt-2 text-lumora-muted">If you lose your phone, each code lets you sign in once. Store them in your password manager. We won’t show them again.</p>
                </div>
                <ul className="grid grid-cols-2 gap-2 rounded-2xl bg-white p-4 font-mono text-sm ring-1 ring-lumora-line">
                    {codes.map((c) => <li key={c} className="rounded-lg bg-lumora-canvas px-3 py-2 text-center">{c}</li>)}
                </ul>
                <div className="grid grid-cols-2 gap-3">
                    <Button variant="ghost" onClick={() => { void navigator.clipboard?.writeText(text); setSaved(true); }}>Copy</Button>
                    <Button variant="ghost" onClick={() => { const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([text], { type: 'text/plain' })); a.download = 'lumora-hq-recovery-codes.txt'; a.click(); setSaved(true); }}>Download</Button>
                </div>
                {saved && <Alert tone="success">Saved. Keep them somewhere safe.</Alert>}
                <Button variant="dark" block onClick={() => window.location.assign('/hq')}>I’ve saved them, go to HQ</Button>
            </div>
        </AuthLayout>
    );
}
