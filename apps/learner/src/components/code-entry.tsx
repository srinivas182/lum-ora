import { formatCountdown } from '@lumora/core';
import { useEffect, useState } from 'react';
import { Text, View } from 'react-native';
import { useT } from '@/i18n/use-t';
import { ApiError, messageOf, request, type OtpChallenge } from '@/lib/api';
import { fontFamily } from '@/theme/world';
import { Button, CodeBoxes, Notice, Title } from './ui';

const channelName = { whatsapp: 'WhatsApp', sms: 'SMS', email: 'email' } as const;

function useCountdown(seconds: number, key: unknown) {
  const [left, setLeft] = useState(seconds);
  useEffect(() => {
    setLeft(seconds);
    const start = Date.now();
    const id = setInterval(() => {
      const next = Math.max(0, seconds - Math.floor((Date.now() - start) / 1000));
      setLeft(next);
      if (next === 0) clearInterval(id);
    }, 1000);
    return () => clearInterval(id);
  }, [seconds, key]);
  return left;
}

/** Enter the code, with resend timer and "Send by SMS instead" after 30 seconds of WhatsApp. */
export function CodeEntry({ challenge, onChallenge, onVerified, onBack }: { challenge: OtpChallenge; onChallenge: (c: OtpChallenge) => void; onVerified: (token: string) => Promise<void> | void; onBack: () => void }) {
  const t = useT();
  const [code, setCode] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const resendIn = useCountdown(challenge.resend_after, challenge);
  const smsIn = useCountdown(challenge.sms_fallback_after ?? 0, challenge);

  async function verify(value: string) {
    if (busy) return;
    setBusy(true);
    setError(null);
    try {
      const { verification_token } = await request<{ verification_token: string }>('POST', '/auth/otp/verify', { challenge_id: challenge.challenge_id, code: value });
      await onVerified(verification_token);
    } catch (e) {
      setCode('');
      setError(e instanceof ApiError && typeof e.data.attempts_left === 'number' ? `That code is not right. ${e.data.attempts_left} tries left.` : messageOf(e));
    } finally {
      setBusy(false);
    }
  }

  async function resend(channel?: 'sms') {
    setError(null);
    try {
      onChallenge(await request<OtpChallenge>('POST', '/auth/otp/resend', { challenge_id: challenge.challenge_id, channel }));
    } catch (e) {
      setError(messageOf(e));
    }
  }

  return (
    <View style={{ gap: 18 }}>
      <Button variant="link" label={`← ${t('common.back')}`} onPress={onBack} />
      <Title sub={t('code.sentBy', { channel: channelName[challenge.channel], to: challenge.destination_masked })}>{t('code.title')}</Title>
      <CodeBoxes value={code} onChange={(v) => { setCode(v); setError(null); }} onComplete={verify} invalid={!!error} />
      {error && <Notice tone="error">{error}</Notice>}
      <Button label={t('common.continue')} loading={busy} disabled={code.length < 6} onPress={() => verify(code)} />
      <View style={{ flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', gap: 8 }}>
        {resendIn > 0 ? <Text style={{ fontFamily: fontFamily.body, color: '#647084' }}>{t('code.resendIn', { time: formatCountdown(resendIn) })}</Text> : <Button variant="link" label={t('code.resend')} onPress={() => resend()} />}
        {challenge.channel === 'whatsapp' && challenge.sms_fallback_after !== null && (
          smsIn > 0 ? <Text style={{ fontFamily: fontFamily.body, color: '#647084' }}>{t('code.smsIn', { time: formatCountdown(smsIn) })}</Text> : <Button variant="link" label={t('code.sms')} onPress={() => resend('sms')} />
        )}
      </View>
    </View>
  );
}
