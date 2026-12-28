import { Redirect, router } from 'expo-router';
import { useCallback, useEffect, useState } from 'react';
import { Linking, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { AvatarBadge } from '@/components/avatar';
import { FamilyOverview } from '@/components/parent-dashboard';
import { FamilyPlanCard } from '@/components/family-plan-card';
import { ReferralCard } from '@/components/referral-card';
import { FamilyPlans } from '@/components/family-plans';
import { Button } from '@/components/ui';
import { API_URL, request, type Learner } from '@/lib/api';
import { gatePassedRecently } from '@/session/gate-pass';
import { useSession } from '@/session/session';
import { useLowData } from '@/theme/low-data';
import { fontFamily } from '@/theme/world';
import { tr } from '@/i18n/tr';

/** Grown-ups (behind the parent PIN): parent portal, each child's plan (read-only), low-data mode, sign out. */
export default function GrownUps() {
  const { account, guardianToken, ownLogin, signOut, refresh } = useSession();
  const [closed, setClosed] = useState<Learner[]>([]);
  const loadClosed = useCallback(async () => {
    if (!guardianToken || ownLogin) return;
    try {
      setClosed((await request<{ data: Learner[] }>('GET', '/learners?closed=1', undefined, guardianToken)).data);
    } catch {
      setClosed([]);
    }
  }, [guardianToken, ownLogin]);
  useEffect(() => { void loadClosed(); }, [loadClosed]);
  const { preference, setPreference, enabled } = useLowData();
  const [allowed] = useState(() => gatePassedRecently());
  if (!allowed) return <Redirect href="/who" />;

  return (
    <SafeAreaView style={styles.safe}>
      <ScrollView contentContainerStyle={styles.wrap}>
        <Text style={styles.title} accessibilityRole="header">{tr('who.grownUps')}</Text>
        <Text style={styles.sub}>Signed in as {account?.name}</Text>

        <View style={styles.card}>
          <Text style={styles.cardTitle}>{tr('ui.family-and-privacy')}</Text>
          <Text style={styles.body}>{tr('ui.everything-here-is-also-on-the')}</Text>
          <Button variant="dark" label={tr('ui.open-the-parent-portal')} onPress={() => void Linking.openURL(`${API_URL}/parent`)} />
        </View>

        {!ownLogin && <FamilyOverview token={guardianToken} />}
        {!ownLogin && (
          <View style={styles.card}>
            <Text style={styles.cardTitle}>{tr('ui.your-children')}</Text>
            {account?.learners.map((l) => (
              <Pressable key={l.uuid} accessibilityRole="button" onPress={() => router.push(`/family/${l.uuid}`)} style={styles.childRow}>
                <AvatarBadge choice={l.avatar} world={l.world.key} size={44} />
                <View style={{ flex: 1 }}>
                  <Text style={styles.childName}>{l.display_name}</Text>
                  <Text style={styles.body}>{tr('ui.privacy-data-profile-own-login')}</Text>
                </View>
                <Text style={styles.chev}>›</Text>
              </Pressable>
            ))}
            {closed.map((l) => (
              <View key={l.uuid} style={styles.childRow}>
                <Text style={[styles.body, { flex: 1 }]}>{l.display_name} (closed, can be restored)</Text>
                <Button variant="link" label={tr('ui.restore')} onPress={() => void request('POST', `/learners/${l.uuid}/restore`, undefined, guardianToken).then(refresh).then(loadClosed)} />
              </View>
            ))}
            <Button variant="ghost" label={tr('ui.account-security')} onPress={() => router.push('/family/account')} />
          </View>
        )}

        {!ownLogin && <ReferralCard token={guardianToken} />}
        {!ownLogin && (account?.learners.length ?? 0) > 1 && <FamilyPlanCard token={guardianToken} />}
        {!ownLogin && <FamilyPlans learners={account?.learners ?? []} token={guardianToken} />}

        <View style={styles.card}>
          <Text style={styles.cardTitle}>Low-data mode {enabled ? '· on' : ''}</Text>
          <Text style={styles.body}>{tr('ui.turns-off-moving-animations-loads-smaller')}</Text>
          <View style={styles.segment} accessibilityRole="radiogroup">
            {(['auto', 'on', 'off'] as const).map((p) => (
              <Pressable key={p} accessibilityRole="radio" accessibilityState={{ checked: preference === p }} onPress={() => setPreference(p)} style={[styles.option, preference === p && styles.optionOn]}>
                <Text style={[styles.optionText, preference === p && { color: '#FFFFFF' }]}>{p === 'auto' ? tr('ui.automatic') : p === 'on' ? tr('ui.always-on') : 'Off'}</Text>
              </Pressable>
            ))}
          </View>
        </View>

        <Button variant="ghost" label={tr('ui.back-to-whos-learning')} onPress={() => router.replace('/who')} />
        <Button variant="link" label={tr('ui.sign-out-of-this-device')} onPress={() => void signOut().then(() => router.replace('/welcome'))} />
      </ScrollView>
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: '#F5F7FA' },
  wrap: { padding: 24, gap: 16, maxWidth: 560, width: '100%', alignSelf: 'center' },
  title: { fontFamily: fontFamily.heading, fontSize: 32, color: '#17202D' },
  sub: { fontFamily: fontFamily.body, fontSize: 15, color: '#647084' },
  card: { backgroundColor: '#FFFFFF', borderRadius: 24, borderWidth: 1, borderColor: '#E3E7EE', padding: 18, gap: 10 },
  cardTitle: { fontFamily: fontFamily.heading, fontSize: 18, color: '#17202D' },
  body: { fontFamily: fontFamily.body, fontSize: 14, color: '#647084', lineHeight: 20 },
  segment: { flexDirection: 'row', gap: 6, backgroundColor: '#F5F7FA', borderRadius: 16, padding: 4 },
  option: { flex: 1, minHeight: 44, borderRadius: 12, alignItems: 'center', justifyContent: 'center' },
  optionOn: { backgroundColor: '#17202D' },
  optionText: { fontFamily: fontFamily.headingBold, fontSize: 14, color: '#647084' },
  childRow: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 8, borderTopWidth: 1, borderTopColor: '#E3E7EE', minHeight: 56 },
  childName: { fontFamily: fontFamily.headingBold, fontSize: 16, color: '#17202D' },
  chev: { fontFamily: fontFamily.heading, fontSize: 24, color: '#647084' },
});
