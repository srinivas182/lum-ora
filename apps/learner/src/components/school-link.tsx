import { isClassCode, normaliseClassCode } from '@lumora/core';
import { useEffect, useState } from 'react';
import { ActivityIndicator, Pressable, StyleSheet, Switch, Text, TextInput, View } from 'react-native';
import { useT } from '@/i18n/use-t';
import { messageOf, request, type SchoolLinkView, type SchoolLookup } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily } from '@/theme/world';

/**
 * Link a learner to a school class (Sprint 10D, S10-6), the same as the
 * website: the parent (or a teen on their own login) enters the class code,
 * sees the school and class, agrees to share progress, and joins.
 */
export function SchoolLinkCard({ learnerUuid, name, token }: { learnerUuid: string; name: string; token: string | null }) {
  const t = useT();
  const { account } = useSession();
  const locale = account?.locale === 'zu' ? 'zu-ZA' : 'en-ZA';
  const [view, setView] = useState<SchoolLinkView | null>(null);
  const [step, setStep] = useState<'idle' | 'code' | 'confirm' | 'leave'>('idle');
  const [code, setCode] = useState('');
  const [found, setFound] = useState<SchoolLookup | null>(null);
  const [agree, setAgree] = useState(false);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  const base = `/learners/${learnerUuid}/school`;

  useEffect(() => { request<{ data: SchoolLinkView }>('GET', base, undefined, token).then((r) => setView(r.data)).catch(() => undefined); }, [base, token]);
  if (!view) return null;

  const reset = () => { setStep('idle'); setCode(''); setFound(null); setAgree(false); setError(undefined); };
  const run = async (fn: () => Promise<void>) => {
    setBusy(true); setError(undefined);
    try { await fn(); } catch (e) { setError(messageOf(e, 'code')); } finally { setBusy(false); }
  };
  const find = () => run(async () => { const r = await request<{ data: SchoolLookup }>('POST', `${base}/lookup`, { code }, token); setFound(r.data); setStep('confirm'); });
  const join = () => run(async () => { const r = await request<{ data: Pick<SchoolLinkView, 'school'> }>('POST', base, { code, consent: true }, token); setView({ ...view, school: r.data.school }); reset(); });
  const leave = () => run(async () => { await request('DELETE', base, undefined, token); setView({ ...view, school: null }); reset(); });
  const s = view.school;

  return (
    <View style={styles.card} accessibilityLabel={t('school.title')}>
      <Text style={styles.title} accessibilityRole="header">🏫 {t('school.title')}</Text>
      {s ? (
        <>
          <Text style={styles.bold}>{t('school.linked', { name, class: s.class, school: s.school })}</Text>
          <Text style={styles.muted}>{t('school.since', { date: new Date(s.joined_at).toLocaleDateString(locale, { day: 'numeric', month: 'long', year: 'numeric' }) })} · {t('school.sees')}</Text>
        </>
      ) : <Text style={styles.muted}>{t('school.none', { name })}</Text>}
      {error && <Text style={styles.error} accessibilityLiveRegion="polite">{error}</Text>}

      {!view.can_change ? <Text style={styles.small}>{t('school.parentOnly')}</Text>
        : step === 'idle' ? (
          <View style={styles.row}>
            <Btn label={t('school.link')} primary={!s} onPress={() => setStep('code')} />
            {s && <Btn label={t('school.leave')} onPress={() => setStep('leave')} />}
          </View>
        ) : step === 'code' ? (
          <View style={{ gap: 8 }}>
            <Text style={styles.label}>{t('school.code')}</Text>
            <TextInput value={code} onChangeText={(v) => setCode(normaliseClassCode(v))} autoCapitalize="characters" autoCorrect={false} autoFocus maxLength={8}
              accessibilityLabel={t('school.code')} style={styles.code} onSubmitEditing={() => { if (isClassCode(code)) void find(); }} />
            <View style={styles.row}>
              <Btn label={t('school.find')} primary disabled={!isClassCode(code) || busy} onPress={() => void find()} busy={busy} />
              <Btn label={t('school.cancel')} onPress={reset} />
            </View>
          </View>
        ) : step === 'confirm' && found ? (
          <View style={styles.box}>
            <Text style={styles.muted}>{t('school.confirm')}</Text>
            <Text style={styles.big}>{t('school.confirm.class', { class: found.class, school: found.school })}</Text>
            {found.grade && <Text style={styles.small}>{t('school.confirm.grade', { grade: found.grade })}{found.learner_grade && found.learner_grade !== found.grade ? ` · ${name}: ${found.learner_grade}` : ''}</Text>}
            <Text style={styles.small}>{view.consent.explanation}</Text>
            <View style={[styles.row, { alignItems: 'center' }]}>
              <Switch value={agree} onValueChange={setAgree} accessibilityLabel={t('school.agree', { name })} />
              <Text style={[styles.bold, { flex: 1 }]}>{t('school.agree', { name })}</Text>
            </View>
            <View style={styles.row}>
              <Btn label={t('school.join')} primary disabled={!agree || busy} busy={busy} onPress={() => void join()} />
              <Btn label={t('school.cancel')} onPress={reset} />
            </View>
          </View>
        ) : step === 'leave' && s ? (
          <View style={styles.box}>
            <Text style={styles.small}>{t('school.leave.confirm', { name, school: s.school })}</Text>
            <View style={styles.row}>
              <Btn label={t('school.leave')} danger busy={busy} onPress={() => void leave()} />
              <Btn label={t('school.cancel')} onPress={reset} />
            </View>
          </View>
        ) : null}
    </View>
  );
}

function Btn({ label, onPress, primary = false, danger = false, disabled = false, busy = false }: { label: string; onPress: () => void; primary?: boolean; danger?: boolean; disabled?: boolean; busy?: boolean }) {
  return (
    <Pressable accessibilityRole="button" accessibilityState={{ disabled, busy }} disabled={disabled} onPress={onPress}
      style={[styles.btn, primary && { backgroundColor: '#FFD23F', borderColor: '#FFD23F' }, danger && { backgroundColor: '#B42318', borderColor: '#B42318' }, disabled && { opacity: 0.5 }]}>
      {busy ? <ActivityIndicator color={danger ? '#FFFFFF' : '#17202D'} /> : <Text style={[styles.btnText, danger && { color: '#FFFFFF' }]}>{label}</Text>}
    </Pressable>
  );
}

const styles = StyleSheet.create({
  card: { gap: 8, borderWidth: 1, borderColor: '#E2E6EC', borderRadius: 20, padding: 16, backgroundColor: '#FFFFFF' },
  title: { fontFamily: fontFamily.heading, fontSize: 18, color: '#17202D' },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15, color: '#17202D' },
  big: { fontFamily: fontFamily.heading, fontSize: 20, color: '#17202D' },
  muted: { fontFamily: fontFamily.body, fontSize: 14, color: '#647084' },
  small: { fontFamily: fontFamily.body, fontSize: 13, color: '#17202D' },
  label: { fontFamily: fontFamily.bodyBold, fontSize: 14, color: '#17202D' },
  error: { fontFamily: fontFamily.bodyBold, fontSize: 14, color: '#B42318' },
  code: { borderWidth: 1, borderColor: '#C9D0DA', borderRadius: 14, paddingHorizontal: 14, minHeight: 52, fontSize: 22, letterSpacing: 6, fontFamily: fontFamily.bodyBold, color: '#17202D' },
  row: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  box: { gap: 8, backgroundColor: '#F5F7FA', borderRadius: 16, padding: 12 },
  btn: { borderWidth: 1, borderColor: '#E2E6EC', borderRadius: 14, paddingHorizontal: 16, minHeight: 44, justifyContent: 'center', alignItems: 'center' },
  btnText: { fontFamily: fontFamily.heading, fontSize: 15, color: '#17202D' },
});
