import { useEffect, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { messageOf, request, type Billing, type Learner } from '@/lib/api';
import { fontFamily } from '@/theme/world';
import { Notice } from './ui';

/**
 * Grown-ups → each child's plan and what it includes. Read-only: the app
 * shows no prices and no way to buy (Sprint 2 spec, D1; in-app purchase
 * comes in Sprint 3).
 */
export function FamilyPlans({ learners, token }: { learners: Learner[]; token: string | null }) {
  const [plans, setPlans] = useState<Record<string, Billing>>({});
  const [error, setError] = useState<string>();

  useEffect(() => {
    if (!token) return;
    Promise.all(learners.map(async (l) => [l.uuid, (await request<{ data: Billing }>('GET', `/learners/${l.uuid}/billing`, undefined, token)).data] as const))
      .then((rows) => setPlans(Object.fromEntries(rows)))
      .catch((e) => setError(messageOf(e)));
  }, [learners, token]);

  if (learners.length === 0) return null;

  return (
    <View style={styles.card}>
      <Text style={styles.cardTitle} accessibilityRole="header">Plans</Text>
      {error && <Notice tone="error">{error}</Notice>}
      {learners.map((l) => {
        const b = plans[l.uuid];
        const shown = b?.plan.features.filter((f) => f.value !== false && f.value !== 0) ?? [];
        return (
          <View key={l.uuid} style={styles.row}>
            <Text style={styles.name}>{l.first_name} · {b ? b.plan.name : '…'}</Text>
            {b?.subscription?.status === 'cancelled' && b.subscription.period_end && (
              <Text style={styles.body}>Ends on {new Date(b.subscription.period_end).toLocaleDateString('en-ZA', { day: 'numeric', month: 'long' })}.</Text>
            )}
            {shown.map((f) => <Text key={f.key} style={styles.body}>• {f.label}: {f.display}</Text>)}
          </View>
        );
      })}
      <Text style={styles.note}>Plans are managed in your Lumora account. A change shows here straight away.</Text>
    </View>
  );
}

const styles = StyleSheet.create({
  card: { backgroundColor: '#FFFFFF', borderRadius: 24, borderWidth: 1, borderColor: '#E3E7EE', padding: 18, gap: 12 },
  cardTitle: { fontFamily: fontFamily.heading, fontSize: 18, color: '#17202D' },
  row: { gap: 2, paddingVertical: 6, borderTopWidth: 1, borderTopColor: '#E3E7EE' },
  name: { fontFamily: fontFamily.headingBold, fontSize: 15, color: '#17202D' },
  body: { fontFamily: fontFamily.body, fontSize: 14, color: '#647084', lineHeight: 20 },
  note: { fontFamily: fontFamily.body, fontSize: 13, color: '#647084' },
});
