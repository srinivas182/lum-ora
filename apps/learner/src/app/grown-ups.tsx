import { Redirect, router } from 'expo-router';
import { useState } from 'react';
import { Linking, Pressable, ScrollView, StyleSheet, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { FamilyPlans } from '@/components/family-plans';
import { Button } from '@/components/ui';
import { API_URL } from '@/lib/api';
import { gatePassedRecently } from '@/session/gate-pass';
import { useSession } from '@/session/session';
import { useLowData } from '@/theme/low-data';
import { fontFamily } from '@/theme/world';

/** Grown-ups (behind the parent PIN): parent portal, each child's plan (read-only), low-data mode, sign out. */
export default function GrownUps() {
  const { account, guardianToken, ownLogin, signOut } = useSession();
  const { preference, setPreference, enabled } = useLowData();
  const [allowed] = useState(() => gatePassedRecently());
  if (!allowed) return <Redirect href="/who" />;

  return (
    <SafeAreaView style={styles.safe}>
      <ScrollView contentContainerStyle={styles.wrap}>
        <Text style={styles.title} accessibilityRole="header">Grown-ups</Text>
        <Text style={styles.sub}>Signed in as {account?.name}</Text>

        <View style={styles.card}>
          <Text style={styles.cardTitle}>Family and privacy</Text>
          <Text style={styles.body}>Add children, change consent, give a 13+ child their own login and download data in the parent portal.</Text>
          <Button variant="dark" label="Open the parent portal" onPress={() => void Linking.openURL(`${API_URL}/parent`)} />
        </View>

        {!ownLogin && <FamilyPlans learners={account?.learners ?? []} token={guardianToken} />}

        <View style={styles.card}>
          <Text style={styles.cardTitle}>Low-data mode {enabled ? '· on' : ''}</Text>
          <Text style={styles.body}>Turns off moving animations, loads smaller pictures and skips downloads in advance.</Text>
          <View style={styles.segment} accessibilityRole="radiogroup">
            {(['auto', 'on', 'off'] as const).map((p) => (
              <Pressable key={p} accessibilityRole="radio" accessibilityState={{ checked: preference === p }} onPress={() => setPreference(p)} style={[styles.option, preference === p && styles.optionOn]}>
                <Text style={[styles.optionText, preference === p && { color: '#FFFFFF' }]}>{p === 'auto' ? 'Automatic' : p === 'on' ? 'Always on' : 'Off'}</Text>
              </Pressable>
            ))}
          </View>
        </View>

        <Button variant="ghost" label="Back to Who’s learning?" onPress={() => router.replace('/who')} />
        <Button variant="link" label="Sign out of this device" onPress={() => void signOut().then(() => router.replace('/welcome'))} />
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
});
