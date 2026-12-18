import { useState } from 'react';
import { Platform } from 'react-native';
import { CodeEntry } from '@/components/code-entry';
import { ContactField, contactValue, type ContactMethod } from '@/components/contact-field';
import { AuthShell, Button, Field, Input, Notice, PasswordInput, Title } from '@/components/ui';
import { useT } from '@/i18n/use-t';
import { messageOf, request, type Account, type OtpChallenge } from '@/lib/api';
import { useSession } from '@/session/session';

const device = Platform.OS === 'web' ? 'Lumora web' : Platform.OS === 'ios' ? 'iPhone or iPad' : 'Android device';

/** Parents and teens (own login): a code by WhatsApp/SMS/email, or a password. */
export default function SignIn() {
  const t = useT();
  const { signedIn } = useSession();
  const [mode, setMode] = useState<'code' | 'password'>('code');
  const [method, setMethod] = useState<ContactMethod>('phone');
  const [contact, setContact] = useState('');
  const [password, setPassword] = useState('');
  const [challenge, setChallenge] = useState<OtpChallenge | null>(null);
  const [error, setError] = useState<string | undefined>();
  const [busy, setBusy] = useState(false);

  async function login(body: Record<string, unknown>) {
    const res = await request<{ token: string; account: Account }>('POST', '/auth/login', { ...body, device_name: device });
    await signedIn(res.token, res.account);
  }

  async function submit() {
    setBusy(true);
    setError(undefined);
    try {
      if (mode === 'password') {
        await login({ identifier: contact, password });
      } else {
        const { value, error: invalid } = contactValue(method, contact);
        if (!value) throw new Error(invalid);
        setChallenge(await request<OtpChallenge>('POST', '/auth/otp/request', { destination: value, purpose: 'sign_in' }));
      }
    } catch (e) {
      setError(e instanceof Error && !('status' in e) ? e.message : messageOf(e));
    } finally {
      setBusy(false);
    }
  }

  return (
    <AuthShell>
      {challenge ? (
        <CodeEntry challenge={challenge} onChallenge={setChallenge} onBack={() => setChallenge(null)} onVerified={(token) => login({ verification_token: token })} />
      ) : (
        <>
          <Title sub={t('signIn.subtitle')}>{t('signIn.title')}</Title>
          {mode === 'code' ? (
            <ContactField method={method} onMethod={setMethod} value={contact} onChange={setContact} error={error} />
          ) : (
            <>
              <Field label="Email or mobile number">
                <Input value={contact} onChangeText={setContact} autoCapitalize="none" textContentType="username" autoComplete="username" />
              </Field>
              <Field label="Password" error={error}>
                <PasswordInput value={password} onChangeText={setPassword} textContentType="password" autoComplete="current-password" invalid={!!error} />
              </Field>
            </>
          )}
          {mode === 'password' && error && <Notice tone="error">{error}</Notice>}
          <Button label={mode === 'code' ? t('signIn.sendCode') : t('signIn.title')} loading={busy} onPress={submit} />
          <Button variant="ghost" label={mode === 'code' ? t('signIn.withPassword') : t('signIn.withCode')} onPress={() => { setMode(mode === 'code' ? 'password' : 'code'); setError(undefined); }} />
        </>
      )}
    </AuthShell>
  );
}
