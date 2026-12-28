import { useEffect, useState } from 'react';
import { Pressable, Share, StyleSheet, Text, View } from 'react-native';
import { useT } from '@/i18n/use-t';
import { request, type ReferralView } from '@/lib/api';
import { fontFamily } from '@/theme/world';

/** Grown-ups → Invite a family (Sprint 24B), the same as the website, with the phone's share sheet. Counts only. */
export function ReferralCard({ token }: { token: string | null }) {
  const t = useT();
  const [data, setData] = useState<ReferralView | null>(null);
  useEffect(() => {
    if (!token) return;
    request<{ data: ReferralView }>('GET', '/referrals', undefined, token).then((r) => setData(r.data)).catch(() => undefined);
  }, [token]);
  if (!data) return null;
  return (
    <View style={styles.card}>
      <Text style={styles.cardTitle} accessibilityRole="header">🎁 {t('ref.title')}</Text>
      <Text style={styles.body}>{t('ref.intro')}</Text>
      <Text style={styles.name}>{t('ref.code')}: <Text style={styles.code}>{data.code}</Text></Text>
      <Text style={styles.note}>{t('ref.counts', { joined: data.joined, rewarded: data.rewarded })}</Text>
      <Pressable accessibilityRole="button" onPress={() => void Share.share({ message: t('ref.message', { link: data.link }) })} style={styles.buy}>
        <Text style={styles.buyText}>{t('ref.share')}</Text>
      </Pressable>
    </View>
  );
}

const styles = StyleSheet.create({
  card: { backgroundColor: '#FFFFFF', borderRadius: 24, borderWidth: 1, borderColor: '#E3E7EE', padding: 18, gap: 10 },
  cardTitle: { fontFamily: fontFamily.heading, fontSize: 18, color: '#17202D' },
  name: { fontFamily: fontFamily.headingBold, fontSize: 15, color: '#17202D' },
  code: { fontFamily: fontFamily.heading, fontSize: 18, letterSpacing: 1 },
  body: { fontFamily: fontFamily.body, fontSize: 14, color: '#647084', lineHeight: 20 },
  note: { fontFamily: fontFamily.body, fontSize: 13, color: '#647084' },
  buy: { borderRadius: 18, backgroundColor: '#FFC83D', paddingHorizontal: 16, paddingVertical: 12, minHeight: 52, alignItems: 'center', justifyContent: 'center' },
  buyText: { fontFamily: fontFamily.heading, fontSize: 16, color: '#17202D' },
});
