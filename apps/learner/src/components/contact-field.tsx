import { isEmail, normalisePhone } from '@lumora/core';
import { Pressable, StyleSheet, Text, View } from 'react-native';
import { fontFamily } from '@/theme/world';
import { Field, Input } from './ui';

export type ContactMethod = 'phone' | 'email';

/** Mobile number (WhatsApp/SMS) or email tabs. */
export function ContactField({ method, onMethod, value, onChange, error }: { method: ContactMethod; onMethod: (m: ContactMethod) => void; value: string; onChange: (v: string) => void; error?: string }) {
  return (
    <View style={{ gap: 14 }}>
      <View style={styles.tabs} accessibilityRole="tablist">
        {(['phone', 'email'] as const).map((m) => (
          <Pressable key={m} accessibilityRole="tab" accessibilityState={{ selected: method === m }} onPress={() => { onMethod(m); onChange(''); }} style={[styles.tab, method === m && styles.tabOn]}>
            <Text style={[styles.tabText, method === m && { color: '#FFFFFF' }]}>{m === 'phone' ? 'Mobile number' : 'Email'}</Text>
          </Pressable>
        ))}
      </View>
      {method === 'phone' ? (
        <Field label="Mobile number" error={error} hint="We’ll send a code by WhatsApp, or SMS if WhatsApp doesn’t arrive.">
          <View style={{ flexDirection: 'row', gap: 8 }}>
            <View style={styles.prefix}><Text style={styles.prefixText}>🇿🇦 +27</Text></View>
            <Input style={{ flex: 1 }} value={value} onChangeText={onChange} placeholder="082 123 4567" keyboardType="phone-pad" textContentType="telephoneNumber" autoComplete="tel" invalid={!!error} />
          </View>
        </Field>
      ) : (
        <Field label="Email address" error={error}>
          <Input value={value} onChangeText={onChange} placeholder="you@example.co.za" keyboardType="email-address" autoCapitalize="none" textContentType="emailAddress" autoComplete="email" invalid={!!error} />
        </Field>
      )}
    </View>
  );
}

export function contactValue(method: ContactMethod, value: string): { value?: string; error?: string } {
  if (method === 'email') return isEmail(value) ? { value: value.trim().toLowerCase() } : { error: 'Enter a valid email address.' };
  const phone = normalisePhone(value);
  return phone ? { value: phone } : { error: 'Enter a valid mobile number, like 082 123 4567.' };
}

const styles = StyleSheet.create({
  tabs: { flexDirection: 'row', backgroundColor: '#FFFFFF', borderRadius: 18, borderWidth: 1, borderColor: '#E3E7EE', padding: 4, gap: 4 },
  tab: { flex: 1, minHeight: 44, borderRadius: 14, alignItems: 'center', justifyContent: 'center' },
  tabOn: { backgroundColor: '#17202D' },
  tabText: { fontFamily: fontFamily.heading, fontSize: 14, color: '#647084' },
  prefix: { minHeight: 52, borderRadius: 18, borderWidth: 1, borderColor: '#E3E7EE', backgroundColor: '#FFFFFF', paddingHorizontal: 12, justifyContent: 'center' },
  prefixText: { fontFamily: fontFamily.bodyBold, fontSize: 16, color: '#17202D' },
});
