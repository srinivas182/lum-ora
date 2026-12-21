import { router } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Linking, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { Card, Row, Toggle } from '@/components/grown-up-ui';
import { API_URL, MASTERY_LABEL, messageOf, request, type Approval, type ChildDashboard, type FamilyDashboard } from '@/lib/api';
import { tr } from '@/i18n/tr';
import { fontFamily } from '@/theme/world';

/** Requests waiting for the parent (Sprint 6D), the same as on the website. */
export function Approvals({ items, token, onDone }: { items: Approval[]; token: string | null; onDone: () => void }) {
  const [error, setError] = useState<string>();
  if (items.length === 0) return null;
  async function decide(a: Approval, decision: 'approve' | 'decline') {
    try {
      const r = await request<{ data: { next: string | null } }>('POST', `/approvals/${a.uuid}`, { decision }, token);
      if (r.data.next) router.push(`/family/${a.learner}`);
      onDone();
    } catch (e) {
      setError(messageOf(e));
    }
  }
  return (
    <Card title={tr('ui.waiting-for-you')}>
      {items.map((a) => (
        <View key={a.uuid} style={styles.approval}>
          <Text style={styles.body}>{tr('ui.asked', { name: a.first_name, summary: a.summary })}</Text>
          <View style={styles.row}>
            <Pressable accessibilityRole="button" onPress={() => void decide(a, 'approve')} style={[styles.btn, styles.dark]}><Text style={styles.btnDark}>{a.kind === 'plan' ? tr('ui.yes-choose-plan') : tr('ui.approve')}</Text></Pressable>
            <Pressable accessibilityRole="button" onPress={() => void decide(a, 'decline')} style={[styles.btn, styles.light]}><Text style={styles.btnLight}>{tr('ui.not-now')}</Text></Pressable>
          </View>
        </View>
      ))}
      {error && <Text style={styles.error}>{error}</Text>}
    </Card>
  );
}

/** All children's week on one screen (Sprint 6D). */
export function FamilyOverview({ token }: { token: string | null }) {
  const [data, setData] = useState<FamilyDashboard | null>(null);
  const load = useCallback(() => { request<{ data: FamilyDashboard }>('GET', '/parent/dashboard', undefined, token).then((r) => setData(r.data)).catch(() => undefined); }, [token]);
  useEffect(load, [load]);
  if (!data || data.children.length === 0) return null;
  return (
    <>
      <Approvals items={data.approvals} token={token} onDone={load} />
      <LessonWallet balance={data.wallet_cents ?? 0} token={token} />
      <Card title={tr('ui.this-week')}>
        {data.children.map((c) => (
          <Pressable key={c.uuid} accessibilityRole="button" onPress={() => router.push(`/family/${c.uuid}`)} style={styles.child}>
            <Text style={styles.bold}>{c.first_name}</Text>
            <Text style={styles.body}>{tr('ui.child-week-line', { days: c.days, goal: c.goal, minutes: c.minutes, sessions: c.sessions })}</Text>
            <Text style={styles.muted}>{c.mastered > 0 ? tr('ui.n-mastered', { n: c.mastered }) : tr('ui.no-new-mastered-topics-yet')}</Text>
            {c.alerts > 0 && <Text style={[styles.bold, { color: '#B42318' }]}>{tr('ui.safety-alert-check-in')}</Text>}
          </Pressable>
        ))}
      </Card>
    </>
  );
}

const BEDTIMES = [null, '19:00', '19:30', '20:00', '20:30', '21:00', '21:30', '22:00'];
const LIMITS = [null, 15, 30, 45, 60, 90, 120];

/** One child's dashboard and controls (Sprint 6D). */
export function ChildOverview({ learnerUuid, name, token }: { learnerUuid: string; name: string; token: string | null }) {
  const [data, setData] = useState<ChildDashboard | null>(null);
  const load = useCallback(() => { request<{ data: ChildDashboard }>('GET', `/learners/${learnerUuid}/dashboard`, undefined, token).then((r) => setData(r.data)).catch(() => undefined); }, [learnerUuid, token]);
  useEffect(load, [load]);
  if (!data) return null;
  const c = data.controls;
  const save = async (body: Partial<ChildDashboard['controls']>) => {
    const r = await request<{ data: ChildDashboard['controls'] }>('PUT', `/learners/${learnerUuid}/controls`, { daily_minutes: c.daily_minutes, bedtime: c.bedtime, lum_enabled: c.lum_enabled, ...body }, token);
    setData({ ...data, controls: r.data });
  };
  const w = data.week;
  return (
    <>
      <Approvals items={data.approvals} token={token} onDone={load} />
      <Card title={tr('ui.this-week')}>
        <View style={styles.stats}>
          {[[tr('ui.learning-days'), tr('ui.n-of-goal', { n: w.days, goal: w.goal })], [tr('ui.minutes'), String(w.minutes)], [tr('ui.sessions'), String(w.sessions)], [tr('ui.mastered'), String(w.mastered)]].map(([k, v]) => (
            <View key={k} style={styles.stat}><Text style={styles.muted}>{k}</Text><Text style={styles.big}>{v}</Text></View>
          ))}
        </View>
        {data.mastery_changes.map((m, i) => <Text key={i} style={styles.body}>{m.title}: {MASTERY_LABEL[m.from]} → {MASTERY_LABEL[m.to]}</Text>)}
      </Card>
      {data.weak.length > 0 && (
        <Card title={tr('ui.where-needs-help', { name })}>
          {data.weak.map((t) => (
            <View key={t.topic} style={styles.tip}>
              <Text style={styles.bold}>{t.title} · {t.skill}</Text>
              {t.tip && <Text style={styles.body}>How to help at home: {t.tip}</Text>}
            </View>
          ))}
        </Card>
      )}
      {data.by_subject.length > 0 && (
        <Card title={tr('ui.mastery-by-subject')} body={tr('ui.sees-words-not-numbers', { name })}>
          {data.by_subject.map((s) => <Text key={s.subject} style={styles.body}>{s.subject}: {s.practising} practising · {s.confident} confident · {s.mastered} mastered</Text>)}
        </Card>
      )}
      <Card title={tr('ui.learning-time')} body={c.now.resting ? tr('ui.is-resting-now', { name }) : `${tr('ui.learned-minutes-today', { name, n: c.now.minutes_today })} ${tr('ui.applies-everywhere')}`}>
        <Text style={styles.muted}>{tr('ui.daily-limit')}</Text>
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chips}>
          {LIMITS.map((m) => (
            <Pressable key={String(m)} accessibilityRole="radio" accessibilityState={{ checked: c.daily_minutes === m }} onPress={() => void save({ daily_minutes: m })} style={[styles.chip, c.daily_minutes === m && styles.dark]}>
              <Text style={c.daily_minutes === m ? styles.btnDark : styles.btnLight}>{m === null ? tr('ui.no-limit') : `${m} min`}</Text>
            </Pressable>
          ))}
        </ScrollView>
        <Text style={styles.muted}>{tr('ui.bedtime')}</Text>
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chips}>
          {BEDTIMES.map((b) => (
            <Pressable key={String(b)} accessibilityRole="radio" accessibilityState={{ checked: c.bedtime === b }} onPress={() => void save({ bedtime: b })} style={[styles.chip, c.bedtime === b && styles.dark]}>
              <Text style={c.bedtime === b ? styles.btnDark : styles.btnLight}>{b ?? tr('ui.none')}</Text>
            </Pressable>
          ))}
        </ScrollView>
        <Row label="Lum AI" right={<Toggle label={tr('ui.lum-ai-on')} value={c.lum_enabled} onChange={(v) => void save({ lum_enabled: v })} />} />
        {/* Sprint 11B: gentle break reminder, the same as the website. */}
        <Text style={styles.muted}>{tr('parent.break')}</Text>
        <ScrollView horizontal showsHorizontalScrollIndicator={false} contentContainerStyle={styles.chips}>
          {BREAKS.map((m) => (
            <Pressable key={String(m)} accessibilityRole="radio" accessibilityState={{ checked: (c.break_minutes ?? null) === m }} onPress={() => void save({ break_minutes: m })} style={[styles.chip, (c.break_minutes ?? null) === m && styles.dark]}>
              <Text style={(c.break_minutes ?? null) === m ? styles.btnDark : styles.btnLight}>{m === null ? tr('parent.break.default', { n: c.break_default ?? 25 }) : m === 0 ? tr('parent.break.off') : `${m} min`}</Text>
            </Pressable>
          ))}
        </ScrollView>
        <Text style={styles.muted}>{tr('parent.break.help')}</Text>
      </Card>
    </>
  );
}

const BREAKS: (number | null)[] = [null, 10, 15, 20, 30, 45, 60, 0];

const GATEWAY_NAME: Record<string, string> = { yoco: 'Card (Yoco)', paystack: 'Card or EFT (Paystack)' };

/** Sprint 17B: the family lesson wallet, with top-ups through the payment gateways (opened in the browser). */
function LessonWallet({ balance, token }: { balance: number; token: string | null }) {
  const [open, setOpen] = useState(false);
  const [info, setInfo] = useState<{ gateways: string[]; amounts: number[] } | null>(null);
  const [amount, setAmount] = useState(20000);
  const [gateway, setGateway] = useState('');
  const [error, setError] = useState<string | null>(null);
  useEffect(() => {
    if (!open || info) return;
    request<{ data: { gateways: string[]; amounts: number[] } }>('GET', '/me/wallet', undefined, token).then((r) => { setInfo(r.data); setGateway(r.data.gateways[0] ?? ''); }).catch((e) => setError(messageOf(e)));
  }, [open, info, token]);
  const pay = async () => {
    setError(null);
    try {
      const r = await request<{ data: { url: string } }>('POST', '/me/wallet/topups', { amount_cents: amount, gateway, return_url: `${API_URL}/parent` }, token);
      await Linking.openURL(r.data.url);
    } catch (e) { setError(messageOf(e)); }
  };
  const chip = (label: string, on: boolean, onPress: () => void, key: string) => (
    <Pressable key={key} accessibilityRole="button" accessibilityState={{ selected: on }} onPress={onPress} style={[styles.walletChip, on && styles.walletChipOn]}>
      <Text style={styles.walletChipText}>{label}</Text>
    </Pressable>
  );
  return (
    <Card title="Lesson wallet">
      <Text style={styles.wallet}>R{(balance / 100).toFixed(2)}</Text>
      <Text style={styles.walletNote}>Lessons with Lumora teachers are paid from here. The price is held when a lesson is booked and returned if it’s cancelled in time.</Text>
      <Pressable accessibilityRole="button" onPress={() => setOpen(!open)} style={styles.walletButton}><Text style={styles.walletButtonText}>{open ? 'Close' : 'Top up'}</Text></Pressable>
      {open && info && (info.gateways.length === 0 ? <Text style={styles.walletNote}>Top-ups aren’t switched on yet. You can pay by EFT; Lumora adds it to the wallet.</Text> : (
        <View style={{ gap: 8 }}>
          <View style={styles.walletRow}>{info.amounts.map((a) => chip(`R${a / 100}`, amount === a, () => setAmount(a), String(a)))}</View>
          <View style={styles.walletRow}>{info.gateways.map((g) => chip(GATEWAY_NAME[g] ?? g, gateway === g, () => setGateway(g), g))}</View>
          <Pressable accessibilityRole="button" onPress={() => void pay()} style={styles.walletButton}><Text style={styles.walletButtonText}>Pay R{amount / 100}</Text></Pressable>
        </View>
      ))}
      {error && <Text style={[styles.walletNote, { color: '#B42318' }]}>{error}</Text>}
    </Card>
  );
}

const styles = StyleSheet.create({
  walletButton: { alignSelf: 'flex-start', backgroundColor: '#17202D', borderRadius: 999, paddingHorizontal: 18, paddingVertical: 10, marginTop: 6 },
  walletButtonText: { fontFamily: fontFamily.bodyBold, color: '#FFFFFF', fontSize: 14 },
  walletRow: { flexDirection: 'row', flexWrap: 'wrap', gap: 6 },
  walletChip: { borderWidth: 1, borderColor: '#E3E7EE', borderRadius: 999, paddingHorizontal: 12, paddingVertical: 7 },
  walletChipOn: { backgroundColor: '#FFF1C2', borderColor: '#17202D' },
  walletChipText: { fontFamily: fontFamily.bodyBold, fontSize: 13, color: '#17202D' },
  wallet: { fontFamily: fontFamily.heading, fontSize: 26, color: '#17202D' },
  walletNote: { fontFamily: fontFamily.body, fontSize: 13, color: '#647084' },
  body: { fontFamily: 'DMSans_400Regular', fontSize: 14, color: '#17202D' },
  bold: { fontFamily: 'Manrope_800ExtraBold', fontSize: 15, color: '#17202D' },
  muted: { fontFamily: 'DMSans_700Bold', fontSize: 12, color: '#647084' },
  big: { fontFamily: 'Manrope_800ExtraBold', fontSize: 22, color: '#17202D' },
  error: { fontFamily: 'DMSans_700Bold', fontSize: 13, color: '#B42318' },
  approval: { gap: 8, paddingVertical: 8, borderTopWidth: 1, borderTopColor: '#E6E9EF' },
  row: { flexDirection: 'row', gap: 8 },
  btn: { borderRadius: 12, paddingHorizontal: 14, minHeight: 44, justifyContent: 'center' },
  dark: { backgroundColor: '#17202D' },
  light: { backgroundColor: '#F5F7FA' },
  btnDark: { color: '#FFFFFF', fontFamily: 'Manrope_800ExtraBold', fontSize: 14 },
  btnLight: { color: '#17202D', fontFamily: 'Manrope_800ExtraBold', fontSize: 14 },
  child: { gap: 2, paddingVertical: 10, borderTopWidth: 1, borderTopColor: '#E6E9EF' },
  stats: { flexDirection: 'row', flexWrap: 'wrap', gap: 8 },
  stat: { flexBasis: '47%', flexGrow: 1, backgroundColor: '#F5F7FA', borderRadius: 14, padding: 10 },
  tip: { gap: 2, paddingVertical: 6 },
  chips: { gap: 6, paddingVertical: 4 },
  chip: { borderRadius: 999, paddingHorizontal: 14, minHeight: 40, justifyContent: 'center', backgroundColor: '#F5F7FA' },
});
