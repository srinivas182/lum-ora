import { router } from '@inertiajs/react';
import { useState } from 'react';
import { api, messageOf, type Learner } from '../lib/api';
import { Alert, Button, Card, Field, OtpInput, PasswordInput, TextInput } from './ui';

/**
 * A parent gives their 13+ child an own login: enter the teen's number or
 * email, the teen reads out the code from their phone, optionally sets a
 * password. Consent stays with the parent.
 */
export default function OwnLoginFlow({ learner }: { learner: Learner }) {
    const [destination, setDestination] = useState('');
    const [challenge, setChallenge] = useState<{ challenge_id: string; destination_masked: string; channel: string } | null>(null);
    const [code, setCode] = useState('');
    const [password, setPassword] = useState('');
    const [error, setError] = useState<string>();
    const [busy, setBusy] = useState(false);
    const base = `/api/v1/learners/${learner.uuid}/login`;

    async function run(task: () => Promise<void>) {
        setBusy(true);
        setError(undefined);
        try {
            await task();
        } catch (e) {
            setError(messageOf(e));
        } finally {
            setBusy(false);
        }
    }

    if (learner.has_own_login) {
        return (
            <Card className="max-w-2xl space-y-4">
                <h3 className="font-display text-xl font-extrabold">{learner.first_name} has their own login</h3>
                <p className="text-lumora-muted">{learner.first_name} signs in on their own phone with their number or email. You still manage consent and can see progress. Removing the login signs {learner.first_name} out on every device; their profile and progress stay.</p>
                {error && <Alert tone="error">{error}</Alert>}
                <Button variant="danger" loading={busy} onClick={() => run(async () => { await api('DELETE', base); router.reload(); })}>Remove own login</Button>
            </Card>
        );
    }

    return (
        <Card className="max-w-2xl space-y-5">
            <div>
                <h3 className="font-display text-xl font-extrabold">Give {learner.first_name} their own login</h3>
                <p className="mt-1 text-lumora-muted">From age 13 learners can sign in on their own device. Younger children use your device behind your parent PIN.</p>
            </div>
            {!challenge ? (
                <>
                    <Field label={`${learner.first_name}’s mobile number or email`} htmlFor="teen-dest" hint="We’ll send a code there. It can’t be one already used on Lumora.">
                        <TextInput id="teen-dest" value={destination} onChange={(e) => setDestination(e.target.value)} placeholder="083 111 2222" />
                    </Field>
                    {error && <Alert tone="error">{error}</Alert>}
                    <Button loading={busy} onClick={() => run(async () => setChallenge(await api('POST', base, { destination })))}>Send code to {learner.first_name}</Button>
                </>
            ) : (
                <>
                    <p className="text-sm">We sent a code to <strong>{challenge.destination_masked}</strong>. Ask {learner.first_name} to read it out.</p>
                    <OtpInput value={code} onChange={setCode} label="Code" />
                    <Field label="Password for email sign-in (optional)" htmlFor="teen-pass" hint="At least 10 characters. Codes work without one.">
                        <PasswordInput id="teen-pass" autoComplete="new-password" value={password} onChange={(e) => setPassword(e.target.value)} />
                    </Field>
                    {error && <Alert tone="error">{error}</Alert>}
                    <div className="flex gap-2">
                        <Button loading={busy} disabled={code.length < 6} onClick={() => run(async () => { await api('POST', `${base}/confirm`, { challenge_id: challenge.challenge_id, code, password: password || null }); router.reload(); })}>Confirm</Button>
                        <Button variant="ghost" onClick={() => { setChallenge(null); setCode(''); }}>Start again</Button>
                    </div>
                </>
            )}
        </Card>
    );
}
