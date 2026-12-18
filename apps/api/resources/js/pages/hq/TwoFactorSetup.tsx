import { useForm } from '@inertiajs/react';
import QRCode from 'qrcode';
import { useEffect, useState } from 'react';
import AuthLayout from '../../components/AuthLayout';
import { hqAside } from '../../components/HqAside';
import { Alert, Button, OtpInput, Steps } from '../../components/ui';

/** First sign-in: scan the QR code with an authenticator app and confirm with a code. */
export default function TwoFactorSetup({ email, secret, uri }: { email: string; secret: string; uri: string }) {
    const [qr, setQr] = useState<string>('');
    const form = useForm({ code: '' });

    useEffect(() => {
        QRCode.toDataURL(uri, { margin: 1, width: 220, color: { dark: '#17202D', light: '#FFFFFF' } }).then(setQr).catch(() => setQr(''));
    }, [uri]);

    return (
        <AuthLayout title="Set up two-factor sign-in" aside={hqAside} dark>
            <form className="space-y-6" onSubmit={(e) => { e.preventDefault(); form.post('/hq/two-factor/setup'); }}>
                <Steps current={1} total={2} label="Two-factor sign-in · step 1 of 2" />
                <div>
                    <h1 className="font-display text-3xl font-extrabold tracking-tight">Protect your HQ account</h1>
                    <p className="mt-2 text-lumora-muted">HQ can see children’s data, so every staff account uses an authenticator app (Google Authenticator, Microsoft Authenticator, 1Password…).</p>
                </div>
                <ol className="space-y-4 text-sm">
                    <li className="flex gap-4 rounded-2xl bg-white p-4 ring-1 ring-lumora-line">
                        {qr ? <img src={qr} alt="QR code for your authenticator app" width={140} height={140} className="rounded-lg" /> : <div className="h-[140px] w-[140px] rounded-lg bg-lumora-canvas" />}
                        <div className="space-y-2">
                            <p className="font-bold">1. Scan this code</p>
                            <p className="text-lumora-muted">Or type this key for <span className="font-bold text-lumora-charcoal">{email}</span>:</p>
                            <code className="block rounded-lg bg-lumora-canvas px-2 py-1.5 font-mono text-xs break-all">{secret}</code>
                        </div>
                    </li>
                    <li className="space-y-3 rounded-2xl bg-white p-4 ring-1 ring-lumora-line">
                        <p className="font-bold">2. Enter the 6-digit code it shows</p>
                        <OtpInput autoFocus={false} value={form.data.code} onChange={(v) => form.setData('code', v)} invalid={!!form.errors.code} label="Authenticator code" />
                    </li>
                </ol>
                {form.errors.code && <Alert tone="error">{form.errors.code}</Alert>}
                <Button type="submit" variant="dark" block loading={form.processing} disabled={form.data.code.length < 6}>Turn on two-factor sign-in</Button>
            </form>
        </AuthLayout>
    );
}
