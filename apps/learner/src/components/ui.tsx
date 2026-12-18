import { sanitiseCode } from '@lumora/core';
import { worlds } from '@lumora/tokens';
import { useRef, useState, type ReactNode } from 'react';
import { ActivityIndicator, Pressable, ScrollView, StyleSheet, Text, TextInput, View, useWindowDimensions, type TextInputInstance, type TextInputProps } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';
import Svg, { Path } from 'react-native-svg';
import { fontFamily, useWorld } from '@/theme/world';
import { Lumi } from './lumi';

const charcoal = '#17202D';
const yellow = '#F5C84B';
const muted = '#647084';
const line = '#E3E7EE';

/** Sign-in and sign-up frame: a branded panel beside the form on tablets and the web, a header on phones (UI standard). */
export function AuthShell({ children }: { children: ReactNode }) {
  const { width } = useWindowDimensions();
  const wide = width >= 900;
  return (
    <SafeAreaView style={[styles.flex, { backgroundColor: '#F5F7FA' }]}>
      <View style={[styles.flex, wide && { flexDirection: 'row' }]}>
        <View style={[styles.brand, wide ? styles.brandWide : styles.brandNarrow]}>
          <Text style={styles.brandName}>Lumora</Text>
          {wide && (
            <View style={{ gap: 18 }}>
              <Lumi size={120} mood="happy" />
              <Text style={styles.brandHeadline}>Small sparks.{'\n'}Big possibilities.</Text>
              <Text style={styles.brandText}>Explore, Learn and Build in a world made for every age, from 1 to 18.</Text>
            </View>
          )}
        </View>
        <ScrollView contentContainerStyle={[styles.formWrap, wide && { justifyContent: 'center' }]} keyboardShouldPersistTaps="handled">
          <View style={styles.form}>{children}</View>
        </ScrollView>
      </View>
    </SafeAreaView>
  );
}

export function Title({ children, sub }: { children: ReactNode; sub?: ReactNode }) {
  return (
    <View style={{ gap: 6, marginBottom: 8 }}>
      <Text style={styles.title} accessibilityRole="header">{children}</Text>
      {sub ? <Text style={styles.sub}>{sub}</Text> : null}
    </View>
  );
}

export function Button({ label, onPress, variant = 'primary', loading, disabled }: { label: string; onPress: () => void; variant?: 'primary' | 'dark' | 'ghost' | 'link'; loading?: boolean; disabled?: boolean }) {
  const bg = { primary: yellow, dark: charcoal, ghost: '#FFFFFF', link: 'transparent' }[variant];
  const fg = { primary: charcoal, dark: '#FFFFFF', ghost: charcoal, link: charcoal }[variant];
  return (
    <Pressable
      accessibilityRole="button"
      accessibilityState={{ disabled: disabled || loading, busy: loading }}
      disabled={disabled || loading}
      onPress={onPress}
      style={({ pressed }) => [
        variant === 'link' ? styles.link : styles.button,
        { backgroundColor: bg, opacity: disabled ? 0.55 : 1, transform: [{ translateY: pressed && variant === 'primary' ? 2 : 0 }] },
        variant === 'ghost' && { borderWidth: 1, borderColor: line },
        variant === 'primary' && !pressed && styles.primaryShadow,
      ]}
    >
      {loading ? <ActivityIndicator color={fg} /> : <Text style={[styles.buttonText, { color: fg }, variant === 'link' && styles.linkText]}>{label}</Text>}
    </Pressable>
  );
}

export function Field({ label, error, hint, children }: { label: string; error?: string; hint?: string; children: ReactNode }) {
  return (
    <View style={{ gap: 6 }}>
      <Text style={styles.label}>{label}</Text>
      {children}
      {error ? <Text style={styles.error} accessibilityLiveRegion="polite">{error}</Text> : hint ? <Text style={styles.hint}>{hint}</Text> : null}
    </View>
  );
}

export function Input({ invalid, ...props }: TextInputProps & { invalid?: boolean }) {
  return <TextInput placeholderTextColor="#98A2B3" {...props} style={[styles.input, invalid && { borderColor: '#F04438' }, props.style]} />;
}

/** Password with a show/hide eye (UI standard). */
export function PasswordInput(props: TextInputProps & { invalid?: boolean }) {
  const [visible, setVisible] = useState(false);
  return (
    <View>
      <Input {...props} secureTextEntry={!visible} autoCapitalize="none" style={{ paddingRight: 52 }} />
      <Pressable accessibilityRole="button" accessibilityLabel={visible ? 'Hide password' : 'Show password'} onPress={() => setVisible(!visible)} style={styles.eye}>
        <Svg width={22} height={22} viewBox="0 0 24 24" fill="none" stroke={muted} strokeWidth={2} strokeLinecap="round">
          <Path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" />
          {visible ? <Path d="M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6Z" /> : <Path d="m3 3 18 18" />}
        </Svg>
      </Pressable>
    </View>
  );
}

/**
 * Segmented code boxes: one hidden input drives the boxes, so paste and
 * SMS autofill work (textContentType="oneTimeCode" on iOS, autoComplete
 * "sms-otp" on Android, "one-time-code" on the web).
 */
export function CodeBoxes({ value, onChange, onComplete, length = 6, masked, invalid, label = 'Code', autoFocus = true }: { value: string; onChange: (v: string) => void; onComplete?: (v: string) => void; length?: number; masked?: boolean; invalid?: boolean; label?: string; autoFocus?: boolean }) {
  const ref = useRef<TextInputInstance>(null);
  const [focused, setFocused] = useState(false);
  return (
    <Pressable onPress={() => ref.current?.focus()} accessibilityLabel={label}>
      <View style={styles.codeRow}>
        {Array.from({ length }, (_, i) => {
          const char = value[i] ?? '';
          const active = focused && (i === value.length || (i === length - 1 && value.length === length));
          return (
            <View key={i} style={[styles.codeBox, char ? styles.codeFilled : null, active && styles.codeActive, invalid && { borderColor: '#F04438' }]}>
              <Text style={styles.codeChar}>{char ? (masked ? '•' : char) : ''}</Text>
            </View>
          );
        })}
      </View>
      <TextInput
        ref={ref}
        value={value}
        autoFocus={autoFocus}
        onFocus={() => setFocused(true)}
        onBlur={() => setFocused(false)}
        onChangeText={(t) => {
          const next = sanitiseCode(t, length);
          onChange(next);
          if (next.length === length) onComplete?.(next);
        }}
        keyboardType="number-pad"
        textContentType="oneTimeCode"
        autoComplete={length === 6 ? 'sms-otp' : 'off'}
        maxLength={length}
        accessibilityLabel={label}
        style={styles.hiddenInput}
      />
    </Pressable>
  );
}

export function Notice({ tone = 'info', children }: { tone?: 'info' | 'error' | 'success'; children: ReactNode }) {
  const c = { info: ['#FFFFFF', charcoal], error: ['#FEF3F2', '#912018'], success: ['#ECFDF3', '#085D3A'] }[tone];
  return (
    <View style={[styles.notice, { backgroundColor: c[0] }]} accessibilityLiveRegion="polite">
      <Text style={{ color: c[1], fontFamily: fontFamily.bodyBold, fontSize: 14 }}>{children}</Text>
    </View>
  );
}

/** Chip with the world's name in its own colours. */
export function WorldBadge({ world }: { world: keyof typeof worlds }) {
  const w = worlds[world];
  return (
    <View style={[styles.worldBadge, { backgroundColor: w.colors.accentSoft }]}>
      <View style={[styles.dot, { backgroundColor: w.colors.accent }]} />
      <Text style={[styles.worldBadgeText, { color: w.colors.text }]}>{w.name}</Text>
    </View>
  );
}

/** A themed screen with safe areas, used by every in-world screen. */
export function WorldScreen({ children, footer, scroll = true }: { children: ReactNode; footer?: ReactNode; scroll?: boolean }) {
  const { world } = useWorld();
  const body = <View style={styles.worldContent}>{children}</View>;
  return (
    <SafeAreaView style={[styles.flex, { backgroundColor: world.colors.background }]} edges={['top', 'left', 'right']}>
      {scroll ? <ScrollView contentContainerStyle={{ paddingBottom: 120 }}>{body}</ScrollView> : body}
      {footer}
    </SafeAreaView>
  );
}

const styles = StyleSheet.create({
  flex: { flex: 1 },
  brand: { backgroundColor: charcoal },
  brandWide: { width: '40%', padding: 48, justifyContent: 'space-between' },
  brandNarrow: { paddingHorizontal: 20, paddingVertical: 16 },
  brandName: { color: '#FFFFFF', fontFamily: fontFamily.heading, fontSize: 22 },
  brandHeadline: { color: '#FFFFFF', fontFamily: fontFamily.heading, fontSize: 44, lineHeight: 46 },
  brandText: { color: 'rgba(255,255,255,0.7)', fontFamily: fontFamily.body, fontSize: 17, maxWidth: 380 },
  formWrap: { flexGrow: 1, padding: 20 },
  form: { width: '100%', maxWidth: 460, alignSelf: 'center', gap: 18, paddingVertical: 12 },
  title: { fontFamily: fontFamily.heading, fontSize: 32, color: charcoal, letterSpacing: -0.5 },
  sub: { fontFamily: fontFamily.body, fontSize: 16, color: muted, lineHeight: 22 },
  button: { minHeight: 52, borderRadius: 18, paddingHorizontal: 20, alignItems: 'center', justifyContent: 'center' },
  primaryShadow: { shadowColor: '#D9A92C', shadowOpacity: 1, shadowRadius: 0, shadowOffset: { width: 0, height: 5 }, elevation: 3 },
  buttonText: { fontFamily: fontFamily.heading, fontSize: 16 },
  link: { minHeight: 40, justifyContent: 'center' },
  linkText: { textDecorationLine: 'underline', textDecorationColor: yellow, fontFamily: fontFamily.headingBold, fontSize: 15 },
  label: { fontFamily: fontFamily.bodyBold, fontSize: 14, color: charcoal },
  hint: { fontFamily: fontFamily.body, fontSize: 13, color: muted },
  error: { fontFamily: fontFamily.bodyBold, fontSize: 13, color: '#B42318' },
  input: { minHeight: 52, borderRadius: 18, borderWidth: 1, borderColor: line, backgroundColor: '#FFFFFF', paddingHorizontal: 16, fontFamily: fontFamily.body, fontSize: 17, color: charcoal },
  eye: { position: 'absolute', right: 6, top: 6, width: 40, height: 40, alignItems: 'center', justifyContent: 'center' },
  codeRow: { flexDirection: 'row', gap: 8, justifyContent: 'space-between' },
  codeBox: { flex: 1, maxWidth: 58, aspectRatio: 0.82, borderRadius: 18, borderWidth: 1, borderColor: line, backgroundColor: '#FFFFFF', alignItems: 'center', justifyContent: 'center' },
  codeFilled: { borderColor: 'rgba(23,32,45,0.45)', borderWidth: 2 },
  codeActive: { borderColor: charcoal, borderWidth: 2, shadowColor: yellow, shadowOpacity: 0.6, shadowRadius: 6, shadowOffset: { width: 0, height: 0 } },
  codeChar: { fontFamily: fontFamily.heading, fontSize: 26, color: charcoal },
  hiddenInput: { position: 'absolute', opacity: 0, width: 1, height: 1 },
  notice: { borderRadius: 16, paddingHorizontal: 14, paddingVertical: 12 },
  worldBadge: { flexDirection: 'row', alignItems: 'center', gap: 6, borderRadius: 999, paddingHorizontal: 10, paddingVertical: 4, alignSelf: 'flex-start' },
  dot: { width: 8, height: 8, borderRadius: 4 },
  worldBadgeText: { fontFamily: fontFamily.headingBold, fontSize: 12 },
  worldContent: { padding: 20, gap: 18, maxWidth: 760, width: '100%', alignSelf: 'center' },
});
