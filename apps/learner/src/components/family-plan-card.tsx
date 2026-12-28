import { useCallback, useEffect, useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { useT } from '@/i18n/use-t';
import { messageOf, request, type FamilyPlanView } from '@/lib/api';
import { fontFamily } from '@/theme/world';
import { Notice } from './ui';

const day = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString('en-ZA', { day: 'numeric', month: 'long', year: 'numeric' }) : '');

/**
 * Grown-ups → Family plan (Sprint 23B), behind the parent PIN. The same as the
 * website, except that buying and cancelling are done on the website (S23-9):
 * see who is on the plan and swap children within the places paid for.
 */
export function FamilyPlanCard({ token }: { token: string | null }) {
  const t = useT();
  const [data, setData] = useState<FamilyPlanView | null>(null);
  const [picked, setPicked] = useState<string[]>([]);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string>();
  const [notice, setNotice] = useState<string>();

  const take = useCallback((d: FamilyPlanView) => { setData(d); setPicked(d.children.filter((c) => c.on_plan).map((c) => c.uuid)); }, []);
  useEffect(() => {
    if (!token) return;
    request<{ data: FamilyPlanView }>('GET', '/family-plan', undefined, token).then((r) => take(r.data)).catch((e) => setError(messageOf(e)));
  }, [token, take]);
  if (!data || (data.offers.length === 0 && !data.plan)) return null;

  const plan = data.plan;
  const seats = plan?.seats ?? 0;
  const changed = plan !== null && [...picked].sort().join() !== data.children.filter((c) => c.on_plan).map((c) => c.uuid).sort().join();
  const save = async () => {
    setBusy(true); setError(undefined); setNotice(undefined);
    try { take((await request<{ data: FamilyPlanView }>('PUT', '/family-plan/members', { children: picked }, token)).data); setNotice(t('fam.saved')); } catch (e) { setError(messageOf(e)); } finally { setBusy(false); }
  };

  return (
    <View style={styles.card}>
      <Text style={styles.cardTitle} accessibilityRole="header">👨‍👩‍👧 {t('fam.title')}</Text>
      <Text style={styles.body}>{t('fam.intro')}</Text>
      {error && <Notice tone="error">{error}</Notice>}
      {notice && <Notice tone="success">{notice}</Notice>}
      {plan ? (
        <>
          <Text style={styles.name}>{t('fam.on', { plan: plan.plan_name, seats: plan.seats })}</Text>
          <Text style={styles.note}>{plan.renews ? t('fam.renews', { date: day(plan.period_end) }) : t('fam.ends', { date: day(plan.period_end) })}</Text>
          <Text style={styles.name}>{t('fam.who')} · {t('fam.seats', { n: picked.length, seats })}</Text>
          {data.children.map((c) => {
            const on = picked.includes(c.uuid);
            const disabled = !!c.blocked || (!on && picked.length >= seats) || busy;
            return (
              <Pressable key={c.uuid} accessibilityRole="checkbox" accessibilityState={{ checked: on, disabled }} disabled={disabled}
                onPress={() => setPicked(on ? picked.filter((u) => u !== c.uuid) : [...picked, c.uuid])}
                style={[styles.child, { borderColor: on ? '#17202D' : '#E3E7EE', backgroundColor: on ? '#FFF8E6' : '#FFFFFF', opacity: disabled && !on ? 0.6 : 1 }]}>
                <Text style={styles.name}>{on ? '☑' : '☐'} {c.first_name}</Text>
                {!!c.blocked && <Text style={styles.note}>{c.blocked}</Text>}
                {!c.blocked && !!c.own_plan && on && <Text style={styles.note}>{t('fam.ownPlan', { plan: c.own_plan })}</Text>}
              </Pressable>
            );
          })}
          <Pressable accessibilityRole="button" disabled={!changed || picked.length < 1 || busy} onPress={() => void save()} style={[styles.buy, { opacity: !changed || busy ? 0.5 : 1 }]}>
            <Text style={styles.buyText}>{t('fam.save')}</Text>
          </Pressable>
        </>
      ) : null}
      <Text style={styles.note}>{t('fam.web')}</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  card: { backgroundColor: '#FFFFFF', borderRadius: 24, borderWidth: 1, borderColor: '#E3E7EE', padding: 18, gap: 10 },
  cardTitle: { fontFamily: fontFamily.heading, fontSize: 18, color: '#17202D' },
  name: { fontFamily: fontFamily.headingBold, fontSize: 15, color: '#17202D' },
  body: { fontFamily: fontFamily.body, fontSize: 14, color: '#647084', lineHeight: 20 },
  note: { fontFamily: fontFamily.body, fontSize: 13, color: '#647084', lineHeight: 18 },
  child: { borderWidth: 2, borderRadius: 16, padding: 12, gap: 4, minHeight: 48 },
  buy: { borderRadius: 18, backgroundColor: '#FFC83D', paddingHorizontal: 16, paddingVertical: 12, minHeight: 52, alignItems: 'center', justifyContent: 'center' },
  buyText: { fontFamily: fontFamily.heading, fontSize: 16, color: '#17202D' },
});
