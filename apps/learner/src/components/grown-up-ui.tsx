import type { ReactNode } from 'react';
import { Pressable, ScrollView, StyleSheet, Switch, Text, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import { fontFamily } from '@/theme/world';

/** Calm, neutral grown-up screens (same look as Grown-ups and the parent portal). */
export function GrownUpScreen({ title, sub, children }: { title: string; sub?: string; children: ReactNode }) {
  return (
    <SafeAreaView style={styles.safe}>
      <ScrollView contentContainerStyle={styles.wrap}>
        <Text style={styles.title} accessibilityRole="header">{title}</Text>
        {sub && <Text style={styles.sub}>{sub}</Text>}
        {children}
      </ScrollView>
    </SafeAreaView>
  );
}

export function Card({ title, body, children }: { title?: string; body?: string; children?: ReactNode }) {
  return (
    <View style={styles.card}>
      {title && <Text style={styles.cardTitle}>{title}</Text>}
      {body && <Text style={styles.body}>{body}</Text>}
      {children}
    </View>
  );
}

export function Row({ label, detail, onPress, right }: { label: string; detail?: string; onPress?: () => void; right?: ReactNode }) {
  const inner = (
    <View style={styles.row}>
      <View style={{ flex: 1, gap: 2 }}>
        <Text style={styles.rowLabel}>{label}</Text>
        {detail && <Text style={styles.body}>{detail}</Text>}
      </View>
      {right ?? (onPress ? <Text style={styles.chev}>›</Text> : null)}
    </View>
  );
  return onPress ? <Pressable accessibilityRole="button" onPress={onPress}>{inner}</Pressable> : inner;
}

export function Toggle({ value, onChange, disabled, label }: { value: boolean; onChange: (v: boolean) => void; disabled?: boolean; label: string }) {
  return <Switch accessibilityLabel={label} value={value} onValueChange={onChange} disabled={disabled} trackColor={{ true: '#17202D', false: '#E3E7EE' }} />;
}

const styles = StyleSheet.create({
  safe: { flex: 1, backgroundColor: '#F5F7FA' },
  wrap: { padding: 24, gap: 16, maxWidth: 640, width: '100%', alignSelf: 'center' },
  title: { fontFamily: fontFamily.heading, fontSize: 30, color: '#17202D' },
  sub: { fontFamily: fontFamily.body, fontSize: 15, color: '#647084' },
  card: { backgroundColor: '#FFFFFF', borderRadius: 24, borderWidth: 1, borderColor: '#E3E7EE', padding: 18, gap: 12 },
  cardTitle: { fontFamily: fontFamily.heading, fontSize: 18, color: '#17202D' },
  body: { fontFamily: fontFamily.body, fontSize: 14, color: '#647084', lineHeight: 20 },
  row: { flexDirection: 'row', alignItems: 'center', gap: 12, paddingVertical: 8, borderTopWidth: 1, borderTopColor: '#E3E7EE', minHeight: 52 },
  rowLabel: { fontFamily: fontFamily.headingBold, fontSize: 15, color: '#17202D' },
  chev: { fontFamily: fontFamily.heading, fontSize: 24, color: '#647084' },
});

