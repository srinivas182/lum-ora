import { worldKeys, worlds } from '@lumora/tokens';
import { router } from 'expo-router';
import { useState } from 'react';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { Lumi } from '@/components/lumi';
import { AuthShell, Button, Title } from '@/components/ui';
import { useT } from '@/i18n/use-t';
import { fontFamily } from '@/theme/world';

/** First screen: a preview of the three age worlds, then sign in or create a family account. */
export default function Welcome() {
  const t = useT();
  const [index, setIndex] = useState(1);
  const w = worlds[worldKeys[index]];

  return (
    <AuthShell>
      <Title sub={t('welcome.subtitle')}>{t('welcome.title')}</Title>
      <View style={[styles.preview, { backgroundColor: w.colors.background, borderColor: w.colors.border, borderRadius: w.radius.lg }]}>
        <Lumi size={w.key === 'little' ? 104 : 80} mood="happy" />
        <Text style={[styles.band, { color: w.colors.accentText }]}>{w.band} · {w.ages.from}–{w.ages.to}</Text>
        <Text style={[styles.name, { color: w.colors.text }]}>{w.name}</Text>
      </View>
      <View style={styles.dots} accessibilityRole="tablist">
        {worldKeys.map((k, i) => (
          <Pressable key={k} accessibilityRole="tab" accessibilityLabel={worlds[k].band} accessibilityState={{ selected: i === index }} onPress={() => setIndex(i)} style={[styles.pill, i === index && { backgroundColor: '#17202D' }]}>
            <Text style={[styles.pillText, i === index && { color: '#FFFFFF' }]}>{worlds[k].band.split(' ')[0]}</Text>
          </Pressable>
        ))}
      </View>
      <Button label={t('welcome.signIn')} onPress={() => router.push('/sign-in')} />
      <Button variant="ghost" label={t('welcome.signUp')} onPress={() => router.push('/sign-up')} />
    </AuthShell>
  );
}

const styles = StyleSheet.create({
  preview: { alignItems: 'center', padding: 24, gap: 6, borderWidth: 1 },
  band: { fontFamily: fontFamily.heading, fontSize: 12, letterSpacing: 1.2, textTransform: 'uppercase', marginTop: 8 },
  name: { fontFamily: fontFamily.heading, fontSize: 26 },
  dots: { flexDirection: 'row', justifyContent: 'center', gap: 8 },
  pill: { paddingHorizontal: 14, minHeight: 36, justifyContent: 'center', borderRadius: 999, backgroundColor: '#FFFFFF', borderWidth: 1, borderColor: '#E3E7EE' },
  pillText: { fontFamily: fontFamily.headingBold, fontSize: 13, color: '#647084' },
});
