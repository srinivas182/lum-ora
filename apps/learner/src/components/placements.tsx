import { useCallback, useEffect, useState } from 'react';
import { StyleSheet, Text, View } from 'react-native';
import { Card } from '@/components/grown-up-ui';
import { Button } from '@/components/ui';
import { tr } from '@/i18n/tr';
import { messageOf, request, type Learner, type OpportunityApplicationView } from '@/lib/api';
import { fontFamily } from '@/theme/world';

/** Sprint 21B, parent side in the app (same as the website): the child's applications, offer details, accept or decline. */
export function ChildPlacementsCard({ learner, token }: { learner: Learner; token: string | null }) {
  const [apps, setApps] = useState<OpportunityApplicationView[] | null>(null);
  const [error, setError] = useState<string | null>(null);
  const base = `/learners/${learner.uuid}`;
  const load = useCallback(() => { request<{ data: { applications: OpportunityApplicationView[] } }>('GET', `${base}/opportunities`, undefined, token).then((r) => setApps(r.data.applications)).catch(() => setApps([])); }, [base, token]);
  useEffect(load, [load]);
  if (learner.age < 14 || !apps || apps.length === 0) return null;
  const answer = (a: OpportunityApplicationView, accept: boolean) => { setError(null); request('POST', `${base}/applications/${a.uuid}/offer`, { accept }, token).then(load).catch((e) => setError(messageOf(e))); };
  return (
    <Card title={tr('opp.title')}>
      {error && <Text accessibilityRole="alert" style={[styles.small, { color: '#B42318' }]}>{error}</Text>}
      {apps.map((a) => (
        <View key={a.uuid} style={styles.row}>
          <Text style={styles.bold}>{a.listing.title} · {a.listing.organisation}</Text>
          <Text style={styles.small}>{tr(`opp.st.${a.status}` as Parameters<typeof tr>[0])} · {a.listing.flexible ? tr('opp.flexible') : `${a.listing.starts_on} – ${a.listing.ends_on}`} · {a.listing.day_start}–{a.listing.day_end}</Text>
          {a.details && (
            <View style={styles.details}>
              <Text style={styles.bold}>{tr('opp.details')}</Text>
              <Text style={styles.small}>📍 {a.details.address}</Text>
              <Text style={styles.small}>{tr('opp.supervisor', { name: a.details.supervisor ?? '' })} · ☎ {a.details.work_phone}</Text>
              {!!a.details.offer_note && <Text style={styles.small}>“{a.details.offer_note}”</Text>}
              {!!a.listing.bring && <Text style={styles.small}>{tr('opp.bring', { what: a.listing.bring })}</Text>}
            </View>
          )}
          {a.status === 'offered' && (
            <View style={{ gap: 6 }}>
              <Button label={tr('opp.accept')} onPress={() => answer(a, true)} />
              <Button variant="ghost" label={tr('opp.decline')} onPress={() => answer(a, false)} />
            </View>
          )}
        </View>
      ))}
    </Card>
  );
}

const styles = StyleSheet.create({
  row: { gap: 4, paddingVertical: 8, borderTopWidth: 1, borderTopColor: '#E4E7EC' },
  details: { backgroundColor: '#F6F7F9', borderRadius: 12, padding: 10, gap: 2 },
  bold: { fontFamily: fontFamily.bodyBold, fontSize: 14, color: '#17202D' },
  small: { fontFamily: fontFamily.body, fontSize: 13, color: '#17202D' },
});
