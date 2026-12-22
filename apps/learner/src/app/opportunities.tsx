import { router } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Pressable, StyleSheet, Switch, Text, TextInput, View } from 'react-native';
import { Button, WorldScreen } from '@/components/ui';
import { useT } from '@/i18n/use-t';
import { messageOf, request, type OpportunitiesHome, type OpportunityListing } from '@/lib/api';
import { useSession } from '@/session/session';
import { fontFamily, useWorld } from '@/theme/world';

const day = (d: string | null) => (d ? new Date(`${d}T12:00:00`).toLocaleDateString('en-ZA', { day: 'numeric', month: 'short' }) : '');

/** Sprint 21B: job shadowing and internships in the app, the same as the website. */
export default function OpportunitiesScreen() {
  const t = useT();
  const tk = (k: string, v?: Record<string, string | number>) => t(k as Parameters<typeof t>[0], v);
  const { world } = useWorld();
  const c = world.colors;
  const { learner, learnerToken, guardianToken } = useSession();
  const token = learnerToken ?? guardianToken;
  const base = learner ? `/learners/${learner.uuid}` : null;
  const [home, setHome] = useState<OpportunitiesHome | null>(null);
  const [type, setType] = useState('');
  const [open, setOpen] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const load = useCallback(() => { if (base) request<{ data: OpportunitiesHome }>('GET', `${base}/opportunities${type ? `?type=${type}` : ''}`, undefined, token).then((r) => setHome(r.data)).catch((e) => setError(messageOf(e))); }, [base, type, token]);
  useEffect(load, [load]);
  const box = [styles.card, { backgroundColor: c.surface, borderColor: c.border, borderRadius: world.radius.lg }];
  const chip = (on: boolean) => [styles.chip, { borderColor: c.border, backgroundColor: on ? c.accentSoft : c.surface }];
  const facts = (o: OpportunityListing) => `📍 ${o.virtual ? t('opp.virtual') : o.town} · 📅 ${o.flexible ? t('opp.flexible') : t('opp.when', { from: day(o.starts_on), to: day(o.ends_on) })} · ${t('opp.hours', { days: o.days ?? 1, start: o.day_start ?? '', end: o.day_end ?? '' })} · ${t('opp.places', { n: o.places ?? 1 })} · ${t('opp.closes', { date: day(o.closes_on) })}`;

  return (
    <WorldScreen>
      <Pressable accessibilityRole="link" onPress={() => (router.canGoBack() ? router.back() : router.replace('/'))} style={{ minHeight: 40, justifyContent: 'center' }}>
        <Text style={[styles.bold, { color: c.accentText }]}>← {t('opp.title')}</Text>
      </Pressable>
      <Text accessibilityRole="header" style={[styles.h1, { color: c.text }]}>🏗️ {t('opp.title')}</Text>
      <Text style={[styles.body, { color: c.text }]}>{t('opp.intro')}</Text>
      {error && <Text accessibilityRole="alert" style={[styles.bold, { color: c.accentText }]}>{error}</Text>}
      {message && <Text style={[styles.bold, { color: c.text, backgroundColor: c.accentSoft, padding: 10, borderRadius: 12 }]}>{message}</Text>}
      <View style={styles.wrap}>{['', 'job_shadowing', 'internship'].map((k) => <Pressable key={k} accessibilityRole="button" accessibilityState={{ selected: type === k }} onPress={() => setType(k)} style={chip(type === k)}><Text style={[styles.small, { color: c.text }]}>{k ? tk(`opp.type.${k}`) : t('opp.all')}</Text></Pressable>)}</View>
      {home?.listings.length === 0 && <View style={box}><Text style={[styles.body, { color: c.text }]}>{t('opp.none')}</Text></View>}
      {home?.listings.map((o) => (
        <View key={o.uuid} style={box}>
          <Text style={[styles.small, { color: c.textMuted }]}>{tk(`opp.type.${o.type}`)} · {o.organisation}</Text>
          <Text style={[styles.h2, { color: c.text }]}>{o.title}</Text>
          {!!o.why_careers?.length && <Text style={[styles.small, { color: c.accentText }]}>✨ {t('opp.why', { careers: o.why_careers.join(', ') })}</Text>}
          <Text style={[styles.small, { color: c.text }]}>{o.description}</Text>
          <Text style={[styles.small, { color: c.text, fontFamily: fontFamily.bodyBold }]}>{facts(o)}</Text>
          {!!o.bring && <Text style={[styles.small, { color: c.text }]}>{t('opp.bring', { what: o.bring })}</Text>}
          {o.application ? <Text style={[styles.bold, { color: c.text, backgroundColor: c.accentSoft, padding: 8, borderRadius: 10 }]}>{tk(`opp.st.${o.application.status}`)}</Text>
            : open === o.uuid && base ? <Apply base={base} token={token} o={o} onDone={(m) => { setOpen(null); setMessage(m); load(); }} onError={setError} />
              : <Button label={t('opp.apply')} onPress={() => setOpen(o.uuid)} />}
        </View>
      ))}
      {home && (
        <View style={box}>
          <Text style={[styles.h2, { color: c.text }]}>{t('opp.mine')}</Text>
          {home.applications.length === 0 && <Text style={[styles.small, { color: c.textMuted }]}>{t('opp.noApps')}</Text>}
          {home.applications.map((a) => (
            <View key={a.uuid} style={[styles.session, { backgroundColor: c.backgroundAlt }]}>
              <Text style={[styles.bold, { color: c.text }]}>{a.listing.title}</Text>
              <Text style={[styles.small, { color: c.text }]}>{a.listing.organisation} · {tk(`opp.st.${a.status}`)}</Text>
              {a.status === 'offered' && <Text style={[styles.small, { color: c.text }]}>{t('opp.offeredKid')}</Text>}
              {a.status === 'accepted' && <Text style={[styles.small, { color: c.text }]}>{t('opp.acceptedKid')}</Text>}
              {!!a.host_note && <Text style={[styles.small, { color: c.text }]}>“{a.host_note}”</Text>}
              {['awaiting_parent', 'sent', 'shortlisted', 'offered'].includes(a.status) && base && <Button variant="link" label={t('opp.withdraw')} onPress={() => { request('POST', `${base}/applications/${a.uuid}/withdraw`, {}, token).then(load).catch((e) => setError(messageOf(e))); }} />}
            </View>
          ))}
        </View>
      )}
    </WorldScreen>
  );
}

function Apply({ base, token, o, onDone, onError }: { base: string; token: string | null; o: OpportunityListing; onDone: (m: string) => void; onError: (e: string) => void }) {
  const t = useT();
  const { world } = useWorld();
  const c = world.colors;
  const [motivation, setMotivation] = useState('');
  const [cv, setCv] = useState(true);
  const [busy, setBusy] = useState(false);
  const send = () => { setBusy(true); request('POST', `${base}/opportunities/${o.uuid}/apply`, { motivation, share_cv: cv }, token).then(() => onDone(t('opp.sent'))).catch((e) => onError(messageOf(e))).finally(() => setBusy(false)); };
  return (
    <View style={{ gap: 8 }}>
      <Text style={[styles.bold, { color: c.text }]}>{t('opp.motivation')}</Text>
      <TextInput value={motivation} onChangeText={setMotivation} multiline maxLength={1000} accessibilityLabel={t('opp.motivation')} style={[styles.input, { borderColor: c.border, color: c.text }]} />
      <View style={[styles.wrap, { alignItems: 'center' }]}><Switch value={cv} onValueChange={setCv} accessibilityLabel={t('opp.shareCv')} /><Text style={[styles.small, { color: c.text, flex: 1 }]}>{t('opp.shareCv')}</Text></View>
      <Button label={t('opp.send')} loading={busy} disabled={motivation.trim().length < 30} onPress={send} />
    </View>
  );
}

const styles = StyleSheet.create({
  h1: { fontFamily: fontFamily.heading, fontSize: 28 },
  h2: { fontFamily: fontFamily.heading, fontSize: 21 },
  body: { fontFamily: fontFamily.body, fontSize: 16, lineHeight: 22 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 15 },
  small: { fontFamily: fontFamily.body, fontSize: 13, lineHeight: 18 },
  card: { borderWidth: 1, padding: 14, gap: 8 },
  session: { padding: 10, borderRadius: 12, gap: 4 },
  wrap: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  chip: { borderWidth: 1, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 6 },
  input: { borderWidth: 1, borderRadius: 10, padding: 8, minHeight: 90, textAlignVertical: 'top', fontFamily: fontFamily.body, fontSize: 15 },
});
